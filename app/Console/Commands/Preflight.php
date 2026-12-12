<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Checks the settings a production container needs before it serves anyone.
 * Run by docker/start.sh; any error stops the start with a clear message.
 */
class Preflight extends Command
{
    protected $signature = 'app:preflight {--skip-database : Do not try to connect to the database}';

    protected $description = 'Check that the environment is safe and complete before starting';

    public function handle(): int
    {
        $errors = [];
        $warnings = [];
        $production = app()->isProduction();

        $key = (string) config('app.key');
        if ($key === '' || ! str_starts_with($key, 'base64:') || strlen((string) base64_decode(substr($key, 7), true)) !== 32) {
            $errors[] = 'APP_KEY is missing or not a 32-byte base64 key. Generate one with `php artisan key:generate --show`.';
        }

        if ($production) {
            if (config('app.debug')) {
                $errors[] = 'APP_DEBUG must be false in production: debug pages expose code and settings.';
            }
            if (! str_starts_with((string) config('app.url'), 'https://')) {
                $errors[] = 'APP_URL must be the public https:// address.';
            }
            if (! config('session.secure')) {
                $errors[] = 'SESSION_SECURE_COOKIE must be true in production.';
            }
            if (config('session.driver') !== 'database') {
                $warnings[] = 'SESSION_DRIVER is not "database": sessions will not survive a restart of the container.';
            }
        }

        if (config('database.default') !== 'pgsql') {
            $errors[] = 'DB_CONNECTION must be pgsql: Horizon Library relies on PostgreSQL triggers and constraints.';
        }
        foreach (['host', 'database', 'username'] as $field) {
            if ((string) config("database.connections.pgsql.{$field}") === '') {
                $errors[] = 'DB_'.strtoupper($field).' is not set.';
            }
        }
        if (config('database.connections.pgsql.username') === config('database.connections.pgsql_migrations.username')) {
            $warnings[] = 'DB_MIGRATION_USERNAME is not set: the app runs as the schema owner. Use a separate role (docs/deployment.md).';
        }

        if (config('library.demo_mode')) {
            $password = (string) config('library.demo_password');
            if ($production && strlen($password) < 12) {
                $errors[] = 'DEMO_MODE needs DEMO_PASSWORD of at least 12 characters in production.';
            }
            if (config('library.demo_reset_hours') < 1) {
                $errors[] = 'DEMO_RESET_HOURS must be at least 1.';
            }
        } elseif (config('library.show_demo_accounts')) {
            $errors[] = 'DEMO_SHOW_ACCOUNTS is on but DEMO_MODE is off: demo sign-ins would be published without their protection.';
        }

        if (! $this->option('skip-database') && $errors === []) {
            foreach (['pgsql', 'pgsql_migrations'] as $connection) {
                try {
                    DB::connection($connection)->select('SELECT 1');
                    DB::connection($connection)->disconnect();
                } catch (Throwable $e) {
                    $errors[] = "Cannot connect to the database as the {$connection} role: ".strtok($e->getMessage(), "\n");
                }
            }
        }

        foreach ($warnings as $warning) {
            $this->warn('warning: '.$warning);
        }
        foreach ($errors as $error) {
            $this->error('error: '.$error);
        }
        if ($errors !== []) {
            return self::FAILURE;
        }

        $this->info('Preflight checks passed.');

        return self::SUCCESS;
    }
}
