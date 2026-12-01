<?php

namespace App\Services\Database;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Pdo\Mysql;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

class DatabaseBackupService
{
    private const STREAM_CHUNK_BYTES = 65536;

    private const INFLATE_CHUNK_BYTES = 2048;

    private const MAX_STDERR_BYTES = 16384;

    /**
     * @var list<string>
     */
    private const REFERENCE_COUNT_TABLES = ['migrations', 'roles', 'permissions'];

    /**
     * @var list<string>
     */
    private const CORE_PRESENCE_TABLES = ['users', 'projects', 'tasks', 'appointments', 'habits'];

    /**
     * Create a MySQL/MariaDB backup by streaming mysqldump output atomically to disk.
     *
     * @param  array{
     *     connection?: ?string,
     *     output?: ?string,
     *     compress?: bool,
     *     timeout?: int
     * }  $options
     * @return array{
     *     file_path: string,
     *     checksum_path: string,
     *     sha256: string,
     *     size_bytes: int,
     *     compressed: bool,
     *     database: string,
     *     warnings: list<string>
     * }
     */
    public function createBackup(array $options = []): array
    {
        $connectionName = $options['connection'] ?? (string) config('database.default');
        $compress = (bool) ($options['compress'] ?? false);
        $timeout = max(1, (int) ($options['timeout'] ?? config('database.backup.timeout', 1800)));

        $dbConfig = $this->resolveConnectionConfig($connectionName);

        if ($compress && ! $this->isZlibAvailable()) {
            throw new RuntimeException('PHP zlib extension is required for --compress backups.');
        }

        $mysqldump = $this->resolveBinary('mysqldump');
        if ($mysqldump === null) {
            throw new RuntimeException('mysqldump binary could not be located in system PATH or standard installation directories.');
        }

        $paths = $this->resolveOutputPaths(
            $dbConfig['database'],
            isset($options['output']) ? (string) $options['output'] : null,
            $compress
        );

        $this->ensureWritableDirectory($paths['directory']);

        $sqlPartPath = $paths['sql_path'].'.part.'.bin2hex(random_bytes(4));
        $gzPartPath = $paths['gz_path'].'.part.'.bin2hex(random_bytes(4));
        $checksumPath = $paths['final_path'].'.sha256';
        $checksumPartPath = $checksumPath.'.part.'.bin2hex(random_bytes(4));

        $warnings = [];
        $gzHandle = null;
        $readHandle = null;
        $sqlFinalized = false;

        try {
            $cmd = $this->buildMysqldumpCommand($mysqldump, $dbConfig);
            $env = $this->buildProcessEnv($dbConfig['password']);

            $processResult = $this->executeDumpProcess($cmd, $env, $timeout, $sqlPartPath);

            if ($processResult['exit_code'] !== 0) {
                throw new RuntimeException('mysqldump failed: '.trim($processResult['stderr']));
            }

            $rawSize = $this->getFileSize($sqlPartPath);
            if ($rawSize === false || $rawSize <= 0 || ! $this->fileContainsNonWhitespace($sqlPartPath)) {
                throw new RuntimeException('mysqldump produced empty output.');
            }

            if (! $this->renameFile($sqlPartPath, $paths['sql_path'])) {
                throw new RuntimeException(sprintf('Failed to promote temporary SQL backup to %s.', $paths['sql_path']));
            }
            $sqlFinalized = true;
            $this->restrictFilePermissions($paths['sql_path']);

            if ($compress) {
                $this->compressSqlFile($paths['sql_path'], $gzPartPath, $paths['gz_path']);
                $this->restrictFilePermissions($paths['gz_path']);

                if (! $this->deleteFile($paths['sql_path'])) {
                    $warnings[] = sprintf('Compressed backup succeeded, but temporary uncompressed SQL could not be deleted: %s', $paths['sql_path']);
                }
            }

            $sha256 = $this->computeSha256($paths['final_path']);
            $this->writeChecksumFile($checksumPartPath, $checksumPath, $sha256, basename($paths['final_path']));
            $this->restrictFilePermissions($checksumPath);

            $sizeBytes = $this->getFileSize($paths['final_path']);
            if ($sizeBytes === false || $sizeBytes <= 0) {
                throw new RuntimeException(sprintf('Finalized backup file is empty or unreadable: %s', $paths['final_path']));
            }

            Log::info('Database backup completed.', [
                'database' => $dbConfig['database'],
                'file_path' => $paths['final_path'],
                'size_bytes' => $sizeBytes,
                'compressed' => $compress,
                'sha256' => $sha256,
            ]);

            return [
                'file_path' => $paths['final_path'],
                'checksum_path' => $checksumPath,
                'sha256' => $sha256,
                'size_bytes' => $sizeBytes,
                'compressed' => $compress,
                'database' => $dbConfig['database'],
                'warnings' => $warnings,
            ];
        } catch (Throwable $exception) {
            if (is_resource($gzHandle)) {
                $this->closeGzip($gzHandle);
            }
            if (is_resource($readHandle)) {
                $this->closeStream($readHandle);
            }

            $this->deleteFileIfExists($sqlPartPath);
            $this->deleteFileIfExists($gzPartPath);
            $this->deleteFileIfExists($checksumPartPath);

            $message = $exception->getMessage();
            if ($compress && $sqlFinalized && $this->fileExists($paths['sql_path'])) {
                $message .= sprintf(' Valid uncompressed backup preserved at: %s', $paths['sql_path']);
            }

            Log::error('Database backup failed.', [
                'database' => $dbConfig['database'],
                'compressed' => $compress,
                'error' => $message,
            ]);

            throw new RuntimeException($message, 0, $exception);
        }
    }

