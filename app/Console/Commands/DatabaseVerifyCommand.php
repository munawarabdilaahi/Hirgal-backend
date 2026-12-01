<?php

namespace App\Console\Commands;

use App\Services\Database\DatabaseBackupService;
use Illuminate\Console\Command;
use Throwable;

class DatabaseVerifyCommand extends Command
{
    protected $signature = 'hirgal:db-verify
                            {file : Path to the .sql or .sql.gz backup file to verify}
                            {--connection= : Source database connection for optional schema/data parity comparison}
                            {--verify-connection= : Dedicated database connection used for isolated restore verification}
                            {--compare-source : Compare restored schema and key metadata against the source database}
                            {--timeout= : Process timeout in seconds}';

    protected $description = 'Verify a saved database backup artifact (.sql or .sql.gz) via SHA-256, stream integrity, and isolated restore';

    public function handle(DatabaseBackupService $backupService): int
    {
        $filePath = (string) $this->argument('file');
        $compareSource = (bool) $this->option('compare-source');

        $sourceConnection = $this->option('connection');
        $sourceConnectionName = is_string($sourceConnection) && $sourceConnection !== ''
            ? $sourceConnection
            : (string) config('database.default');

        $verifyConnection = $this->option('verify-connection');
        $verifyConnectionName = is_string($verifyConnection) && $verifyConnection !== ''
            ? $verifyConnection
            : null;

        $timeoutOption = $this->option('timeout');
        $timeout = is_numeric($timeoutOption)
            ? max(1, (int) $timeoutOption)
            : max(1, (int) config('database.backup.timeout', 1800));

        $this->info(sprintf('Verifying backup artifact [%s]...', $filePath));

        try {
            $verification = $backupService->verifyBackup($filePath, [
                'source_connection' => $sourceConnectionName,
                'verify_connection' => $verifyConnectionName,
                'compare_source' => $compareSource,
                'timeout' => $timeout,
            ]);
        } catch (Throwable $exception) {
            $this->error('Backup verification FAILED: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->line(sprintf('SHA256 Checksum Verified: %s', $verification['sha256']));
        $this->info(sprintf(
            'Backup verification PASSED: Restored %d base table(s), %d view(s), %d foreign key(s), %d trigger(s), %d routine(s) in isolated database [%s].',
            $verification['base_tables'],
            $verification['views'],
            $verification['foreign_keys'],
            $verification['triggers'],
            $verification['routines'],
            $verification['test_database']
        ));
        $this->line(sprintf('Cleaned up temporary restore verification database [%s].', $verification['test_database']));

        return self::SUCCESS;
    }
}
