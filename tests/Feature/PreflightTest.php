<?php

namespace Tests\Feature;

use Tests\TestCase;

/** The container refuses to start on an unsafe or incomplete configuration. */
class PreflightTest extends TestCase
{
    public function test_a_complete_configuration_passes(): void
    {
        $this->artisan('app:preflight')->assertSuccessful();
    }

    public function test_production_refuses_debug_http_and_insecure_cookies(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => true, 'app.url' => 'http://library.example', 'session.secure' => false]);

        $this->artisan('app:preflight', ['--skip-database' => true])
            ->expectsOutputToContain('APP_DEBUG must be false')
            ->expectsOutputToContain('APP_URL must be the public https:// address')
            ->expectsOutputToContain('SESSION_SECURE_COOKIE must be true')
            ->assertFailed();
    }

    public function test_a_missing_or_malformed_key_is_refused(): void
    {
        config(['app.key' => 'not-a-key']);

        $this->artisan('app:preflight', ['--skip-database' => true])
            ->expectsOutputToContain('APP_KEY is missing')
            ->assertFailed();
    }

    public function test_the_public_demo_needs_a_strong_shared_password(): void
    {
        $this->app['env'] = 'production';
        config([
            'app.debug' => false, 'app.url' => 'https://library.example', 'session.secure' => true,
            'library.demo_mode' => true, 'library.demo_password' => 'short',
        ]);

        $this->artisan('app:preflight', ['--skip-database' => true])
            ->expectsOutputToContain('DEMO_PASSWORD of at least 12 characters')
            ->assertFailed();
    }

    public function test_demo_accounts_cannot_be_listed_without_demo_mode(): void
    {
        config(['library.demo_mode' => false, 'library.show_demo_accounts' => true]);

        $this->artisan('app:preflight', ['--skip-database' => true])
            ->expectsOutputToContain('DEMO_SHOW_ACCOUNTS is on but DEMO_MODE is off')
            ->assertFailed();
    }

    public function test_an_unreachable_database_is_reported(): void
    {
        config(['database.connections.pgsql.port' => 1]);

        $this->artisan('app:preflight')
            ->expectsOutputToContain('Cannot connect to the database as the pgsql role')
            ->assertFailed();
    }

    public function test_only_postgresql_is_accepted(): void
    {
        config(['database.default' => 'sqlite']);

        $this->artisan('app:preflight', ['--skip-database' => true])
            ->expectsOutputToContain('DB_CONNECTION must be pgsql')
            ->assertFailed();
    }
}
