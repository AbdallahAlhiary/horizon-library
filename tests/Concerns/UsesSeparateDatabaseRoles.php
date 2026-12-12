<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Migrations run on the `pgsql_migrations` connection (the schema owner); the
 * code under test uses the default connection (the app role). The app role is
 * created here for the test database if it does not exist yet.
 */
trait UsesSeparateDatabaseRoles
{
    /** @return array<string, mixed> */
    protected function ownerMigrateOptions(): array
    {
        $this->ensureAppRole();

        return [
            '--database' => 'pgsql_migrations',
            '--drop-views' => false,
            '--drop-types' => false,
        ];
    }

    private function ensureAppRole(): void
    {
        $app = (string) config('database.connections.pgsql.username');
        $owner = (string) config('database.connections.pgsql_migrations.username');
        if ($app === $owner) {
            return;
        }

        $exists = DB::connection('pgsql_migrations')
            ->selectOne('SELECT 1 AS found FROM pg_roles WHERE rolname = ?', [$app]);
        if ($exists === null) {
            $name = '"'.str_replace('"', '""', $app).'"';
            $password = DB::connection('pgsql_migrations')->getPdo()
                ->quote((string) config('database.connections.pgsql.password'));
            DB::connection('pgsql_migrations')
                ->statement("CREATE ROLE {$name} LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE PASSWORD {$password}");
        }
        DB::connection('pgsql_migrations')->disconnect();
    }
}
