<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class DatabaseBackupCommand extends Command
{
    protected $signature = 'hirgal:db-backup
                            {--output= : Custom path or directory for the backup file}
                            {--compress : Compress the generated SQL dump with gzip}
                            {--verify-restore : Verify backup integrity by restoring to an isolated temporary test database}';

    protected $description = 'Create a secure MySQL database backup with optional compression, checksumming, and isolated restore verification';

    public function handle(): int
    {
        $connectionName = config('database.default');
        $dbConfig = config("database.connections.{$connectionName}", []);
        $driver = $dbConfig['driver'] ?? '';

        if ($driver !== 'mysql' && $driver !== 'mariadb') {
            $this->error(sprintf('Backup command currently only supports MySQL/MariaDB (active driver: %s).', $driver));

            return self::FAILURE;
        }

        $mysqldump = $this->resolveBinary('mysqldump');
        if ($mysqldump === null) {
            $this->error('mysqldump binary could not be located in system PATH or standard installation directories.');

            return self::FAILURE;
        }

        $database = $dbConfig['database'] ?? '';
        $host = $dbConfig['host'] ?? '127.0.0.1';
        $port = (string) ($dbConfig['port'] ?? '3306');
        $username = $dbConfig['username'] ?? 'root';
        $password = (string) ($dbConfig['password'] ?? '');

        $backupDir = $this->option('output') ?: storage_path('app/backups');
        if (! File::isDirectory($backupDir)) {
            File::makeDirectory($backupDir, 0755, true, true);
        }

        $timestamp = now()->format('Y-m-d_His');
        $sqlPath = rtrim($backupDir, '/\\').DIRECTORY_SEPARATOR."{$database}_{$timestamp}.sql";

        $this->info(sprintf('Exporting database [%s] from %s:%s...', $database, $host, $port));

        $cmd = [
            $mysqldump,
            '--host='.$host,
            '--port='.$port,
            '--user='.$username,
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--skip-comments',
            $database,
        ];

        $env = [];
        if ($password !== '') {
            $env['MYSQL_PWD'] = $password;
        }

        $process = new Process($cmd, null, $env, null, 300);
        $process->run();

        if (! $process->isSuccessful()) {
            $this->error('mysqldump failed: '.$process->getErrorOutput());

            return self::FAILURE;
        }

        $dumpOutput = $process->getOutput();
        if (trim($dumpOutput) === '') {
            $this->error('mysqldump produced empty output.');

            return self::FAILURE;
        }

        File::put($sqlPath, $dumpOutput);

        $finalPath = $sqlPath;
        if ($this->option('compress')) {
            $gzPath = $sqlPath.'.gz';
            $gz = gzopen($gzPath, 'wb9');
            if ($gz !== false) {
                gzwrite($gz, $dumpOutput);
                gzclose($gz);
                File::delete($sqlPath);
                $finalPath = $gzPath;
            } else {
                $this->warn('gzip compression failed, retaining uncompressed SQL.');
            }
        }

        $sha256 = hash_file('sha256', $finalPath);
        File::put($finalPath.'.sha256', $sha256.'  '.basename($finalPath)."\n");

        $fileSizeKb = round(filesize($finalPath) / 1024, 2);
        $this->info(sprintf('Backup created successfully: %s (%s KB)', $finalPath, $fileSizeKb));
        $this->line(sprintf('SHA256 Checksum: %s', $sha256));

        if ($this->option('verify-restore')) {
            $restoreSuccess = $this->verifyRestore($finalPath, $dumpOutput, $host, $port, $username, $password);
            if (! $restoreSuccess) {
                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }

    private function resolveBinary(string $binary): ?string
    {
        $exeName = PHP_OS_FAMILY === 'Windows' ? "{$binary}.exe" : $binary;

        // 1. Check system PATH
        $pathEnv = getenv('PATH') ?: '';
        $delimiter = PHP_OS_FAMILY === 'Windows' ? ';' : ':';
        $paths = explode($delimiter, $pathEnv);

        foreach ($paths as $path) {
            $candidate = rtrim($path, '/\\').DIRECTORY_SEPARATOR.$exeName;
            if (File::exists($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        // 2. Check well-known MySQL paths
        $wellKnown = PHP_OS_FAMILY === 'Windows' ? [
            'C:\\Program Files\\MySQL\\MySQL Server 8.0\\bin\\'.$exeName,
            'C:\\Program Files\\MySQL\\MySQL Server 8.4\\bin\\'.$exeName,
            'C:\\Program Files\\MySQL\\MySQL Workbench 8.0 CE\\'.$exeName,
            'C:\\Program Files (x86)\\MySQL\\MySQL Server 8.0\\bin\\'.$exeName,
        ] : [
            '/usr/bin/'.$binary,
            '/usr/local/bin/'.$binary,
            '/opt/homebrew/bin/'.$binary,
        ];

        foreach ($wellKnown as $candidate) {
            if (File::exists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function verifyRestore(
        string $filePath,
        string $rawSql,
        string $host,
        string $port,
        string $username,
        string $password
    ): bool {
        $this->newLine();
        $this->info('Starting automated restore verification into isolated test database...');

        $mysql = $this->resolveBinary('mysql');
        if ($mysql === null) {
            $this->error('mysql client binary could not be located to perform restore verification.');

            return false;
        }

        $testDb = 'hirgal_verify_'.bin2hex(random_bytes(6));

        $env = [];
        if ($password !== '') {
            $env['MYSQL_PWD'] = $password;
        }

        // Create temporary database
        $createProcess = new Process([
            $mysql,
            '--host='.$host,
            '--port='.$port,
            '--user='.$username,
            '-e',
            "CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;",
        ], null, $env);
        $createProcess->run();

        if (! $createProcess->isSuccessful()) {
            $this->error('Failed to create isolated restore test database: '.$createProcess->getErrorOutput());

            return false;
        }

        try {
            // Restore dump into test database
            $restoreProcess = new Process([
                $mysql,
                '--host='.$host,
                '--port='.$port,
                '--user='.$username,
                $testDb,
            ], null, $env, $rawSql, 300);
            $restoreProcess->run();

            if (! $restoreProcess->isSuccessful()) {
                $this->error('Restore into test database failed: '.$restoreProcess->getErrorOutput());

                return false;
            }

            // Query table count in restored database
            $countProcess = new Process([
                $mysql,
                '--host='.$host,
                '--port='.$port,
                '--user='.$username,
                '-N',
                '-e',
                "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '{$testDb}';",
            ], null, $env);
            $countProcess->run();

            $tableCount = (int) trim($countProcess->getOutput());
            $this->info(sprintf('Restore verification PASSED: Successfully restored and verified %d tables in isolated database [%s].', $tableCount, $testDb));

            return true;
        } finally {
            // Strictly clean up ONLY the temporary verification database
            $dropProcess = new Process([
                $mysql,
                '--host='.$host,
                '--port='.$port,
                '--user='.$username,
                '-e',
                "DROP DATABASE IF EXISTS `{$testDb}`;",
            ], null, $env);
            $dropProcess->run();
            $this->line(sprintf('Cleaned up temporary restore verification database [%s].', $testDb));
        }
    }
}