    /**
     * Verify a saved .sql or .sql.gz backup artifact using checksum, stream integrity, and isolated restore.
     *
     * @param  array{
     *     source_connection?: ?string,
     *     verify_connection?: ?string,
     *     compare_source?: bool,
     *     timeout?: int
     * }  $options
     * @return array{
     *     file_path: string,
     *     sha256: string,
     *     compressed: bool,
     *     test_database: string,
     *     base_tables: int,
     *     views: int,
     *     foreign_keys: int,
     *     triggers: int,
     *     routines: int,
     *     migrations_count: ?int,
     *     cleanup_verified: bool
     * }
     */
    public function verifyBackup(string $filePath, array $options = []): array
    {
        if (! $this->isRegularFile($filePath) || ! $this->isReadableFile($filePath)) {
            throw new RuntimeException(sprintf('Backup file does not exist or is not readable: %s', $filePath));
        }

        $fileSize = $this->getFileSize($filePath);
        if ($fileSize === false || $fileSize <= 0) {
            throw new RuntimeException(sprintf('Backup file is empty: %s', $filePath));
        }

        $isCompressed = $this->isCompressedFilename($filePath);
        if (! $isCompressed && ! str_ends_with(strtolower($filePath), '.sql')) {
            throw new RuntimeException(sprintf('Unsupported backup file extension (expected .sql or .sql.gz): %s', $filePath));
        }

        $sha256 = $this->verifyChecksum($filePath);

        if ($isCompressed) {
            $this->validateGzipIntegrity($filePath);
        }

        $mysql = $this->resolveBinary('mysql');
        if ($mysql === null) {
            throw new RuntimeException('mysql client binary could not be located to perform restore verification.');
        }

        $sourceConnection = $options['source_connection'] ?? (string) config('database.default');
        $verifyConnection = $options['verify_connection']
            ?? config('database.backup.verify_connection')
            ?: $sourceConnection;
        $compareSource = (bool) ($options['compare_source'] ?? false);
        $timeout = max(1, (int) ($options['timeout'] ?? config('database.backup.timeout', 1800)));

        $verifyConfig = $this->resolveConnectionConfig((string) $verifyConnection, requireDatabase: false);
        $sourceConfig = $compareSource ? $this->resolveConnectionConfig((string) $sourceConnection) : null;

        $prefix = preg_replace('/[^a-zA-Z0-9_]/', '_', (string) config('database.backup.verify_database_prefix', 'hirgal_verify_'));
        $testDb = ($prefix !== '' ? $prefix : 'hirgal_verify_').bin2hex(random_bytes(6));

        $verifyEnv = $this->buildProcessEnv($verifyConfig['password']);
        $createResult = $this->executeMysqlProcess(
            $this->buildMysqlCommand($mysql, $verifyConfig, [
                '-e',
                sprintf(
                    'CREATE DATABASE `%s` CHARACTER SET %s COLLATE %s;',
                    $testDb,
                    $verifyConfig['charset'],
                    $verifyConfig['collation']
                ),
            ]),
            $verifyEnv,
            $timeout
        );

        if ($createResult['exit_code'] !== 0) {
            throw new RuntimeException(
                'Failed to create isolated restore test database (ensure the verification user has CREATE/DROP privileges on '
                .$prefix.'% or configure DB_BACKUP_VERIFY_CONNECTION): '.trim($createResult['stderr'])
            );
        }

        $verificationError = null;
        $cleanupVerified = false;

        try {
            $restoreCmd = $this->buildMysqlCommand($mysql, $verifyConfig, [
                '--default-character-set=utf8mb4',
                '--one-database',
                $testDb,
            ]);

            $restoreResult = $this->executeMysqlProcess(
                $restoreCmd,
                $verifyEnv,
                $timeout,
                $this->streamSqlChunks($filePath, $isCompressed, $testDb)
            );

            if ($restoreResult['exit_code'] !== 0) {
                throw new RuntimeException('Restore into isolated verification database failed: '.trim($restoreResult['stderr']));
            }

            $restoredMeta = $this->inspectDatabaseMetadata($mysql, $verifyConfig, $testDb, $timeout);
            if ($restoredMeta['base_tables'] <= 0) {
                throw new RuntimeException('Restore verification failed: zero base tables were restored.');
            }

            if ($compareSource && $sourceConfig !== null) {
                $sourceMeta = $this->inspectDatabaseMetadata($mysql, $sourceConfig, $sourceConfig['database'], $timeout);
                $this->assertMetadataParity($mysql, $sourceConfig, $verifyConfig, $sourceMeta, $restoredMeta, $testDb, $timeout);
            }

            $result = [
                'file_path' => $filePath,
                'sha256' => $sha256,
                'compressed' => $isCompressed,
                'test_database' => $testDb,
                'base_tables' => $restoredMeta['base_tables'],
                'views' => $restoredMeta['views'],
                'foreign_keys' => $restoredMeta['foreign_keys'],
                'triggers' => $restoredMeta['triggers'],
                'routines' => $restoredMeta['routines'],
                'migrations_count' => $restoredMeta['migrations_count'],
                'cleanup_verified' => false,
            ];
        } catch (Throwable $exception) {
            $verificationError = $exception;
        } finally {
            $dropResult = $this->executeMysqlProcess(
                $this->buildMysqlCommand($mysql, $verifyConfig, [
                    '-e',
                    sprintf('DROP DATABASE IF EXISTS `%s`;', $testDb),
                ]),
                $verifyEnv,
                $timeout
            );

            $cleanupVerified = $dropResult['exit_code'] === 0;
            if (! $cleanupVerified) {
                Log::error('Failed to drop temporary restore verification database.', [
                    'test_database' => $testDb,
                    'error' => trim($dropResult['stderr']),
                ]);
            }
        }

        if ($verificationError !== null) {
            $message = $verificationError->getMessage();
            if (! $cleanupVerified) {
                $message .= sprintf(' Additionally, cleanup failed for temporary database [%s].', $testDb);
            }

            Log::error('Backup verification failed.', [
                'file_path' => $filePath,
                'test_database' => $testDb,
                'cleanup_verified' => $cleanupVerified,
                'error' => $message,
            ]);

            throw new RuntimeException($message, 0, $verificationError);
        }

        if (! $cleanupVerified) {
            throw new RuntimeException(sprintf('Backup restored, but cleanup failed for temporary verification database [%s].', $testDb));
        }

        $result['cleanup_verified'] = true;

        Log::info('Backup verification passed.', [
            'file_path' => $filePath,
            'test_database' => $testDb,
            'base_tables' => $result['base_tables'],
            'foreign_keys' => $result['foreign_keys'],
            'migrations_count' => $result['migrations_count'],
        ]);

        return $result;
    }

