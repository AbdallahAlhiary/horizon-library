<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoLibrarySeeder;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\DatabaseMigrations;
use Tests\TestCase;

/**
 * demo:prepare runs at every container start. It may seed an empty database
 * or rebuild a stale demo database, and must never touch anything else.
 */
class DemoPrepareTest extends TestCase
{
    use DatabaseMigrations;

    public function test_with_demo_mode_off_it_does_nothing(): void
    {
        config(['library.demo_mode' => false]);

        $this->artisan('demo:prepare')->assertSuccessful();

        $this->assertSame(0, User::query()->count());
    }

    public function test_it_seeds_an_empty_database_and_marks_it(): void
    {
        config(['library.demo_mode' => true]);

        $this->artisan('demo:prepare')->assertSuccessful();

        $this->assertTrue(User::query()->where('email', 'admin@horizon.test')->exists());
        $this->assertTrue(DB::table('maintenance_runs')->where('task', DemoLibrarySeeder::MARKER)->exists());
    }

    public function test_it_refuses_a_database_the_demo_seeder_did_not_create(): void
    {
        config(['library.demo_mode' => true]);
        $real = User::factory()->admin()->create(['email' => 'head.librarian@example.org']);

        $this->artisan('demo:prepare', ['--now' => true])->assertFailed();

        $this->assertTrue(User::query()->whereKey($real->id)->exists());
        $this->assertSame(1, User::query()->count());
    }

    public function test_it_refuses_a_marked_database_without_the_demo_accounts(): void
    {
        config(['library.demo_mode' => true]);
        User::factory()->admin()->create(['email' => 'head.librarian@example.org']);
        DB::table('maintenance_runs')->insert(['task' => DemoLibrarySeeder::MARKER, 'last_run_at' => now()->subDays(3)]);

        $this->artisan('demo:prepare')->assertFailed();

        $this->assertSame(1, User::query()->count());
    }

    public function test_a_fresh_demo_is_left_alone_and_a_stale_one_is_rebuilt(): void
    {
        config(['library.demo_mode' => true, 'library.demo_reset_hours' => 24]);
        $this->artisan('demo:prepare')->assertSuccessful();
        $visitor = User::factory()->create(['email' => 'visitor@example.com']);

        $this->artisan('demo:prepare')->assertSuccessful();
        $this->assertTrue(User::query()->whereKey($visitor->id)->exists(), 'a fresh demo is not reset');

        DB::table('maintenance_runs')->where('task', DemoLibrarySeeder::MARKER)->update(['last_run_at' => now()->subHours(25)]);
        $this->artisan('demo:prepare')->assertSuccessful();

        $this->assertFalse(User::query()->where('email', 'visitor@example.com')->exists(), 'a stale demo is rebuilt');
        $this->assertTrue(User::query()->where('email', 'member@horizon.test')->exists());
        $this->assertTrue(DB::table('maintenance_runs')->where('task', DemoLibrarySeeder::MARKER)
            ->where('last_run_at', '>', now()->subHour())->exists());
    }

    public function test_a_new_reset_token_rebuilds_the_demo_once(): void
    {
        config(['library.demo_mode' => true, 'library.demo_reset_hours' => 24, 'library.demo_reset_token' => '']);
        $this->artisan('demo:prepare')->assertSuccessful();
        User::factory()->create(['email' => 'visitor@example.com']);

        config(['library.demo_reset_token' => 'reset-1']);
        $this->artisan('demo:prepare')->expectsOutputToContain('DEMO_RESET_TOKEN changed')->assertSuccessful();
        $this->assertFalse(User::query()->where('email', 'visitor@example.com')->exists(), 'a new token rebuilds the demo');
        $this->assertTrue(User::query()->where('email', 'member@horizon.test')->exists());

        User::factory()->create(['email' => 'visitor@example.com']);
        $this->artisan('demo:prepare')->assertSuccessful();
        $this->assertTrue(User::query()->where('email', 'visitor@example.com')->exists(), 'the same token does not reset again');
    }

    public function test_resets_work_where_destructive_commands_are_blocked_as_in_production(): void
    {
        config(['library.demo_mode' => true, 'library.demo_reset_hours' => 24, 'library.demo_reset_token' => '']);
        $this->artisan('demo:prepare')->assertSuccessful();
        DB::prohibitDestructiveCommands(true);

        try {
            // A new reset token...
            User::factory()->create(['email' => 'visitor@example.com']);
            config(['library.demo_reset_token' => 'reset-1']);
            $this->artisan('demo:prepare')->assertSuccessful();
            $this->assertFalse(User::query()->where('email', 'visitor@example.com')->exists(), 'the token reset ran');

            // ...and a stale demo.
            User::factory()->create(['email' => 'visitor@example.com']);
            DB::table('maintenance_runs')->where('task', DemoLibrarySeeder::MARKER)->update(['last_run_at' => now()->subHours(25)]);
            $this->artisan('demo:prepare')->assertSuccessful();
            $this->assertFalse(User::query()->where('email', 'visitor@example.com')->exists(), 'the stale reset ran');
            $this->assertTrue(User::query()->where('email', 'member@horizon.test')->exists());

            // The block is back in place afterwards.
            $this->artisan('migrate:fresh', ['--force' => true])->assertFailed();
            $this->assertTrue(User::query()->where('email', 'member@horizon.test')->exists());
        } finally {
            DB::prohibitDestructiveCommands(false);
        }
    }

    public function test_a_reset_token_never_touches_a_database_the_demo_did_not_create(): void
    {
        config(['library.demo_mode' => true, 'library.demo_reset_token' => 'reset-1']);
        $real = User::factory()->admin()->create(['email' => 'head.librarian@example.org']);

        $this->artisan('demo:prepare')->assertFailed();

        $this->assertTrue(User::query()->whereKey($real->id)->exists());
    }
}
