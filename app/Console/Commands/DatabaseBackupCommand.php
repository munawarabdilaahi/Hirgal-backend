<?php

namespace App\Console\Commands;

use App\Services\Database\DatabaseBackupService;
use Illuminate\Console\Command;
use Throwable;

class DatabaseBackupCommand extends Command
{
    protected $signature = 'hirgal:db-backup
                            {--output= : Custom path or directory for the backup file}
                            {--compress : Compress the generated SQL dump with gzip}
                            {--verify-restore : Verify backup integrity by restoring the saved artifact to an isolated temporary database}
                            {--connection= : Database connection to back up (defaults to database.default)}
                            {--verify-connection= : Dedicated database connection used for isolated restore verification}
                            {--timeout= : Process timeout in seconds}';

    protected $description = 'Create a streaming MySQL/MariaDB database backup with optional compression, SHA-256 checksumming, and artifact-based restore verification';

    public function handle(DatabaseBackupService $backupService): int
    {
        $connection = $this->option('connection');
        $connectionName = is_string($connection) && $connection !== ''
            ? $connection
            : (string) config('database.default');

        $timeoutOption = $this->option('timeout');
        $timeout = is_numeric($timeoutOption)
            ? max(1, (int) $timeoutOption)
            : max(1, (int) config('database.backup.timeout', 1800));

        $compress = (bool) $this->option('compress');

        $this->info(sprintf('Starting streaming backup for connection [%s]...', $connectionName));

        try {
            $backup = $backupService->createBackup([
                'connection' => $connectionName,
                'output' => $this->option('output'),
                'compress' => $compress,
                'timeout' => $timeout,
            ]);
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($backup['warnings'] as $warning) {
            $this->warn($warning);
        }

        $fileSizeKb = round($backup['size_bytes'] / 1024, 2);
        $this->info(sprintf('Backup created successfully: %s (%s KB)', $backup['file_path'], $fileSizeKb));
        $this->line(sprintf('SHA256 Checksum: %s', $backup['sha256']));

        if ((bool) $this->option('verify-restore')) {
            $this->newLine();
            $this->info('Starting artifact-based isolated restore verification...');

            $verifyConnection = $this->option('verify-connection');

            try {
                $verification = $backupService->verifyBackup($backup['file_path'], [
                    'source_connection' => $connectionName,
                    'verify_connection' => is_string($verifyConnection) && $verifyConnection !== '' ? $verifyConnection : null,
                    'compare_source' => true,
                    'timeout' => $timeout,
                ]);
            } catch (Throwable $exception) {
                $this->error('Restore verification FAILED: '.$exception->getMessage());

                return self::FAILURE;
            }

            $this->info(sprintf(
                'Restore verification PASSED: Verified %d base table(s), %d view(s), %d foreign key(s), %d trigger(s), %d routine(s) in isolated database [%s].',
                $verification['base_tables'],
                $verification['views'],
                $verification['foreign_keys'],
                $verification['triggers'],
                $verification['routines'],
                $verification['test_database']
            ));
            $this->line(sprintf('Cleaned up temporary restore verification database [%s].', $verification['test_database']));
        }

        return self::SUCCESS;
    }
}
