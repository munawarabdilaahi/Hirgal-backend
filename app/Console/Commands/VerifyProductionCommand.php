<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class VerifyProductionCommand extends Command
{
    protected $signature = 'hirgal:verify-production {--strict : Treat warnings as failures}';

    protected $description = 'Audit environment, security configuration, and service connectivity for production readiness';

    /**
     * @var array<int, array{check: string, status: string, details: string, critical: bool}>
     */
    private array $results = [];

    public function handle(): int
    {
        $this->info('Starting Hirgal Production Configuration Audit...');
        $this->newLine();

        $this->checkEnvironment();
        $this->checkAppKey();
        $this->checkDatabase();
        $this->checkCache();
        $this->checkQueue();
        $this->checkSessionSecurity();
        $this->checkWritablePaths();
        $this->checkMailAndBroadcasting();

        $this->renderReport();

        $failures = count(array_filter($this->results, fn (array $r) => $r['status'] === 'FAIL'));
        $warnings = count(array_filter($this->results, fn (array $r) => $r['status'] === 'WARN'));

        if ($failures > 0 || ($this->option('strict') && $warnings > 0)) {
            $this->error(sprintf('Audit FAILED: %d critical failure(s), %d warning(s).', $failures, $warnings));

            return self::FAILURE;
        }

        $this->info(sprintf('Audit PASSED: All critical production checks passed (%d warning(s)).', $warnings));

        return self::SUCCESS;
    }

    private function record(string $check, string $status, string $details, bool $critical = true): void
    {
        $this->results[] = [
            'check' => $check,
            'status' => $status,
            'details' => $details,
            'critical' => $critical,
        ];
    }

    private function checkEnvironment(): void
    {
        $env = config('app.env');
        $debug = config('app.debug');

        if ($env === 'production') {
            $this->record('Application Environment', 'PASS', 'Environment is configured as production.');
        } else {
            $this->record('Application Environment', 'WARN', sprintf('Current environment is "%s" (expected "production").', $env), false);
        }

        if ($debug === false) {
            $this->record('Debug Mode', 'PASS', 'APP_DEBUG is disabled (false).');
        } else {
            $this->record('Debug Mode', 'FAIL', 'APP_DEBUG is enabled (true). Sensitive diagnostics may leak.');
        }
    }

    private function checkAppKey(): void
    {
        $key = (string) config('app.key');

        if ($key === '') {
            $this->record('Application Key', 'FAIL', 'APP_KEY is empty or missing.');

            return;
        }

        if (str_starts_with($key, 'base64:') && strlen($key) >= 40) {
            $this->record('Application Key', 'PASS', 'Valid base64-encoded APP_KEY configured.');
        } elseif (strlen($key) === 32) {
            $this->record('Application Key', 'PASS', 'Valid 32-character APP_KEY configured.');
        } else {
            $this->record('Application Key', 'FAIL', 'APP_KEY does not appear to be a standard 32-byte or base64 key.');
        }
    }

    private function checkDatabase(): void
    {
        $default = config('database.default');
        $connectionConfig = config("database.connections.{$default}", []);
        $driver = $connectionConfig['driver'] ?? 'unknown';

        if ($driver === 'sqlite' && config('app.env') === 'production') {
            $this->record('Database Driver', 'FAIL', 'SQLite driver is not approved for production deployment.');
        } elseif ($driver === 'mysql' || $driver === 'mariadb') {
            $this->record('Database Driver', 'PASS', sprintf('Using production database driver: %s', $driver));
        } else {
            $this->record('Database Driver', 'WARN', sprintf('Database driver is "%s".', $driver), false);
        }

        try {
            DB::connection()->getPdo();
            $this->record('Database Connectivity', 'PASS', sprintf('Connected to database on [%s].', $default));
        } catch (\Throwable $e) {
            $this->record('Database Connectivity', 'FAIL', 'Could not establish database connection: '.$e->getMessage());
        }
    }

    private function checkCache(): void
    {
        $default = config('cache.default');

        if ($default === 'array' && config('app.env') === 'production') {
            $this->record('Cache Driver', 'FAIL', 'Array cache driver does not persist across requests in production.');
        } else {
            $this->record('Cache Driver', 'PASS', sprintf('Configured cache driver: %s', $default));
        }

        try {
            $testKey = 'hirgal:prod_verify:'.Str::random(8);
            Cache::put($testKey, 'ok', 10);
            $val = Cache::get($testKey);
            Cache::forget($testKey);

            if ($val === 'ok') {
                $this->record('Cache Functionality', 'PASS', 'Cache read, write, and deletion verified.');
            } else {
                $this->record('Cache Functionality', 'FAIL', 'Cache store returned unexpected value.');
            }
        } catch (\Throwable $e) {
            $this->record('Cache Functionality', 'FAIL', 'Cache store inaccessible: '.$e->getMessage());
        }
    }

    private function checkQueue(): void
    {
        $default = config('queue.default');

        if ($default === 'sync' && config('app.env') === 'production') {
            $this->record('Queue Driver', 'WARN', 'Queue driver is "sync". Asynchronous tasks (emails, notifications) will run in request cycle.', false);
        } else {
            $this->record('Queue Driver', 'PASS', sprintf('Configured queue driver: %s', $default));
        }
    }

    private function checkSessionSecurity(): void
    {
        $secure = config('session.secure');
        $httpOnly = config('session.http_only');
        $sameSite = config('session.same_site');

        if ($secure === true) {
            $this->record('Session Secure Cookie', 'PASS', 'SESSION_SECURE_COOKIE is enabled.');
        } elseif (config('app.env') === 'production') {
            $this->record('Session Secure Cookie', 'WARN', 'SESSION_SECURE_COOKIE is false. Cookies may transmit over insecure HTTP.', false);
        } else {
            $this->record('Session Secure Cookie', 'PASS', 'Secure cookie matches non-production environment.');
        }

        if ($httpOnly === true) {
            $this->record('Session HttpOnly', 'PASS', 'SESSION_HTTP_ONLY is enabled (prevents XSS cookie access).');
        } else {
            $this->record('Session HttpOnly', 'FAIL', 'SESSION_HTTP_ONLY is disabled.');
        }

        if (in_array($sameSite, ['lax', 'strict', 'none'], true)) {
            $this->record('Session SameSite', 'PASS', sprintf('SESSION_SAME_SITE is configured as "%s".', $sameSite));
        } else {
            $this->record('Session SameSite', 'WARN', 'SESSION_SAME_SITE is not explicitly set to lax or strict.', false);
        }
    }

    private function checkWritablePaths(): void
    {
        $paths = [
            'storage' => storage_path(),
            'storage/framework/cache' => storage_path('framework/cache'),
            'storage/framework/sessions' => storage_path('framework/sessions'),
            'storage/framework/views' => storage_path('framework/views'),
            'storage/logs' => storage_path('logs'),
            'bootstrap/cache' => base_path('bootstrap/cache'),
        ];

        $allWritable = true;
        $unwritable = [];

        foreach ($paths as $label => $path) {
            if (! File::isDirectory($path)) {
                File::makeDirectory($path, 0755, true, true);
            }

            if (! is_writable($path)) {
                $allWritable = false;
                $unwritable[] = $label;
            }
        }

        if ($allWritable) {
            $this->record('Writable Directories', 'PASS', 'All runtime storage and bootstrap cache directories are writable.');
        } else {
            $this->record('Writable Directories', 'FAIL', 'Unwritable directories: '.implode(', ', $unwritable));
        }
    }

    private function checkMailAndBroadcasting(): void
    {
        $mailer = config('mail.default');
        if (config('app.env') === 'production' && in_array($mailer, ['log', 'array'], true)) {
            $this->record('Mail Transport', 'WARN', sprintf('Production mailer is set to "%s" (emails will not be delivered to users).', $mailer), false);
        } else {
            $this->record('Mail Transport', 'PASS', sprintf('Configured mailer: %s', $mailer));
        }

        $broadcastDriver = config('broadcasting.default');
        $this->record('Broadcasting Driver', 'PASS', sprintf('Configured broadcast driver: %s', $broadcastDriver));
    }

    private function renderReport(): void
    {
        $rows = array_map(function (array $r) {
            $badge = match ($r['status']) {
                'PASS' => '<info>[PASS]</info>',
                'FAIL' => '<error>[FAIL]</error>',
                'WARN' => '<comment>[WARN]</comment>',
                default => $r['status'],
            };

            return [
                $r['check'],
                $badge,
                $r['details'],
            ];
        }, $this->results);

        $this->table(['Check', 'Status', 'Details'], $rows);
        $this->newLine();
    }
}