    /**
     * Validate the .sha256 sidecar file against the saved backup artifact.
     */
    public function verifyChecksum(string $filePath): string
    {
        $checksumPath = $filePath.'.sha256';
        if (! $this->isRegularFile($checksumPath) || ! $this->isReadableFile($checksumPath)) {
            throw new RuntimeException(sprintf('SHA-256 checksum file is missing or unreadable: %s', $checksumPath));
        }

        $contents = file_get_contents($checksumPath);
        if ($contents === false || trim($contents) === '') {
            throw new RuntimeException(sprintf('SHA-256 checksum file is empty or unreadable: %s', $checksumPath));
        }

        $line = trim(strtok($contents, "\r\n") ?: '');
        if (! preg_match('/^([a-fA-F0-9]{64})(?:\s+\*?(.+))?$/', $line, $matches)) {
            throw new RuntimeException(sprintf('SHA-256 checksum file has invalid format: %s', $checksumPath));
        }

        $expectedHash = strtolower($matches[1]);
        $listedFilename = isset($matches[2]) ? trim($matches[2]) : null;
        if ($listedFilename !== null && $listedFilename !== '' && basename($listedFilename) !== basename($filePath)) {
            throw new RuntimeException(sprintf(
                'SHA-256 checksum filename mismatch: expected [%s], found [%s].',
                basename($filePath),
                $listedFilename
            ));
        }

        $actualHash = $this->computeSha256($filePath);
        if (! hash_equals($expectedHash, $actualHash)) {
            throw new RuntimeException(sprintf('SHA-256 checksum verification failed for %s.', $filePath));
        }

        return $actualHash;
    }

    /**
     * Stream-validate a .sql.gz file using zlib inflate without buffering the output in memory.
     */
    public function validateGzipIntegrity(string $gzPath): int
    {
        if (! $this->isZlibAvailable() || ! function_exists('inflate_init')) {
            throw new RuntimeException('PHP zlib extension with inflate_init() is required to validate gzip backups.');
        }

        $handle = $this->openReadFile($gzPath);
        if ($handle === false) {
            throw new RuntimeException(sprintf('Unable to open compressed backup for integrity validation: %s', $gzPath));
        }

        $decompressedBytes = 0;

        try {
            $context = inflate_init(ZLIB_ENCODING_GZIP);
            if ($context === false) {
                throw new RuntimeException('Failed to initialize zlib inflate context.');
            }

            while (! feof($handle)) {
                $chunk = fread($handle, self::INFLATE_CHUNK_BYTES);
                if ($chunk === false) {
                    throw new RuntimeException(sprintf('Failed reading compressed backup stream: %s', $gzPath));
                }

                if ($chunk === '') {
                    continue;
                }

                $inflated = @inflate_add($context, $chunk, ZLIB_NO_FLUSH);
                unset($chunk);
                if ($inflated === false) {
                    throw new RuntimeException(sprintf('Compressed backup is corrupted or not a valid gzip stream: %s', $gzPath));
                }

                $decompressedBytes += strlen($inflated);
                unset($inflated);
            }

            if (inflate_get_status($context) !== ZLIB_STREAM_END) {
                $tail = @inflate_add($context, '', ZLIB_FINISH);
                if ($tail === false || inflate_get_status($context) !== ZLIB_STREAM_END) {
                    throw new RuntimeException(sprintf('Compressed backup is truncated (incomplete gzip stream): %s', $gzPath));
                }

                $decompressedBytes += strlen($tail);
            }

            if ($decompressedBytes <= 0) {
                throw new RuntimeException(sprintf('Compressed backup contains zero decompressed bytes: %s', $gzPath));
            }

            return $decompressedBytes;
        } finally {
            $this->closeStream($handle);
        }
    }

