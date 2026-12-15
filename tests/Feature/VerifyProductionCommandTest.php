<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class VerifyProductionCommandTest extends TestCase
{
    public function test_verify_production_command_warns_on_non_production_environment_and_passes(): void
    {
        Config::set('app.env', 'testing');
        Config::set('app.debug', false);

        $this->artisan('hirgal:verify-production')
            ->expectsOutputToContain('Current environment is "testing"')
            ->expectsOutputToContain('Audit PASSED')
            ->assertExitCode(0);
    }

    public function test_verify_production_command_fails_when_debug_mode_enabled(): void
    {
        Config::set('app.debug', true);

        $this->artisan('hirgal:verify-production')
            ->expectsOutputToContain('Audit FAILED')
            ->assertExitCode(1);
    }

    public function test_verify_production_command_flags_sqlite_in_production(): void
    {
        Config::set('app.env', 'production');
        Config::set('app.debug', false);
        Config::set('database.default', 'sqlite');

        $this->artisan('hirgal:verify-production')
            ->expectsOutputToContain('SQLite driver is not approved for production deployment')
            ->assertExitCode(1);
    }

    public function test_verify_production_command_flags_array_cache_in_production(): void
    {
        Config::set('app.env', 'production');
        Config::set('app.debug', false);
        Config::set('cache.default', 'array');

        $this->artisan('hirgal:verify-production')
            ->expectsOutputToContain('Array cache driver does not persist across requests')
            ->assertExitCode(1);
    }
}
