<?php

namespace Tests\Concerns;

use Illuminate\Foundation\Testing\RefreshDatabase as BaseRefreshDatabase;

/**
 * Laravel's RefreshDatabase, with the schema built by the owner role and the
 * tests running as the app's least-privilege role, exactly as in production.
 */
trait RefreshDatabase
{
    use BaseRefreshDatabase, UsesSeparateDatabaseRoles;

    /** @return array<string, mixed> */
    protected function migrateFreshUsing()
    {
        return $this->ownerMigrateOptions();
    }
}
