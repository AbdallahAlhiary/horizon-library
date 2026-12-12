<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Members are told when a hold is cancelled because no copy is left to lend. */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE notices DROP CONSTRAINT notices_kind_check;
            ALTER TABLE notices ADD CONSTRAINT notices_kind_check
                CHECK (kind IN ('due_soon', 'overdue', 'hold_ready', 'hold_expired', 'hold_cancelled', 'fine_assessed'));
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DELETE FROM notices WHERE kind = 'hold_cancelled';
            ALTER TABLE notices DROP CONSTRAINT notices_kind_check;
            ALTER TABLE notices ADD CONSTRAINT notices_kind_check
                CHECK (kind IN ('due_soon', 'overdue', 'hold_ready', 'hold_expired', 'fine_assessed'));
            SQL);
    }
};
