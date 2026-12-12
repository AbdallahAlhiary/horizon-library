<?php

namespace Tests\Concerns;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\DatabaseMigrations as BaseDatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;

/**
 * Laravel's DatabaseMigrations (committed data, schema rebuilt around each
 * test), with the schema owned by the migration role, as in production.
 */
trait DatabaseMigrations
{
    use BaseDatabaseMigrations, UsesSeparateDatabaseRoles;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', $this->ownerMigrateOptions());
        $this->app[Kernel::class]->setArtisan(null);

        $this->beforeApplicationDestroyed(function () {
            $this->artisan('migrate:rollback', ['--database' => 'pgsql_migrations']);
            RefreshDatabaseState::$migrated = false;
        });
    }
}