    /**
     * Resolve the absolute path to a MySQL CLI binary.
     */
    public function resolveBinary(string $binary): ?string
    {
        $exeName = PHP_OS_FAMILY === 'Windows' ? "{$binary}.exe" : $binary;

        $pathEnv = getenv('PATH') ?: '';
        $delimiter = PHP_OS_FAMILY === 'Windows' ? ';' : ':';
        $paths = array_filter(explode($delimiter, $pathEnv), static fn (string $path): bool => $path !== '');

        foreach ($paths as $path) {
            $candidate = rtrim($path, '/\\').DIRECTORY_SEPARATOR.$exeName;
            if ($this->isExecutableBinary($candidate)) {
                return $candidate;
            }
        }

        $wellKnown = PHP_OS_FAMILY === 'Windows' ? [
            'C:\\Program Files\\MySQL\\MySQL Server 8.0\\bin\\'.$exeName,
            'C:\\Program Files\\MySQL\\MySQL Server 8.4\\bin\\'.$exeName,
            'C:\\Program Files\\MySQL\\MySQL Workbench 8.0 CE\\'.$exeName,
            'C:\\Program Files (x86)\\MySQL\\MySQL Server 8.0\\bin\\'.$exeName,
            'C:\\Program Files\\MariaDB 11.4\\bin\\'.$exeName,
            'C:\\Program Files\\MariaDB 10.11\\bin\\'.$exeName,
        ] : [
            '/usr/bin/'.$binary,
            '/usr/local/bin/'.$binary,
            '/opt/homebrew/bin/'.$binary,
        ];

        foreach ($wellKnown as $candidate) {
            if ($this->isExecutableBinary($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @return array{
     *     driver: string,
     *     host: string,
     *     port: string,
     *     database: string,
     *     username: string,
     *     password: string,
     *     unix_socket: string,
     *     charset: string,
     *     collation: string,
     *     ssl_ca: string
     * }
     */
    protected function resolveConnectionConfig(string $connectionName, bool $requireDatabase = true): array
    {
        $dbConfig = config("database.connections.{$connectionName}");
        if (! is_array($dbConfig) || $dbConfig === []) {
            throw new RuntimeException(sprintf('Database connection [%s] is not configured.', $connectionName));
        }

        $driver = (string) ($dbConfig['driver'] ?? '');
        if ($driver !== 'mysql' && $driver !== 'mariadb') {
            throw new RuntimeException(sprintf('Backup command currently only supports MySQL/MariaDB (active driver: %s).', $driver));
        }

        $database = (string) ($dbConfig['database'] ?? '');
        if ($requireDatabase && $database === '') {
            throw new RuntimeException(sprintf('Database name is empty for connection [%s].', $connectionName));
        }

        $sslCa = '';
        $options = $dbConfig['options'] ?? [];
        if (is_array($options) && defined('Pdo\\Mysql::ATTR_SSL_CA') && isset($options[Mysql::ATTR_SSL_CA])) {
            $sslCa = (string) $options[Mysql::ATTR_SSL_CA];
        }

        $charset = preg_replace('/[^a-zA-Z0-9_]/', '', (string) ($dbConfig['charset'] ?? 'utf8mb4')) ?: 'utf8mb4';
        $collation = preg_replace('/[^a-zA-Z0-9_]/', '', (string) ($dbConfig['collation'] ?? 'utf8mb4_unicode_ci')) ?: 'utf8mb4_unicode_ci';

        return [
            'driver' => $driver,
            'host' => (string) ($dbConfig['host'] ?? '127.0.0.1'),
            'port' => (string) ($dbConfig['port'] ?? '3306'),
            'database' => $database,
            'username' => (string) ($dbConfig['username'] ?? 'root'),
            'password' => (string) ($dbConfig['password'] ?? ''),
            'unix_socket' => (string) ($dbConfig['unix_socket'] ?? ''),
            'charset' => $charset,
            'collation' => $collation,
            'ssl_ca' => $sslCa,
        ];
    }

    /**
     * @return array{directory: string, sql_path: string, gz_path: string, final_path: string}
     */
    protected function resolveOutputPaths(string $database, ?string $outputOption, bool $compress): array
    {
        $safeDatabase = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $database) ?: 'database';
        $timestamp = now()->format('Y-m-d_His');
        $uniqueSuffix = bin2hex(random_bytes(4));
        $defaultFilename = "{$safeDatabase}_{$timestamp}_{$uniqueSuffix}.sql";

        if ($outputOption === null || trim($outputOption) === '') {
            $directory = storage_path('app/backups');
            $sqlPath = $directory.DIRECTORY_SEPARATOR.$defaultFilename;
            $gzPath = $sqlPath.'.gz';

            return [
                'directory' => $directory,
                'sql_path' => $sqlPath,
                'gz_path' => $gzPath,
                'final_path' => $compress ? $gzPath : $sqlPath,
            ];
        }

        $trimmed = trim($outputOption);
        $endsWithSlash = str_ends_with($trimmed, '/') || str_ends_with($trimmed, '\\');
        $lower = strtolower($trimmed);
        $looksLikeFile = ! $endsWithSlash && ! is_dir($trimmed) && (str_ends_with($lower, '.sql') || str_ends_with($lower, '.gz'));

        if (! $looksLikeFile) {
            $directory = rtrim($trimmed, '/\\');
            $sqlPath = $directory.DIRECTORY_SEPARATOR.$defaultFilename;
            $gzPath = $sqlPath.'.gz';

            return [
                'directory' => $directory,
                'sql_path' => $sqlPath,
                'gz_path' => $gzPath,
                'final_path' => $compress ? $gzPath : $sqlPath,
            ];
        }

        $directory = dirname($trimmed);
        if (str_ends_with($lower, '.gz')) {
            $gzPath = $trimmed;
            $sqlPath = substr($trimmed, 0, -3);
            if (! str_ends_with(strtolower($sqlPath), '.sql')) {
                $sqlPath .= '.sql';
            }
        } else {
            $sqlPath = $trimmed;
            $gzPath = $sqlPath.'.gz';
        }

        return [
            'directory' => $directory,
            'sql_path' => $sqlPath,
            'gz_path' => $gzPath,
            'final_path' => $compress ? $gzPath : $sqlPath,
        ];
    }

    protected function ensureWritableDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            if (! @mkdir($directory, 0750, true) && ! is_dir($directory)) {
                throw new RuntimeException(sprintf('Unable to create backup directory: %s', $directory));
            }

            if (PHP_OS_FAMILY !== 'Windows') {
                @chmod($directory, 0750);
            }
        }

        if (! is_writable($directory)) {
            throw new RuntimeException(sprintf('Backup destination directory is not writable: %s', $directory));
        }
    }

    /**
     * @param  array<string, string>  $dbConfig
     * @return list<string>
     */
    protected function buildMysqldumpCommand(string $binary, array $dbConfig): array
    {
        $cmd = [$binary];
        $cmd = array_merge($cmd, $this->buildConnectionArgs($dbConfig));

        return array_merge($cmd, [
            '--default-character-set=utf8mb4',
            '--single-transaction',
            '--quick',
            '--hex-blob',
            '--routines',
            '--triggers',
            '--events',
            '--no-tablespaces',
            $dbConfig['database'],
        ]);
    }

    /**
     * @param  array<string, string>  $dbConfig
     * @param  list<string>  $extraArgs
     * @return list<string>
     */
    protected function buildMysqlCommand(string $binary, array $dbConfig, array $extraArgs = []): array
    {
        return array_merge([$binary], $this->buildConnectionArgs($dbConfig), $extraArgs);
    }

    /**
     * @param  array<string, string>  $dbConfig
     * @return list<string>
     */
    protected function buildConnectionArgs(array $dbConfig): array
    {
        $args = [];

        if ($dbConfig['unix_socket'] !== '') {
            $args[] = '--socket='.$dbConfig['unix_socket'];
        } else {
            $args[] = '--host='.$dbConfig['host'];
            $args[] = '--port='.$dbConfig['port'];
        }

        $args[] = '--user='.$dbConfig['username'];

        if ($dbConfig['ssl_ca'] !== '') {
            $args[] = '--ssl-ca='.$dbConfig['ssl_ca'];
        }

        return $args;
    }

    /**
     * @return array<string, string>
     */
    protected function buildProcessEnv(string $password): array
    {
        return $password !== '' ? ['MYSQL_PWD' => $password] : [];
    }

    protected function compressSqlFile(string $sqlPath, string $gzPartPath, string $gzPath): void
    {
        $readHandle = $this->openReadFile($sqlPath);
        if ($readHandle === false) {
            throw new RuntimeException(sprintf('Unable to open uncompressed SQL backup for compression: %s', $sqlPath));
        }

        $gzHandle = $this->openGzipWrite($gzPartPath);
        if ($gzHandle === false) {
            $this->closeStream($readHandle);
            throw new RuntimeException(sprintf('Unable to open gzip output file for compression: %s', $gzPartPath));
        }

        try {
            while (! feof($readHandle)) {
                $chunk = fread($readHandle, self::STREAM_CHUNK_BYTES);
                if ($chunk === false) {
                    throw new RuntimeException('Failed reading uncompressed SQL backup during gzip compression.');
                }

                if ($chunk === '') {
                    continue;
                }

                $written = $this->writeGzip($gzHandle, $chunk);
                if ($written === false || $written !== strlen($chunk)) {
                    throw new RuntimeException('Failed to write complete compressed chunk to gzip backup.');
                }
            }

            if (! $this->closeGzip($gzHandle)) {
                $gzHandle = null;
                throw new RuntimeException('Failed to finalize gzip backup stream cleanly.');
            }
            $gzHandle = null;

            $this->validateGzipIntegrity($gzPartPath);

            if (! $this->renameFile($gzPartPath, $gzPath)) {
                throw new RuntimeException(sprintf('Failed to promote compressed backup to %s.', $gzPath));
            }
        } finally {
            if (is_resource($readHandle)) {
                $this->closeStream($readHandle);
            }
            if (is_resource($gzHandle)) {
                $this->closeGzip($gzHandle);
            }
        }
    }

    protected function writeChecksumFile(string $partPath, string $finalPath, string $sha256, string $targetBasename): void
    {
        $handle = $this->openWriteFile($partPath);
        if ($handle === false) {
            throw new RuntimeException(sprintf('Unable to open checksum file for writing: %s', $partPath));
        }

        $payload = $sha256.'  '.$targetBasename."\n";

        try {
            $written = $this->writeStream($handle, $payload);
            if ($written === false || $written !== strlen($payload)) {
                throw new RuntimeException('Failed to write SHA-256 checksum payload.');
            }

            if (! $this->flushStream($handle)) {
                throw new RuntimeException('Failed to flush SHA-256 checksum file.');
            }

            if (! $this->closeStream($handle)) {
                $handle = null;
                throw new RuntimeException('Failed to close SHA-256 checksum file.');
            }
            $handle = null;

            if (! $this->renameFile($partPath, $finalPath)) {
                throw new RuntimeException(sprintf('Failed to promote checksum file to %s.', $finalPath));
            }
        } finally {
            if (is_resource($handle)) {
                $this->closeStream($handle);
            }
        }
    }

    protected function computeSha256(string $filePath): string
    {
        $hash = @hash_file('sha256', $filePath);
        if ($hash === false || strlen($hash) !== 64) {
            throw new RuntimeException(sprintf('Failed to compute SHA-256 checksum for %s.', $filePath));
        }

        return strtolower($hash);
    }

    /**
     * Stream SQL chunks from a .sql or .sql.gz file to mysql STDIN while guarding against DB-switching DDL.
     *
     * @return \Generator<int, string>
     */
    protected function streamSqlChunks(string $filePath, bool $isCompressed, string $allowedDatabase): \Generator
    {
        $handle = $this->openReadFile($filePath);
        if ($handle === false) {
            throw new RuntimeException(sprintf('Unable to open backup file for restore verification: %s', $filePath));
        }

        $inflateCtx = null;
        if ($isCompressed) {
            $inflateCtx = inflate_init(ZLIB_ENCODING_GZIP);
            if ($inflateCtx === false) {
                $this->closeStream($handle);
                throw new RuntimeException('Failed to initialize zlib inflate stream for restore.');
            }
        }

        $hasNonWhitespace = false;
        $lineBuffer = '';
        $inSingleQuote = false;
        $inDoubleQuote = false;
        $inBlockComment = false;
        $escapeNext = false;

        $readSize = $isCompressed ? self::INFLATE_CHUNK_BYTES : self::STREAM_CHUNK_BYTES;

        try {
            while (! feof($handle)) {
                $rawChunk = fread($handle, $readSize);
                if ($rawChunk === false) {
                    throw new RuntimeException(sprintf('Failed reading backup file during restore: %s', $filePath));
                }

                if ($rawChunk === '') {
                    continue;
                }

                if ($isCompressed) {
                    $sqlChunk = @inflate_add($inflateCtx, $rawChunk, ZLIB_NO_FLUSH);
                    if ($sqlChunk === false) {
                        throw new RuntimeException(sprintf('Failed decompressing gzip stream during restore: %s', $filePath));
                    }
                } else {
                    $sqlChunk = $rawChunk;
                }

                if ($sqlChunk === '') {
                    continue;
                }

                if (! $hasNonWhitespace && trim($sqlChunk) !== '') {
                    $hasNonWhitespace = true;
                }

                $this->guardSqlChunk(
                    $sqlChunk,
                    $allowedDatabase,
                    $lineBuffer,
                    $inSingleQuote,
                    $inDoubleQuote,
                    $inBlockComment,
                    $escapeNext
                );

                yield $sqlChunk;
            }

            if ($isCompressed && inflate_get_status($inflateCtx) !== ZLIB_STREAM_END) {
                $tail = @inflate_add($inflateCtx, '', ZLIB_FINISH);
                if ($tail === false || inflate_get_status($inflateCtx) !== ZLIB_STREAM_END) {
                    throw new RuntimeException(sprintf('Compressed backup ended prematurely during restore: %s', $filePath));
                }

                if ($tail !== '') {
                    if (! $hasNonWhitespace && trim($tail) !== '') {
                        $hasNonWhitespace = true;
                    }

                    $this->guardSqlChunk(
                        $tail,
                        $allowedDatabase,
                        $lineBuffer,
                        $inSingleQuote,
                        $inDoubleQuote,
                        $inBlockComment,
                        $escapeNext
                    );

                    yield $tail;
                }
            }

            if ($lineBuffer !== '' && ! $inSingleQuote && ! $inDoubleQuote && ! $inBlockComment) {
                $this->assertSafeSqlLine($lineBuffer, $allowedDatabase);
            }

            if (! $hasNonWhitespace) {
                throw new RuntimeException('Backup stream contained no executable SQL content.');
            }
        } finally {
            $this->closeStream($handle);
        }
    }

    /**
     * Inspect top-level SQL lines across chunk boundaries to block USE/CREATE DATABASE/DROP DATABASE targeting other DBs.
     */
    protected function guardSqlChunk(
        string $chunk,
        string $allowedDatabase,
        string &$lineBuffer,
        bool &$inSingleQuote,
        bool &$inDoubleQuote,
        bool &$inBlockComment,
        bool &$escapeNext
    ): void {
        $length = strlen($chunk);
        $lineAtTopLevel = ! $inSingleQuote && ! $inDoubleQuote && ! $inBlockComment;

        for ($i = 0; $i < $length; $i++) {
            $char = $chunk[$i];

            if ($escapeNext) {
                $escapeNext = false;

                continue;
            }

            if ($inBlockComment) {
                if ($char === '*' && ($i + 1) < $length && $chunk[$i + 1] === '/') {
                    $inBlockComment = false;
                    $i++;
                }

                continue;
            }

            if ($inSingleQuote) {
                if ($char === '\\') {
                    $escapeNext = true;
                } elseif ($char === "'") {
                    $inSingleQuote = false;
                }

                continue;
            }

            if ($inDoubleQuote) {
                if ($char === '\\') {
                    $escapeNext = true;
                } elseif ($char === '"') {
                    $inDoubleQuote = false;
                }

                continue;
            }

            if ($char === "'") {
                $inSingleQuote = true;
                $lineBuffer = '';
                $lineAtTopLevel = false;

                continue;
            }

            if ($char === '"') {
                $inDoubleQuote = true;
                $lineBuffer = '';
                $lineAtTopLevel = false;

                continue;
            }

            if ($char === '/' && ($i + 1) < $length && $chunk[$i + 1] === '*' && (($i + 2) >= $length || $chunk[$i + 2] !== '!')) {
                $inBlockComment = true;
                $i++;

                continue;
            }

            if ($char === "\n" || $char === ';') {
                if ($lineAtTopLevel && $lineBuffer !== '') {
                    $this->assertSafeSqlLine($lineBuffer, $allowedDatabase);
                }
                $lineBuffer = '';
                $lineAtTopLevel = true;

                continue;
            }

            if ($lineAtTopLevel && strlen($lineBuffer) < 512) {
                $lineBuffer .= $char;
            }
        }
    }

    protected function assertSafeSqlLine(string $line, string $allowedDatabase): void
    {
        $trimmed = ltrim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '--') || str_starts_with($trimmed, '#') || str_starts_with($trimmed, '/*')) {
            return;
        }

