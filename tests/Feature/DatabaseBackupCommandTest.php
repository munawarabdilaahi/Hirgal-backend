<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class DatabaseBackupCommandTest extends TestCase
{
    public function test_db_backup_command_rejects_non_mysql_driver(): void
    {
        Config::set('database.default', 'sqlite');

        $this->artisan('hirgal:db-backup')
            ->expectsOutputToContain('Backup command currently only supports MySQL/MariaDB')
            ->assertExitCode(1);
    }
}
