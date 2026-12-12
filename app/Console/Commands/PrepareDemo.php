<?php

namespace App\Console\Commands;

use App\Domain\Demo\DemoAccounts;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoLibrarySeeder;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Start-up step for the public demonstration.
 *
 * - Demo mode off: does nothing.
 * - Empty database: seeds the demo library.
 * - Demo database older than DEMO_RESET_HOURS: rebuilds it from scratch.
 * - Any other database: refuses and fails, so a misconfigured deployment
 *   stops instead of touching real data.
 *
 * A database counts as a demo database only if the demo seeder marked it
 * (`demo.seeded` in maintenance_runs) and the three demo accounts exist.
 */
class PrepareDemo extends Command
{
    protected $signature = 'demo:prepare {--now : Reset a demo database even if it is not stale yet}';

    protected $description = 'Seed or reset the public demonstration database (demo mode only)';

    public function handle(): int
    {
        if (! DemoAccounts::enabled()) {
            $this->info('Demo mode is off. Nothing to prepare.');

            return self::SUCCESS;
        }

        $owner = DB::connection('pgsql_migrations');
        if (! $owner->table('users')->exists()) {
            $this->info('Empty database: seeding the demo library.');
            $this->seed();

            return self::SUCCESS;
        }

        $seededAt = $this->demoSeededAt($owner);
        if ($seededAt === null) {
            $this->error('DEMO_MODE is on, but this database was not created by the demo seeder. '
                .'Refusing to touch it. Turn DEMO_MODE off, or point the app at the demo database.');

            return self::FAILURE;
        }

        $hours = max(1, (int) config('library.demo_reset_hours'));
        if (! $this->option('now') && $seededAt->addHours($hours)->isFuture()) {
            $this->info("Demo data is from {$seededAt->toDateTimeString()} UTC; next reset after {$hours} hours.");

            return self::SUCCESS;
        }

        $this->info('Resetting the demo database.');
        $owner->disconnect();
        $this->call('migrate:fresh', ['--database' => 'pgsql_migrations', '--force' => true]);
        $this->seed();

        return self::SUCCESS;
    }

    private function seed(): void
    {
        // The demo seeder marks the database as a demo one (see DemoLibrarySeeder).
        $this->call('db:seed', ['--force' => true]);
    }

    private function demoSeededAt(ConnectionInterface $owner): ?CarbonImmutable
    {
        $marker = $owner->table('maintenance_runs')->where('task', DemoLibrarySeeder::MARKER)->value('last_run_at');
        $accounts = $owner->table('users')->whereIn('email', DemoAccounts::EMAILS)->count();

        if ($marker === null || $accounts !== count(DemoAccounts::EMAILS)) {
            return null;
        }

        return CarbonImmutable::parse((string) $marker, 'UTC');
    }
}