        if (preg_match('/^(?:CREATE|DROP|ALTER)\s+DATABASE\b/i', $trimmed)) {
            throw new RuntimeException('Backup contains disallowed database-level DDL statement (CREATE/DROP/ALTER DATABASE).');
        }

        if (preg_match('/^USE\s+`?([^`\s;]+)`?/i', $trimmed, $matches)) {
            if ($matches[1] !== $allowedDatabase) {
                throw new RuntimeException(sprintf(
                    'Backup contains disallowed USE [%s] statement targeting a database outside isolated verification [%s].',
                    $matches[1],
                    $allowedDatabase
                ));
            }
        }
    }

    /**
     * @param  array<string, string>  $dbConfig
     * @return array{
     *     base_tables: int,
     *     views: int,
     *     base_table_names: list<string>,
     *     view_names: list<string>,
     *     foreign_keys: int,
     *     triggers: int,
     *     routines: int,
     *     migrations_count: ?int
     * }
     */
    protected function inspectDatabaseMetadata(string $mysqlBinary, array $dbConfig, string $databaseName, int $timeout): array
    {
        $env = $this->buildProcessEnv($dbConfig['password']);
        $escapedSchema = str_replace("'", "''", $databaseName);

        $tablesQuery = sprintf(
            "SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.tables WHERE table_schema = '%s' ORDER BY TABLE_NAME;",
            $escapedSchema
        );
        $tablesResult = $this->executeMysqlProcess(
            $this->buildMysqlCommand($mysqlBinary, $dbConfig, ['-N', '-B', '-e', $tablesQuery]),
            $env,
            $timeout
        );

        if ($tablesResult['exit_code'] !== 0) {
            throw new RuntimeException('Failed to inspect restored tables: '.trim($tablesResult['stderr']));
        }

        $baseTables = [];
        $views = [];
        foreach (preg_split('/\r\n|\r|\n/', trim($tablesResult['stdout'])) ?: [] as $row) {
            if ($row === '') {
                continue;
            }
            $parts = explode("\t", $row);
            $name = $parts[0] ?? '';
            $type = strtoupper($parts[1] ?? 'BASE TABLE');
            if ($name === '') {
                continue;
            }
            if ($type === 'VIEW') {
                $views[] = $name;
            } else {
                $baseTables[] = $name;
            }
        }

        $objectsQuery = sprintf(
            "SELECT (SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema = '%s' AND constraint_type = 'FOREIGN KEY'), "
            ."(SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = '%s'), "
            ."(SELECT COUNT(*) FROM information_schema.routines WHERE routine_schema = '%s');",
            $escapedSchema,
            $escapedSchema,
            $escapedSchema
        );
        $objectsResult = $this->executeMysqlProcess(
            $this->buildMysqlCommand($mysqlBinary, $dbConfig, ['-N', '-B', '-e', $objectsQuery]),
            $env,
            $timeout
        );

        if ($objectsResult['exit_code'] !== 0) {
            throw new RuntimeException('Failed to inspect restored constraints, triggers, and routines: '.trim($objectsResult['stderr']));
        }

        $objectCounts = explode("\t", trim($objectsResult['stdout']));
        if (count($objectCounts) < 3) {
            throw new RuntimeException('Unexpected metadata query output when inspecting restored database objects.');
        }

        $migrationsCount = null;
        if (in_array('migrations', $baseTables, true)) {
            $migrationsCount = $this->queryExactTableCount($mysqlBinary, $dbConfig, $databaseName, 'migrations', $timeout);
        }

        return [
            'base_tables' => count($baseTables),
            'views' => count($views),
            'base_table_names' => $baseTables,
            'view_names' => $views,
            'foreign_keys' => (int) $objectCounts[0],
            'triggers' => (int) $objectCounts[1],
            'routines' => (int) $objectCounts[2],
            'migrations_count' => $migrationsCount,
        ];
    }

    /**
     * @param  array<string, string>  $sourceConfig
     * @param  array<string, string>  $verifyConfig
     * @param  array<string, mixed>  $sourceMeta
     * @param  array<string, mixed>  $restoredMeta
     */
    protected function assertMetadataParity(
        string $mysqlBinary,
        array $sourceConfig,
        array $verifyConfig,
        array $sourceMeta,
        array $restoredMeta,
        string $testDb,
        int $timeout
    ): void {
        $missingTables = array_values(array_diff($sourceMeta['base_table_names'], $restoredMeta['base_table_names']));
        if ($missingTables !== []) {
            throw new RuntimeException('Restored database is missing source tables: '.implode(', ', $missingTables));
        }

        $missingViews = array_values(array_diff($sourceMeta['view_names'], $restoredMeta['view_names']));
        if ($missingViews !== []) {
            throw new RuntimeException('Restored database is missing source views: '.implode(', ', $missingViews));
        }

        foreach (['foreign_keys' => 'foreign key constraints', 'triggers' => 'triggers', 'routines' => 'routines'] as $key => $label) {
            if ($restoredMeta[$key] !== $sourceMeta[$key]) {
                throw new RuntimeException(sprintf(
                    'Restored %s mismatch: expected %d, got %d.',
                    $label,
                    $sourceMeta[$key],
                    $restoredMeta[$key]
                ));
            }
        }

        foreach (self::REFERENCE_COUNT_TABLES as $table) {
            if (! in_array($table, $sourceMeta['base_table_names'], true)) {
                continue;
            }

            $sourceCount = $table === 'migrations' && $sourceMeta['migrations_count'] !== null
                ? $sourceMeta['migrations_count']
                : $this->queryExactTableCount($mysqlBinary, $sourceConfig, $sourceConfig['database'], $table, $timeout);
            $restoredCount = $table === 'migrations' && $restoredMeta['migrations_count'] !== null
                ? $restoredMeta['migrations_count']
                : $this->queryExactTableCount($mysqlBinary, $verifyConfig, $testDb, $table, $timeout);

            if ($restoredCount !== $sourceCount) {
                throw new RuntimeException(sprintf(
                    'Restored row count mismatch for [%s]: expected %d, got %d.',
                    $table,
                    $sourceCount,
                    $restoredCount
                ));
            }
        }

        foreach (self::CORE_PRESENCE_TABLES as $table) {
            if (! in_array($table, $sourceMeta['base_table_names'], true)) {
                continue;
            }

            $sourceHasRows = $this->queryTableHasRows($mysqlBinary, $sourceConfig, $sourceConfig['database'], $table, $timeout);
            if ($sourceHasRows) {
                $restoredHasRows = $this->queryTableHasRows($mysqlBinary, $verifyConfig, $testDb, $table, $timeout);
                if (! $restoredHasRows) {
                    throw new RuntimeException(sprintf('Restored core table [%s] is unexpectedly empty.', $table));
                }
            }
        }
    }

    /**
     * @param  array<string, string>  $dbConfig
     */
    protected function queryExactTableCount(string $mysqlBinary, array $dbConfig, string $database, string $table, int $timeout): int
    {
        $result = $this->executeMysqlProcess(
            $this->buildMysqlCommand($mysqlBinary, $dbConfig, [
                '-N',
                '-B',
                '-e',
                sprintf('SELECT COUNT(*) FROM `%s`.`%s`;', $database, $table),
            ]),
            $this->buildProcessEnv($dbConfig['password']),
            $timeout
        );

        if ($result['exit_code'] !== 0) {
            throw new RuntimeException(sprintf('Failed to count rows in [%s.%s]: %s', $database, $table, trim($result['stderr'])));
        }

        return (int) trim($result['stdout']);
    }

    /**
     * @param  array<string, string>  $dbConfig
     */
    protected function queryTableHasRows(string $mysqlBinary, array $dbConfig, string $database, string $table, int $timeout): bool
    {
        $result = $this->executeMysqlProcess(
            $this->buildMysqlCommand($mysqlBinary, $dbConfig, [
                '-N',
                '-B',
                '-e',
                sprintf('SELECT EXISTS(SELECT 1 FROM `%s`.`%s`);', $database, $table),
            ]),
            $this->buildProcessEnv($dbConfig['password']),
            $timeout
        );

        if ($result['exit_code'] !== 0) {
            throw new RuntimeException(sprintf('Failed to probe rows in [%s.%s]: %s', $database, $table, trim($result['stderr'])));
        }

        return trim($result['stdout']) === '1';
    }

    protected function fileContainsNonWhitespace(string $filePath): bool
    {
        $handle = $this->openReadFile($filePath);
        if ($handle === false) {
            return false;
        }

        try {
            while (! feof($handle)) {
                $chunk = fread($handle, self::STREAM_CHUNK_BYTES);
                if ($chunk === false) {
                    return false;
                }

                if ($chunk !== '' && trim($chunk) !== '') {
                    return true;
                }
            }

            return false;
        } finally {
            $this->closeStream($handle);
        }
    }

    /**
     * Execute mysqldump streaming stdout directly to $outputPath via an OS file descriptor (zero PHP dump buffering).
     *
     * @param  list<string>  $command
     * @param  array<string, string>  $env
     * @return array{exit_code: int, stderr: string}
     */
    protected function executeDumpProcess(array $command, array $env, int $timeout, string $outputPath): array
    {
        $mergedEnv = $this->mergeEnvironment($env);
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', $outputPath, 'wb'],
            2 => ['pipe', 'w'],
        ];

        $process = @proc_open($command, $descriptors, $pipes, null, $mergedEnv);
        if (! is_resource($process)) {
            throw new RuntimeException('Failed to start mysqldump process.');
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[2], false);

        $stderrTail = '';
        $startTime = microtime(true);
        $exitCode = -1;

        try {
            while (true) {
                $status = proc_get_status($process);
                $chunk = fread($pipes[2], 8192);
                if ($chunk !== false && $chunk !== '') {
                    $stderrTail .= $chunk;
                    if (strlen($stderrTail) > self::MAX_STDERR_BYTES) {
                        $stderrTail = substr($stderrTail, -self::MAX_STDERR_BYTES);
                    }
                }

                if (! $status['running']) {
                    $exitCode = $status['exitcode'];
                    break;
                }

                if ((microtime(true) - $startTime) > $timeout) {
                    @proc_terminate($process);
                    throw new RuntimeException(sprintf('mysqldump timed out after %d seconds.', $timeout));
                }

                usleep(10000);
            }

            while (! feof($pipes[2])) {
                $chunk = fread($pipes[2], 8192);
                if ($chunk === false || $chunk === '') {
                    break;
                }

                $stderrTail .= $chunk;
                if (strlen($stderrTail) > self::MAX_STDERR_BYTES) {
                    $stderrTail = substr($stderrTail, -self::MAX_STDERR_BYTES);
                }
            }
        } finally {
            if (is_resource($pipes[2])) {
                fclose($pipes[2]);
            }
            $closeCode = proc_close($process);
            if ($exitCode === -1) {
                $exitCode = $closeCode;
            }
        }

        return [
            'exit_code' => $exitCode,
            'stderr' => $stderrTail,
        ];
    }

    /**
     * @param  array<string, string>  $extraEnv
     * @return array<string, string>
     */
    protected function mergeEnvironment(array $extraEnv): array
    {
        $baseEnv = getenv();
        if (! is_array($baseEnv)) {
            $baseEnv = [];
        }

        if ($extraEnv === []) {
            return $baseEnv;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $baseEnv = array_diff_ukey($baseEnv, $extraEnv, 'strcasecmp');
        }

        return array_merge($baseEnv, $extraEnv);
    }

    /**
     * Execute a mysql client process (with streaming input when restoring).
     *
     * @param  list<string>  $command
     * @param  array<string, string>  $env
     * @return array{exit_code: int, stdout: string, stderr: string}
     */
    protected function executeMysqlProcess(array $command, array $env, int $timeout, mixed $input = null): array
    {
        $process = new Process($command, null, $env, $input, $timeout);

        if ($input !== null) {
            $process->disableOutput();
            $stderrTail = '';

            try {
                $exitCode = $process->run(function (string $type, string $data) use (&$stderrTail): void {
                    if ($type === Process::ERR) {
                        $stderrTail .= $data;
                        if (strlen($stderrTail) > self::MAX_STDERR_BYTES) {
                            $stderrTail = substr($stderrTail, -self::MAX_STDERR_BYTES);
                        }
                    }
                });
            } catch (ProcessTimedOutException $exception) {
                throw new RuntimeException(sprintf('mysql restore process timed out after %d seconds.', $timeout), 0, $exception);
            }

            return [
                'exit_code' => $exitCode,
                'stdout' => '',
                'stderr' => $stderrTail,
            ];
        }

        try {
            $exitCode = $process->run();
        } catch (ProcessTimedOutException $exception) {
            throw new RuntimeException(sprintf('mysql command timed out after %d seconds.', $timeout), 0, $exception);
        }

        return [
            'exit_code' => $exitCode,
            'stdout' => $process->getOutput(),
            'stderr' => $process->getErrorOutput(),
        ];
    }

    /**
     * @return resource|false
     */
    protected function openWriteFile(string $path)
    {
        return @fopen($path, 'wb');
    }

    /**
     * @return resource|false
     */
    protected function openReadFile(string $path)
    {
        return @fopen($path, 'rb');
    }

    /**
     * @param  resource  $handle
     */
    protected function writeStream($handle, string $data): int|false
    {
        return @fwrite($handle, $data);
    }

    /**
     * @param  resource  $handle
     */
    protected function flushStream($handle): bool
    {
        return @fflush($handle);
    }

    /**
     * @param  resource  $handle
     */
    protected function closeStream($handle): bool
    {
        return @fclose($handle);
    }

    /**
     * @return resource|false
     */
    protected function openGzipWrite(string $path)
    {
        return @gzopen($path, 'wb9');
    }

    /**
     * @param  resource  $handle
     */
    protected function writeGzip($handle, string $data): int|false
    {
        return @gzwrite($handle, $data);
    }

    /**
     * @param  resource  $handle
     */
    protected function closeGzip($handle): bool
    {
        return @gzclose($handle);
    }

    protected function renameFile(string $from, string $to): bool
    {
        return @rename($from, $to);
    }

    protected function deleteFile(string $path): bool
    {
        return @unlink($path);
    }

    protected function deleteFileIfExists(string $path): void
    {
        if ($this->fileExists($path)) {
            $this->deleteFile($path);
        }
    }

    protected function fileExists(string $path): bool
    {
        return file_exists($path);
    }

    protected function isRegularFile(string $path): bool
    {
        return is_file($path);
    }

    protected function isReadableFile(string $path): bool
    {
        return is_readable($path);
    }

    protected function getFileSize(string $path): int|false
    {
        clearstatcache(true, $path);

        return @filesize($path);
    }

    protected function isZlibAvailable(): bool
    {
        return function_exists('gzopen') && function_exists('gzwrite') && function_exists('gzclose');
    }

    protected function isCompressedFilename(string $path): bool
    {
        return str_ends_with(strtolower($path), '.gz');
    }

    protected function restrictFilePermissions(string $path): void
    {
        if (PHP_OS_FAMILY !== 'Windows' && $this->fileExists($path)) {
            @chmod($path, 0640);
        }
    }

    protected function isExecutableBinary(string $candidate): bool
    {
        if (! File::exists($candidate) || ! is_file($candidate)) {
            return false;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            return true;
        }

        return is_executable($candidate);
    }
}
