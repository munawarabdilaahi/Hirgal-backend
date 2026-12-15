<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\Database\DatabaseBackupService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Mockery\MockInterface;
use Pdo\Mysql;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use Throwable;

class DatabaseBackupCommandTest extends TestCase
{
    /**
     * @var list<string>
     */
    private array $tempDirectories = [];

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        foreach ($this->tempDirectories as $dir) {
            if (is_dir($dir)) {
                File::deleteDirectory($dir);
            }
        }

        parent::tearDown();
    }

    public function test_db_backup_command_rejects_non_mysql_driver(): void
    {
        Config::set('database.default', 'sqlite');

        $this->artisan('hirgal:db-backup')
            ->expectsOutputToContain('Backup command currently only supports MySQL/MariaDB')
            ->assertExitCode(1);
    }

    public function test_backup_creation_streams_sql_writes_sha256_and_passes_safe_flags(): void
    {
        $dir = $this->makeTempDir();
        $this->configureDummyMysqlConnection([
            'unix_socket' => '/var/run/mysqld/mysqld.sock',
            'options' => defined('Pdo\\Mysql::ATTR_SSL_CA') ? [Mysql::ATTR_SSL_CA => '/etc/ssl/ca.pem'] : [],
        ]);

        $capturedCommand = [];
        $service = $this->partialMock(DatabaseBackupService::class, function (MockInterface $mock) use (&$capturedCommand): void {
            $mock->shouldAllowMockingProtectedMethods();
            $mock->shouldReceive('resolveBinary')->with('mysqldump')->once()->andReturn('/usr/bin/mysqldump');
            $mock->shouldReceive('executeDumpProcess')
                ->once()
                ->andReturnUsing(function (array $cmd, array $env, int $timeout, string $outputPath) use (&$capturedCommand): array {
                    $capturedCommand = $cmd;
                    $this->assertSame('secret-pass', $env['MYSQL_PWD'] ?? null);
                    $this->assertSame(1800, $timeout);
                    file_put_contents($outputPath, "-- MySQL dump\nCREATE TABLE `users` (`id` BIGINT PRIMARY KEY);\n-- Dump completed\n");

                    return ['exit_code' => 0, 'stderr' => ''];
                });
        });
        $this->app->instance(DatabaseBackupService::class, $service);

        $this->artisan('hirgal:db-backup', ['--output' => $dir])
            ->expectsOutputToContain('Backup created successfully:')
            ->assertExitCode(0);

        $this->assertContains('--socket=/var/run/mysqld/mysqld.sock', $capturedCommand);
        $this->assertContains('--default-character-set=utf8mb4', $capturedCommand);
        $this->assertContains('--single-transaction', $capturedCommand);
        $this->assertContains('--quick', $capturedCommand);
        $this->assertContains('--hex-blob', $capturedCommand);
        $this->assertContains('--routines', $capturedCommand);
        $this->assertContains('--triggers', $capturedCommand);
        $this->assertContains('--events', $capturedCommand);
        $this->assertContains('--no-tablespaces', $capturedCommand);
        if (defined('Pdo\\Mysql::ATTR_SSL_CA')) {
            $this->assertContains('--ssl-ca=/etc/ssl/ca.pem', $capturedCommand);
        }

        $sqlFiles = glob($dir.DIRECTORY_SEPARATOR.'*.sql') ?: [];
        $this->assertCount(1, $sqlFiles);
        $this->assertFileExists($sqlFiles[0].'.sha256');
        $this->assertSame([], glob($dir.DIRECTORY_SEPARATOR.'*.part.*') ?: []);

        $expectedHash = hash_file('sha256', $sqlFiles[0]);
        $this->assertStringContainsString($expectedHash.'  '.basename($sqlFiles[0]), (string) file_get_contents($sqlFiles[0].'.sha256'));
    }

    public function test_backup_fails_when_mysqldump_exits_non_zero_and_cleans_up_part_files(): void
    {
        $dir = $this->makeTempDir();
        $this->configureDummyMysqlConnection();

        $service = $this->partialMock(DatabaseBackupService::class, function (MockInterface $mock): void {
            $mock->shouldAllowMockingProtectedMethods();
            $mock->shouldReceive('resolveBinary')->with('mysqldump')->once()->andReturn('/usr/bin/mysqldump');
            $mock->shouldReceive('executeDumpProcess')
                ->once()
                ->andReturnUsing(function (array $cmd, array $env, int $timeout, string $outputPath): array {
                    file_put_contents($outputPath, "CREATE TABLE `partial` (`id` INT);\n");

                    return ['exit_code' => 2, 'stderr' => 'mysqldump: Got error 1045'];
                });
        });
        $this->app->instance(DatabaseBackupService::class, $service);

        $this->artisan('hirgal:db-backup', ['--output' => $dir])
            ->expectsOutputToContain('mysqldump failed:')
            ->assertExitCode(1);

        $this->assertSame([], glob($dir.DIRECTORY_SEPARATOR.'*') ?: []);
    }

    public function test_backup_fails_when_mysqldump_produces_empty_output(): void
    {
        $dir = $this->makeTempDir();
        $this->configureDummyMysqlConnection();

        $service = $this->partialMock(DatabaseBackupService::class, function (MockInterface $mock): void {
            $mock->shouldAllowMockingProtectedMethods();
            $mock->shouldReceive('resolveBinary')->with('mysqldump')->once()->andReturn('/usr/bin/mysqldump');
            $mock->shouldReceive('executeDumpProcess')
                ->once()
                ->andReturnUsing(function (array $cmd, array $env, int $timeout, string $outputPath): array {
                    file_put_contents($outputPath, "   \n\t  ");

                    return ['exit_code' => 0, 'stderr' => ''];
                });
        });
        $this->app->instance(DatabaseBackupService::class, $service);

        $this->artisan('hirgal:db-backup', ['--output' => $dir])
            ->expectsOutputToContain('mysqldump produced empty output.')
            ->assertExitCode(1);

        $this->assertSame([], glob($dir.DIRECTORY_SEPARATOR.'*') ?: []);
    }

    public function test_backup_fails_on_process_timeout_and_cleans_up_part_files(): void
    {
        $dir = $this->makeTempDir();
        $this->configureDummyMysqlConnection();

        $service = $this->partialMock(DatabaseBackupService::class, function (MockInterface $mock): void {
            $mock->shouldAllowMockingProtectedMethods();
            $mock->shouldReceive('resolveBinary')->with('mysqldump')->once()->andReturn('/usr/bin/mysqldump');
            $mock->shouldReceive('executeDumpProcess')
                ->once()
                ->andThrow(new RuntimeException('mysqldump timed out after 5 seconds.'));
        });
        $this->app->instance(DatabaseBackupService::class, $service);

        $this->artisan('hirgal:db-backup', ['--output' => $dir, '--timeout' => '5'])
            ->expectsOutputToContain('mysqldump timed out after 5 seconds.')
            ->assertExitCode(1);

        $this->assertSame([], glob($dir.DIRECTORY_SEPARATOR.'*') ?: []);
    }

    public function test_backup_fails_when_destination_is_unwritable(): void
    {
        $dir = $this->makeTempDir();
        $blockingFile = $dir.DIRECTORY_SEPARATOR.'not_a_directory';
        file_put_contents($blockingFile, 'occupied');
        $this->configureDummyMysqlConnection();

        $service = $this->partialMock(DatabaseBackupService::class, function (MockInterface $mock): void {
            $mock->shouldAllowMockingProtectedMethods();
            $mock->shouldReceive('resolveBinary')->with('mysqldump')->once()->andReturn('/usr/bin/mysqldump');
            $mock->shouldNotReceive('executeDumpProcess');
        });
        $this->app->instance(DatabaseBackupService::class, $service);

        $this->artisan('hirgal:db-backup', ['--output' => $blockingFile.DIRECTORY_SEPARATOR.'nested'])
            ->expectsOutputToContain('Unable to create backup directory')
            ->assertExitCode(1);
    }

    public function test_backup_cleans_up_partial_file_when_stream_write_fails(): void
    {
        $dir = $this->makeTempDir();
        $this->configureDummyMysqlConnection();

        $service = $this->partialMock(DatabaseBackupService::class, function (MockInterface $mock): void {
            $mock->shouldAllowMockingProtectedMethods();
            $mock->shouldReceive('resolveBinary')->with('mysqldump')->once()->andReturn('/usr/bin/mysqldump');
            $mock->shouldReceive('writeStream')->once()->andReturn(4);
            $mock->shouldReceive('executeDumpProcess')
                ->once()
                ->andReturnUsing(function (array $cmd, array $env, int $timeout, string $outputPath): array {
                    file_put_contents($outputPath, "CREATE TABLE `users` (`id` INT);\n");

                    return ['exit_code' => 0, 'stderr' => ''];
                });
        });
        $this->app->instance(DatabaseBackupService::class, $service);

        $this->artisan('hirgal:db-backup', ['--output' => $dir])
            ->expectsOutputToContain('Failed to write SHA-256 checksum payload.')
            ->assertExitCode(1);

        // .part files must be cleaned up on failure
        $this->assertSame([], glob($dir.DIRECTORY_SEPARATOR.'*.part.*') ?: []);
    }

    public function test_consecutive_backups_within_same_second_produce_unique_filenames(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 10:15:30'));
        $dir = $this->makeTempDir();
        $this->configureDummyMysqlConnection();

        $service = $this->partialMock(DatabaseBackupService::class, function (MockInterface $mock): void {
            $mock->shouldAllowMockingProtectedMethods();
            $mock->shouldReceive('resolveBinary')->with('mysqldump')->twice()->andReturn('/usr/bin/mysqldump');
            $mock->shouldReceive('executeDumpProcess')
                ->twice()
                ->andReturnUsing(function (array $cmd, array $env, int $timeout, string $outputPath): array {
                    file_put_contents($outputPath, "CREATE TABLE `users` (`id` INT);\n");

                    return ['exit_code' => 0, 'stderr' => ''];
                });
        });
        $this->app->instance(DatabaseBackupService::class, $service);

        $this->artisan('hirgal:db-backup', ['--output' => $dir])->assertExitCode(0);
        $this->artisan('hirgal:db-backup', ['--output' => $dir])->assertExitCode(0);

        $sqlFiles = glob($dir.DIRECTORY_SEPARATOR.'*.sql') ?: [];
        $this->assertCount(2, $sqlFiles);
        $this->assertNotSame($sqlFiles[0], $sqlFiles[1]);
    }

    public function test_compression_creates_valid_gzip_and_removes_uncompressed_sql(): void
    {
        $dir = $this->makeTempDir();
        $this->configureDummyMysqlConnection();

        $service = $this->partialMock(DatabaseBackupService::class, function (MockInterface $mock): void {
            $mock->shouldAllowMockingProtectedMethods();
            $mock->shouldReceive('resolveBinary')->with('mysqldump')->once()->andReturn('/usr/bin/mysqldump');
            $mock->shouldReceive('executeDumpProcess')
                ->once()
                ->andReturnUsing(function (array $cmd, array $env, int $timeout, string $outputPath): array {
                    file_put_contents($outputPath, "CREATE TABLE `projects` (`id` BIGINT PRIMARY KEY);\n");

                    return ['exit_code' => 0, 'stderr' => ''];
                });
        });
        $this->app->instance(DatabaseBackupService::class, $service);

        $this->artisan('hirgal:db-backup', ['--output' => $dir, '--compress' => true])
            ->expectsOutputToContain('Backup created successfully:')
            ->assertExitCode(0);

        $gzFiles = glob($dir.DIRECTORY_SEPARATOR.'*.sql.gz') ?: [];
        $this->assertCount(1, $gzFiles);
        $this->assertSame([], glob($dir.DIRECTORY_SEPARATOR.'*.sql') ?: []);
        $this->assertFileExists($gzFiles[0].'.sha256');
        $this->assertGreaterThan(0, $service->validateGzipIntegrity($gzFiles[0]));
    }

    public function test_compression_open_failure_returns_nonzero_and_preserves_original_sql(): void
    {
        $dir = $this->makeTempDir();
        $this->configureDummyMysqlConnection();

        $service = $this->partialMock(DatabaseBackupService::class, function (MockInterface $mock): void {
            $mock->shouldAllowMockingProtectedMethods();
            $mock->shouldReceive('resolveBinary')->with('mysqldump')->once()->andReturn('/usr/bin/mysqldump');
            $mock->shouldReceive('executeDumpProcess')
                ->once()
                ->andReturnUsing(function (array $cmd, array $env, int $timeout, string $outputPath): array {
                    file_put_contents($outputPath, "CREATE TABLE `users` (`id` INT);\n");

                    return ['exit_code' => 0, 'stderr' => ''];
                });
            $mock->shouldReceive('openGzipWrite')->once()->andReturn(false);
        });
        $this->app->instance(DatabaseBackupService::class, $service);

        $this->artisan('hirgal:db-backup', ['--output' => $dir, '--compress' => true])
            ->expectsOutputToContain('Valid uncompressed backup preserved at:')
            ->assertExitCode(1);

        $sqlFiles = glob($dir.DIRECTORY_SEPARATOR.'*.sql') ?: [];
        $this->assertCount(1, $sqlFiles);
        $this->assertSame("CREATE TABLE `users` (`id` INT);\n", file_get_contents($sqlFiles[0]));
        $this->assertSame([], glob($dir.DIRECTORY_SEPARATOR.'*.gz*') ?: []);
    }

    public function test_compression_incomplete_write_returns_nonzero_and_preserves_original_sql(): void
    {
        $dir = $this->makeTempDir();
        $this->configureDummyMysqlConnection();

        $service = $this->partialMock(DatabaseBackupService::class, function (MockInterface $mock): void {
            $mock->shouldAllowMockingProtectedMethods();
            $mock->shouldReceive('resolveBinary')->with('mysqldump')->once()->andReturn('/usr/bin/mysqldump');
            $mock->shouldReceive('executeDumpProcess')
                ->once()
                ->andReturnUsing(function (array $cmd, array $env, int $timeout, string $outputPath): array {
                    file_put_contents($outputPath, "CREATE TABLE `tasks` (`id` INT);\n");

                    return ['exit_code' => 0, 'stderr' => ''];
                });
            $mock->shouldReceive('writeGzip')->once()->andReturn(2);
        });
        $this->app->instance(DatabaseBackupService::class, $service);

        $this->artisan('hirgal:db-backup', ['--output' => $dir, '--compress' => true])
            ->expectsOutputToContain('Failed to write complete compressed chunk')
            ->assertExitCode(1);

        $sqlFiles = glob($dir.DIRECTORY_SEPARATOR.'*.sql') ?: [];
        $this->assertCount(1, $sqlFiles);
        $this->assertSame([], glob($dir.DIRECTORY_SEPARATOR.'*.sql.gz') ?: []);
        $this->assertSame([], glob($dir.DIRECTORY_SEPARATOR.'*.part.*') ?: []);
    }

    public function test_compression_close_failure_returns_nonzero_and_preserves_original_sql(): void
    {
        $dir = $this->makeTempDir();
        $this->configureDummyMysqlConnection();

        $service = $this->partialMock(DatabaseBackupService::class, function (MockInterface $mock): void {
            $mock->shouldAllowMockingProtectedMethods();
            $mock->shouldReceive('resolveBinary')->with('mysqldump')->once()->andReturn('/usr/bin/mysqldump');
            $mock->shouldReceive('executeDumpProcess')
                ->once()
                ->andReturnUsing(function (array $cmd, array $env, int $timeout, string $outputPath): array {
                    file_put_contents($outputPath, "CREATE TABLE `habits` (`id` INT);\n");

                    return ['exit_code' => 0, 'stderr' => ''];
                });
            $mock->shouldReceive('closeGzip')->once()->andReturn(false);
        });
        $this->app->instance(DatabaseBackupService::class, $service);

        $this->artisan('hirgal:db-backup', ['--output' => $dir, '--compress' => true])
            ->expectsOutputToContain('Failed to finalize gzip backup stream cleanly.')
            ->assertExitCode(1);

        $sqlFiles = glob($dir.DIRECTORY_SEPARATOR.'*.sql') ?: [];
        $this->assertCount(1, $sqlFiles);
        $this->assertSame([], glob($dir.DIRECTORY_SEPARATOR.'*.sql.gz') ?: []);
        $this->assertSame([], glob($dir.DIRECTORY_SEPARATOR.'*.part.*') ?: []);
    }

    public function test_verification_rejects_missing_empty_missing_checksum_bad_checksum_and_corrupted_gzip(): void
    {
        $dir = $this->makeTempDir();
        $this->configureDummyMysqlConnection();

        // 1. Missing file
        $this->artisan('hirgal:db-verify', ['file' => $dir.DIRECTORY_SEPARATOR.'missing.sql'])
            ->expectsOutputToContain('does not exist')
            ->assertExitCode(1);

        // 2. Empty file
        $emptySql = $dir.DIRECTORY_SEPARATOR.'empty.sql';
        file_put_contents($emptySql, '');
        $this->artisan('hirgal:db-verify', ['file' => $emptySql])
            ->expectsOutputToContain('Backup file is empty')
            ->assertExitCode(1);

        // 3. Missing checksum
        $noShaSql = $dir.DIRECTORY_SEPARATOR.'no_sha.sql';
        file_put_contents($noShaSql, "CREATE TABLE `t` (`id` INT);\n");
        $this->artisan('hirgal:db-verify', ['file' => $noShaSql])
            ->expectsOutputToContain('SHA-256 checksum file is missing')
            ->assertExitCode(1);

        // 4. Incorrect checksum
        file_put_contents($noShaSql.'.sha256', str_repeat('0', 64).'  '.basename($noShaSql)."\n");
        $this->artisan('hirgal:db-verify', ['file' => $noShaSql])
            ->expectsOutputToContain('SHA-256 checksum verification failed')
            ->assertExitCode(1);

        // 5. Corrupted gzip (even with matching sha256)
        $corruptGz = $dir.DIRECTORY_SEPARATOR.'corrupt.sql.gz';
        $validGz = (string) gzencode("CREATE TABLE `t` (`id` INT);\n", 9);
        file_put_contents($corruptGz, substr($validGz, 0, -6));
        file_put_contents($corruptGz.'.sha256', hash_file('sha256', $corruptGz).'  '.basename($corruptGz)."\n");

        $this->artisan('hirgal:db-verify', ['file' => $corruptGz])
            ->expectsOutputToContain('truncated (incomplete gzip stream)')
            ->assertExitCode(1);

        // 6. Plaintext disguised as .sql.gz
        $fakeGz = $dir.DIRECTORY_SEPARATOR.'plain.sql.gz';
        file_put_contents($fakeGz, "CREATE TABLE `t` (`id` INT);\n");
        file_put_contents($fakeGz.'.sha256', hash_file('sha256', $fakeGz).'  '.basename($fakeGz)."\n");

        $this->artisan('hirgal:db-verify', ['file' => $fakeGz])
            ->expectsOutputToContain('not a valid gzip stream')
            ->assertExitCode(1);

        // 7. Unsupported extension
        $txtFile = $dir.DIRECTORY_SEPARATOR.'backup.txt';
        file_put_contents($txtFile, 'invalid');
        $this->artisan('hirgal:db-verify', ['file' => $txtFile])
            ->expectsOutputToContain('Unsupported backup file extension')
            ->assertExitCode(1);
    }

    public function test_verification_rejects_database_switching_statements_and_allows_string_literals(): void
    {
        $dir = $this->makeTempDir();
        $this->configureDummyMysqlConnection();

        $unsafeSql = $dir.DIRECTORY_SEPARATOR.'unsafe.sql';
        file_put_contents($unsafeSql, "CREATE TABLE `t` (`id` INT);\nUSE `hirgal_production`;\nDROP TABLE `users`;\n");
        file_put_contents($unsafeSql.'.sha256', hash_file('sha256', $unsafeSql).'  '.basename($unsafeSql)."\n");

        $dropped = false;
        $service = $this->partialMock(DatabaseBackupService::class, function (MockInterface $mock) use (&$dropped): void {
            $mock->shouldAllowMockingProtectedMethods();
            $mock->shouldReceive('resolveBinary')->with('mysql')->once()->andReturn('/usr/bin/mysql');
            $mock->shouldReceive('executeMysqlProcess')
                ->andReturnUsing(function (array $cmd, array $env, int $timeout, mixed $input = null) use (&$dropped): array {
                    $joined = implode(' ', $cmd);
                    if (str_contains($joined, 'CREATE DATABASE')) {
                        return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
                    }
                    if (str_contains($joined, 'DROP DATABASE IF EXISTS')) {
                        $dropped = true;

                        return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
                    }
                    if ($input instanceof \Traversable) {
                        foreach ($input as $_chunk) {
                            // Consumes stream and triggers SQL guard
                        }
                    }

                    return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
                });
        });
        $this->app->instance(DatabaseBackupService::class, $service);

        $this->artisan('hirgal:db-verify', ['file' => $unsafeSql])
            ->expectsOutputToContain('disallowed USE [hirgal_production] statement')
            ->assertExitCode(1);

        $this->assertTrue($dropped);

        // Now verify safe SQL containing 'USE' inside a string literal succeeds
        $safeSql = $dir.DIRECTORY_SEPARATOR.'safe_literal.sql';
        file_put_contents($safeSql, "CREATE TABLE `comments` (`body` TEXT);\nINSERT INTO `comments` VALUES ('Please\nUSE hirgal_production safely');\n");
        file_put_contents($safeSql.'.sha256', hash_file('sha256', $safeSql).'  '.basename($safeSql)."\n");

        $service2 = $this->partialMock(DatabaseBackupService::class, function (MockInterface $mock): void {
            $mock->shouldAllowMockingProtectedMethods();
            $mock->shouldReceive('resolveBinary')->with('mysql')->once()->andReturn('/usr/bin/mysql');
            $mock->shouldReceive('executeMysqlProcess')
                ->andReturnUsing(function (array $cmd, array $env, int $timeout, mixed $input = null): array {
                    $joined = implode(' ', $cmd);
                    if (str_contains($joined, 'CREATE DATABASE') || str_contains($joined, 'DROP DATABASE IF EXISTS')) {
                        return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
                    }
                    if ($input instanceof \Traversable) {
                        foreach ($input as $_chunk) {
                        }

                        return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
                    }
                    if (str_contains($joined, 'information_schema.tables')) {
                        return ['exit_code' => 0, 'stdout' => "comments\tBASE TABLE\n", 'stderr' => ''];
                    }
                    if (str_contains($joined, 'information_schema.table_constraints')) {
                        return ['exit_code' => 0, 'stdout' => "0\t0\t0\n", 'stderr' => ''];
                    }

                    return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
                });
        });
        $this->app->instance(DatabaseBackupService::class, $service2);

        $this->artisan('hirgal:db-verify', ['file' => $safeSql])
            ->expectsOutputToContain('Backup verification PASSED')
            ->assertExitCode(0);
    }

    public function test_verification_fails_on_restore_error_failed_count_query_zero_tables_schema_mismatch_and_failed_cleanup(): void
    {
        $dir = $this->makeTempDir();
        $this->configureDummyMysqlConnection();

        $sql = $dir.DIRECTORY_SEPARATOR.'valid.sql';
        file_put_contents($sql, "CREATE TABLE `users` (`id` INT);\n");
        file_put_contents($sql.'.sha256', hash_file('sha256', $sql).'  '.basename($sql)."\n");

        // 1. Failed restore / truncated SQL error from mysql
        $this->mockVerifySequence($sql, restoreExit: 1, restoreStderr: 'ERROR 1064: You have an error in your SQL syntax');
        $this->artisan('hirgal:db-verify', ['file' => $sql])
            ->expectsOutputToContain('Restore into isolated verification database failed')
            ->assertExitCode(1);

        // 2. Failed table-count query MUST NOT pass as 0 tables
        $this->mockVerifySequence($sql, tablesExit: 1, tablesStderr: 'ERROR 2006: MySQL server has gone away');
        $this->artisan('hirgal:db-verify', ['file' => $sql])
            ->expectsOutputToContain('Failed to inspect restored tables')
            ->assertExitCode(1);

        // 3. Zero restored tables MUST fail
        $this->mockVerifySequence($sql, tablesStdout: '');
        $this->artisan('hirgal:db-verify', ['file' => $sql])
            ->expectsOutputToContain('zero base tables were restored')
            ->assertExitCode(1);

        // 4. Schema mismatch with --compare-source MUST fail
        $this->mockVerifySequence(
            $sql,
            tablesStdout: "users\tBASE TABLE\n",
            sourceTablesStdout: "migrations\tBASE TABLE\nusers\tBASE TABLE\n"
        );
        $this->artisan('hirgal:db-verify', ['file' => $sql, '--compare-source' => true])
            ->expectsOutputToContain('missing source tables: migrations')
            ->assertExitCode(1);

        // 5. Failed DROP DATABASE cleanup MUST fail loudly
        $this->mockVerifySequence($sql, tablesStdout: "users\tBASE TABLE\n", dropExit: 1, dropStderr: 'DROP DATABASE denied');
        $this->artisan('hirgal:db-verify', ['file' => $sql])
            ->expectsOutputToContain('cleanup failed for temporary verification database')
            ->assertExitCode(1);
    }

    public function test_standalone_db_verify_reads_and_validates_sql_and_sql_gz_without_modifying_artifacts(): void
    {
        $dir = $this->makeTempDir();
        $this->configureDummyMysqlConnection();

        $gzPath = $dir.DIRECTORY_SEPARATOR.'snapshot.sql.gz';
        $rawSql = "CREATE TABLE `migrations` (`id` INT);\nCREATE TABLE `users` (`id` INT);\n";
        file_put_contents($gzPath, (string) gzencode($rawSql, 9));
        $sha = hash_file('sha256', $gzPath);
        file_put_contents($gzPath.'.sha256', $sha.'  '.basename($gzPath)."\n");
        $originalBytes = file_get_contents($gzPath);

        $streamedSql = '';
        $service = $this->partialMock(DatabaseBackupService::class, function (MockInterface $mock) use (&$streamedSql): void {
            $mock->shouldAllowMockingProtectedMethods();
            $mock->shouldReceive('resolveBinary')->with('mysql')->once()->andReturn('/usr/bin/mysql');
            $mock->shouldReceive('executeMysqlProcess')
                ->andReturnUsing(function (array $cmd, array $env, int $timeout, mixed $input = null) use (&$streamedSql): array {
                    $joined = implode(' ', $cmd);
                    if (str_contains($joined, 'CREATE DATABASE') || str_contains($joined, 'DROP DATABASE IF EXISTS')) {
                        return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
                    }
                    if ($input instanceof \Traversable) {
                        $this->assertContains('--one-database', $cmd);
                        foreach ($input as $chunk) {
                            $streamedSql .= $chunk;
                        }

                        return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
                    }
                    if (str_contains($joined, 'information_schema.tables')) {
                        return ['exit_code' => 0, 'stdout' => "migrations\tBASE TABLE\nusers\tBASE TABLE\n", 'stderr' => ''];
                    }
                    if (str_contains($joined, 'information_schema.table_constraints')) {
                        return ['exit_code' => 0, 'stdout' => "1\t0\t0\n", 'stderr' => ''];
                    }
                    if (str_contains($joined, 'SELECT COUNT(*) FROM') && str_contains($joined, 'migrations')) {
                        return ['exit_code' => 0, 'stdout' => "19\n", 'stderr' => ''];
                    }

                    return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
                });
        });
        $this->app->instance(DatabaseBackupService::class, $service);

        $this->artisan('hirgal:db-verify', ['file' => $gzPath])
            ->expectsOutputToContain('Backup verification PASSED')
            ->assertExitCode(0);

        $this->assertSame($rawSql, $streamedSql);
        $this->assertSame($originalBytes, file_get_contents($gzPath));
        $this->assertSame($sha.'  '.basename($gzPath)."\n", file_get_contents($gzPath.'.sha256'));

        // Also verify standalone uncompressed .sql artifact without modifying it
        $sqlPath = $dir.DIRECTORY_SEPARATOR.'snapshot.sql';
        file_put_contents($sqlPath, $rawSql);
        $sqlSha = hash_file('sha256', $sqlPath);
        file_put_contents($sqlPath.'.sha256', $sqlSha.'  '.basename($sqlPath)."\n");

        $streamedPlainSql = '';
        $servicePlain = $this->partialMock(DatabaseBackupService::class, function (MockInterface $mock) use (&$streamedPlainSql): void {
            $mock->shouldAllowMockingProtectedMethods();
            $mock->shouldReceive('resolveBinary')->with('mysql')->once()->andReturn('/usr/bin/mysql');
            $mock->shouldReceive('executeMysqlProcess')
                ->andReturnUsing(function (array $cmd, array $env, int $timeout, mixed $input = null) use (&$streamedPlainSql): array {
                    $joined = implode(' ', $cmd);
                    if (str_contains($joined, 'CREATE DATABASE') || str_contains($joined, 'DROP DATABASE IF EXISTS')) {
                        return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
                    }
                    if ($input instanceof \Traversable) {
                        foreach ($input as $chunk) {
                            $streamedPlainSql .= $chunk;
                        }

                        return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
                    }
                    if (str_contains($joined, 'information_schema.tables')) {
                        return ['exit_code' => 0, 'stdout' => "migrations\tBASE TABLE\nusers\tBASE TABLE\n", 'stderr' => ''];
                    }
                    if (str_contains($joined, 'information_schema.table_constraints')) {
                        return ['exit_code' => 0, 'stdout' => "1\t0\t0\n", 'stderr' => ''];
                    }
                    if (str_contains($joined, 'SELECT COUNT(*) FROM') && str_contains($joined, 'migrations')) {
                        return ['exit_code' => 0, 'stdout' => "19\n", 'stderr' => ''];
                    }

                    return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
                });
        });
        $this->app->instance(DatabaseBackupService::class, $servicePlain);

        $this->artisan('hirgal:db-verify', ['file' => $sqlPath])
            ->expectsOutputToContain('Backup verification PASSED')
            ->assertExitCode(0);

        $this->assertSame($rawSql, $streamedPlainSql);
        $this->assertSame($rawSql, file_get_contents($sqlPath));
    }

    public function test_mysql_integration_creates_compressed_backup_verifies_from_saved_file_and_detects_corruption(): void
    {
        try {
            DB::connection('mysql_test')->getPdo();
        } catch (Throwable $exception) {
            $this->fail('MySQL test connection unavailable for required Phase 2D integration test: '.$exception->getMessage());
        }

        $service = app(DatabaseBackupService::class);
        if ($service->resolveBinary('mysqldump') === null || $service->resolveBinary('mysql') === null) {
            $this->fail('mysqldump or mysql client binary is not available for required Phase 2D integration test.');
        }

        $sourceDb = 'hirgal_backup_src_'.bin2hex(random_bytes(5));
        $dir = $this->makeTempDir();

        DB::connection('mysql_test')->statement("CREATE DATABASE `{$sourceDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        $originalDefault = config('database.default');
        $originalConnections = config('database.connections');

        try {
            $srcConfig = config('database.connections.mysql_test');
            $srcConfig['database'] = $sourceDb;
            Config::set('database.connections.mysql_backup_src', $srcConfig);
            DB::purge('mysql_backup_src');

            Artisan::call('migrate', [
                '--database' => 'mysql_backup_src',
                '--force' => true,
                '--no-interaction' => true,
            ]);

            // Create a trigger in the isolated test DB to confirm trigger backup & verification
            DB::connection('mysql_backup_src')->unprepared(
                'CREATE TRIGGER trg_users_bi BEFORE INSERT ON users FOR EACH ROW BEGIN SET NEW.name = TRIM(NEW.name); END'
            );

            // Seed real application records (including utf8mb4 emoji and foreign key relationships)
            Config::set('database.default', 'mysql_backup_src');
            $user = User::factory()->create(['name' => '  Backup Auditor 🚀  ']);
            $project = Project::factory()->create(['owner_id' => $user->id, 'name' => 'Phase 2 Backup Audit']);
            Task::factory()->create(['project_id' => $project->id, 'creator_id' => $user->id, 'title' => 'Verify restore integrity']);

            $this->assertSame('Backup Auditor 🚀', $user->fresh()->name);

            // 1. Run real backup + isolated restore verification
            $this->artisan('hirgal:db-backup', [
                '--output' => $dir,
                '--compress' => true,
                '--verify-restore' => true,
                '--connection' => 'mysql_backup_src',
                '--verify-connection' => 'mysql_test',
            ])
                ->expectsOutputToContain('Backup created successfully:')
                ->expectsOutputToContain('Restore verification PASSED:')
                ->assertExitCode(0);

            $gzFiles = glob($dir.DIRECTORY_SEPARATOR.'*.sql.gz') ?: [];
            $this->assertCount(1, $gzFiles);
            $gzPath = $gzFiles[0];
            $this->assertFileExists($gzPath.'.sha256');

            // 2. Standalone verify command against the saved .sql.gz artifact with source parity comparison
            $this->artisan('hirgal:db-verify', [
                'file' => $gzPath,
                '--connection' => 'mysql_backup_src',
                '--verify-connection' => 'mysql_test',
                '--compare-source' => true,
            ])
                ->expectsOutputToContain('Backup verification PASSED:')
                ->assertExitCode(0);

            // 3. Confirm no hirgal_verify_* temporary databases remain
            $leftoverVerifyDbs = DB::connection('mysql_test')->select("SHOW DATABASES LIKE 'hirgal_verify_%'");
            $this->assertSame([], $leftoverVerifyDbs);

            // 4. Confirm source DB data remains intact and untouched
            $this->assertSame(1, DB::connection('mysql_backup_src')->table('users')->count());
            $this->assertSame(1, DB::connection('mysql_backup_src')->table('projects')->count());
            $this->assertSame(1, DB::connection('mysql_backup_src')->table('tasks')->count());

            // 5. Corrupt saved .sql.gz artifact on disk and confirm verification FAILS even if checksum is recomputed
            $bytes = (string) file_get_contents($gzPath);
            $midpoint = intdiv(strlen($bytes), 2);
            $bytes[$midpoint] = chr(ord($bytes[$midpoint]) ^ 0xFF);
            file_put_contents($gzPath, $bytes);

            $this->artisan('hirgal:db-verify', ['file' => $gzPath, '--verify-connection' => 'mysql_test'])
                ->expectsOutputToContain('SHA-256 checksum verification failed')
                ->assertExitCode(1);

            file_put_contents($gzPath.'.sha256', hash_file('sha256', $gzPath).'  '.basename($gzPath)."\n");
            $this->artisan('hirgal:db-verify', ['file' => $gzPath, '--verify-connection' => 'mysql_test'])
                ->expectsOutputToContain('Backup verification FAILED:')
                ->assertExitCode(1);
        } finally {
            Config::set('database.default', $originalDefault);
            Config::set('database.connections', $originalConnections);
            DB::purge('mysql_backup_src');
            DB::connection('mysql_test')->statement("DROP DATABASE IF EXISTS `{$sourceDb}`");
        }
    }

    public function test_streaming_backup_and_verify_succeed_for_large_dump_under_strict_memory_limit(): void
    {
        $dir = $this->makeTempDir();
        $runnerScript = $dir.DIRECTORY_SEPARATOR.'memory_probe.php';
        $basePath = base_path();

        // Subprocess generates a ~40 MB SQL dump stream via fake mysqldump, compresses to .sql.gz,
        // verifies checksum + gzip integrity, and streams decompressed SQL into a fake mysql reader
        // while PHP memory_limit is capped at 32M (well below the 40 MB payload size).
        $script = <<<'PHP'
<?php
require $argv[1] . '/vendor/autoload.php';
$app = require $argv[1] . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$workDir = $argv[2];
$fakeDumpScript = $workDir . '/fake_mysqldump.php';
$fakeMysqlScript = $workDir . '/fake_mysql.php';

file_put_contents($fakeDumpScript, <<<'DUMP'
<?php
echo "CREATE TABLE `large_logs` (`id` INT, `payload` TEXT);\n";
$line = "INSERT INTO `large_logs` VALUES (1, '" . str_repeat('A', 960) . "');\n";
for ($i = 0; $i < 42000; $i++) { // ~42 MB uncompressed SQL stream
    echo $line;
}
DUMP);

file_put_contents($fakeMysqlScript, <<<'MYSQL'
<?php
$cmd = implode(' ', $argv);
if (str_contains($cmd, 'information_schema.tables')) {
    echo "large_logs\tBASE TABLE\n";
    exit(0);
}
if (str_contains($cmd, 'information_schema.table_constraints')) {
    echo "0\t0\t0\n";
    exit(0);
}
if (str_contains($cmd, 'CREATE DATABASE') || str_contains($cmd, 'DROP DATABASE')) {
    exit(0);
}
$stdin = fopen('php://stdin', 'rb');
$bytes = 0;
while (!feof($stdin)) {
    $buf = fread($stdin, 65536);
    if ($buf === false) { exit(1); }
    $bytes += strlen($buf);
}
fclose($stdin);
if ($bytes < 40000000) { exit(2); }
exit(0);
MYSQL);

$makeWrapper = static function (string $name, string $targetPhp) use ($workDir): string {
    if (PHP_OS_FAMILY === 'Windows') {
        $wrapper = $workDir . '/' . $name . '.cmd';
        file_put_contents($wrapper, "@echo off\r\n\"" . PHP_BINARY . "\" \"" . $targetPhp . "\" %*\r\n");
        return $wrapper;
    }
    $wrapper = $workDir . '/' . $name;
    file_put_contents($wrapper, "#!/usr/bin/env sh\n\"" . PHP_BINARY . "\" \"" . $targetPhp . "\" \"$@\"\n");
    chmod($wrapper, 0755);
    return $wrapper;
};

$dumpBin = $makeWrapper('mysqldump', $fakeDumpScript);
$mysqlBin = $makeWrapper('mysql', $fakeMysqlScript);

config([
    'database.default' => 'mysql',
    'database.connections.mysql.database' => 'hirgal_mem_test',
    'database.connections.mysql.password' => '',
]);

$service = new class($dumpBin, $mysqlBin) extends App\Services\Database\DatabaseBackupService {
    public function __construct(private string $dumpBin, private string $mysqlBin) {}
    public function resolveBinary(string $binary): ?string {
        return $binary === 'mysqldump' ? $this->dumpBin : ($binary === 'mysql' ? $this->mysqlBin : null);
    }
};

$backup = $service->createBackup([
    'output' => $workDir . '/out',
    'compress' => true,
    'timeout' => 120,
]);

$verify = $service->verifyBackup($backup['file_path'], ['timeout' => 120]);

echo json_encode([
    'peak_bytes' => memory_get_peak_usage(true),
    'compressed_bytes' => $backup['size_bytes'],
    'base_tables' => $verify['base_tables'],
    'cleanup_verified' => $verify['cleanup_verified'],
], JSON_THROW_ON_ERROR);
PHP;

        file_put_contents($runnerScript, $script);

        $process = new Process([PHP_BINARY, '-d', 'memory_limit=32M', $runnerScript, $basePath, $dir], $basePath, null, null, 120);
        $process->run();

        $this->assertTrue(
            $process->isSuccessful(),
            sprintf("Subprocess failed (exit %d):\nSTDOUT: %s\nSTDERR: %s", $process->getExitCode(), $process->getOutput(), $process->getErrorOutput())
        );

        $metrics = json_decode(trim($process->getOutput()), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $metrics['base_tables']);
        $this->assertTrue($metrics['cleanup_verified']);
        $this->assertLessThanOrEqual(32 * 1024 * 1024, $metrics['peak_bytes']);
    }

    private function makeTempDir(): string
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hirgal_backup_test_'.bin2hex(random_bytes(5));
        mkdir($dir, 0755, true);
        $this->tempDirectories[] = $dir;

        return $dir;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function configureDummyMysqlConnection(array $overrides = []): void
    {
        Config::set('database.default', 'mysql');
        Config::set('database.connections.mysql', array_merge([
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => '3306',
            'database' => 'hirgal_test_db',
            'username' => 'tester',
            'password' => 'secret-pass',
            'unix_socket' => '',
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'options' => [],
        ], $overrides));
    }

    private function mockVerifySequence(
        string $expectedPath,
        int $restoreExit = 0,
        string $restoreStderr = '',
        int $tablesExit = 0,
        string $tablesStdout = "users\tBASE TABLE\n",
        string $tablesStderr = '',
        string $sourceTablesStdout = "users\tBASE TABLE\n",
        int $dropExit = 0,
        string $dropStderr = ''
    ): void {
        $service = $this->partialMock(DatabaseBackupService::class, function (MockInterface $mock) use (
            $expectedPath,
            $restoreExit,
            $restoreStderr,
            $tablesExit,
            $tablesStdout,
            $tablesStderr,
            $sourceTablesStdout,
            $dropExit,
            $dropStderr
        ): void {
            $mock->shouldAllowMockingProtectedMethods();
            $mock->shouldReceive('resolveBinary')->with('mysql')->once()->andReturn('/usr/bin/mysql');
            $mock->shouldReceive('executeMysqlProcess')
                ->andReturnUsing(function (array $cmd, array $env, int $timeout, mixed $input = null) use (
                    $expectedPath,
                    $restoreExit,
                    $restoreStderr,
                    $tablesExit,
                    $tablesStdout,
                    $tablesStderr,
                    $sourceTablesStdout,
                    $dropExit,
                    $dropStderr
                ): array {
                    $joined = implode(' ', $cmd);
                    if (str_contains($joined, 'CREATE DATABASE')) {
                        return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
                    }
                    if (str_contains($joined, 'DROP DATABASE IF EXISTS')) {
                        return ['exit_code' => $dropExit, 'stdout' => '', 'stderr' => $dropStderr];
                    }
                    if ($input instanceof \Traversable) {
                        $this->assertFileExists($expectedPath);
                        foreach ($input as $_chunk) {
                        }

                        return ['exit_code' => $restoreExit, 'stdout' => '', 'stderr' => $restoreStderr];
                    }
                    if (str_contains($joined, 'information_schema.tables')) {
                        if (str_contains($joined, "table_schema = 'hirgal_test_db'")) {
                            return ['exit_code' => 0, 'stdout' => $sourceTablesStdout, 'stderr' => ''];
                        }

                        return ['exit_code' => $tablesExit, 'stdout' => $tablesStdout, 'stderr' => $tablesStderr];
                    }
                    if (str_contains($joined, 'information_schema.table_constraints')) {
                        return ['exit_code' => 0, 'stdout' => "0\t0\t0\n", 'stderr' => ''];
                    }

                    return ['exit_code' => 0, 'stdout' => '', 'stderr' => ''];
                });
        });
        $this->app->instance(DatabaseBackupService::class, $service);
    }
}
