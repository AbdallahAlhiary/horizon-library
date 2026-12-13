<?php

namespace App\Console\Commands;

use App\Domain\Demo\DemoAccounts;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoLibrarySeeder;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Database\Console\WipeCommand;
use Illuminate\Support\Facades\DB;

/**
 * Start-up step for the public demonstration.
 *
 * - Demo mode off: does nothing.
 * - Empty database: seeds the demo library.
 * - Demo database older than DEMO_RESET_HOURS: rebuilds it from scratch.
 * - Demo database, and DEMO_RESET_TOKEN set to a value it has not seen yet:
 *   rebuilds it once. Changing the value on the host (and restarting) is how
 *   an operator resets the demo without a shell.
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
        $tokenTask = $this->resetTokenTask();
        $newToken = $tokenTask !== null && ! $owner->table('maintenance_runs')->where('task', $tokenTask)->exists();
        if (! $this->option('now') && ! $newToken && $seededAt->addHours($hours)->isFuture()) {
            $this->info("Demo data is from {$seededAt->toDateTimeString()} UTC; next reset after {$hours} hours.");

            return self::SUCCESS;
        }

        $this->info($newToken && $seededAt->addHours($hours)->isFuture()
            ? 'Resetting the demo database: DEMO_RESET_TOKEN changed.'
            : 'Resetting the demo database.');
        $owner->disconnect();
        $this->wipe();
        $this->seed();

        return self::SUCCESS;
    }

    /**
     * Production blocks migrate:fresh and db:wipe (AppServiceProvider), so no
     * one can empty a real database by mistake. This is the one place allowed
     * to, and only after the checks above proved this is the demo database.
     */
    private function wipe(): void
    {
        $was = [FreshCommand::class => self::prohibited(FreshCommand::class), WipeCommand::class => self::prohibited(WipeCommand::class)];
        FreshCommand::prohibit(false);
        WipeCommand::prohibit(false);
        try {
            $this->callOrFail('migrate:fresh', ['--database' => 'pgsql_migrations', '--force' => true]);
        } finally {
            FreshCommand::prohibit($was[FreshCommand::class]);
            WipeCommand::prohibit($was[WipeCommand::class]);
        }
    }

    /** @param  class-string  $command */
    private static function prohibited(string $command): bool
    {
        // Laravel keeps the flag in a protected static property with no getter.
        return (bool) (new \ReflectionProperty($command, 'prohibitedFromRunning'))->getValue();
    }

    private function seed(): void
    {
        // The demo seeder marks the database as a demo one (see DemoLibrarySeeder).
        $this->callOrFail('db:seed', ['--force' => true]);

        // Remember the reset token, so the same value does not reset it again.
        $tokenTask = $this->resetTokenTask();
        if ($tokenTask !== null) {
            DB::connection('pgsql_migrations')->table('maintenance_runs')
                ->insert(['task' => $tokenTask, 'last_run_at' => now()]);
        }
    }

    /**
     * Run another command and stop with an error if it did not succeed, so a
     * half-finished reset fails the start instead of passing unnoticed.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function callOrFail(string $command, array $arguments): void
    {
        if ($this->call($command, $arguments) !== self::SUCCESS) {
            throw new \RuntimeException("demo:prepare stopped: {$command} did not succeed.");
        }
    }

    /** The marker row for the current DEMO_RESET_TOKEN, or null when none is set. */
    private function resetTokenTask(): ?string
    {
        $token = (string) config('library.demo_reset_token');

        return $token === '' ? null : 'demo.reset:'.substr(hash('sha256', $token), 0, 32);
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
