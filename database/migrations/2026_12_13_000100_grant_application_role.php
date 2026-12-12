<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Least privilege for the running app.
 *
 * Migrations run as the schema owner (DB_MIGRATION_USERNAME). The app connects
 * as DB_USERNAME, which gets only what the code needs: read, insert and update
 * on every table, delete on the few tables where rows really go away, and the
 * sequences. It cannot alter or drop tables, disable the consistency
 * triggers, or TRUNCATE (which would skip the append-only triggers).
 *
 * When both settings name the same role there is nothing to grant.
 */
return new class extends Migration
{
    /** Tables whose rows the app removes: sessions, cache, queue bookkeeping, closures and pivots. */
    private const DELETABLE = [
        'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs',
        'password_reset_tokens', 'library_closures', 'author_title', 'subject_title',
    ];

    public function up(): void
    {
        $role = $this->appRole();
        if ($role === null) {
            return;
        }

        DB::statement("REVOKE ALL ON ALL TABLES IN SCHEMA public FROM {$role}");
        DB::statement("GRANT USAGE ON SCHEMA public TO {$role}");
        DB::statement("GRANT SELECT, INSERT, UPDATE ON ALL TABLES IN SCHEMA public TO {$role}");
        DB::statement("GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO {$role}");
        DB::statement('GRANT DELETE ON '.implode(', ', self::DELETABLE)." TO {$role}");
        // The migration bookkeeping table is the owner's alone.
        DB::statement("REVOKE ALL ON migrations FROM {$role}");
        // Tables and sequences added by later migrations get the same row rights.
        DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT, INSERT, UPDATE ON TABLES TO {$role}");
        DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO {$role}");
    }

    public function down(): void
    {
        $role = $this->appRole();
        if ($role === null) {
            return;
        }

        DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE ALL ON TABLES FROM {$role}");
        DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE ALL ON SEQUENCES FROM {$role}");
        DB::statement("REVOKE ALL ON ALL TABLES IN SCHEMA public FROM {$role}");
        DB::statement("REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM {$role}");
    }

    /** The app's role as a quoted identifier, or null when it is the role running this migration. */
    private function appRole(): ?string
    {
        $app = (string) config('database.connections.pgsql.username');
        $current = (string) DB::selectOne('SELECT current_user AS name')->name;

        if ($app === '' || $app === $current) {
            return null;
        }

        return '"'.str_replace('"', '""', $app).'"';
    }
};
