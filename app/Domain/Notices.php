<?php

namespace App\Domain;

use App\Enums\NoticeKind;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * In-app notices for members. Each notice has a stable key, so sending the
 * same notice twice (a retried job, an overlapping scheduler run) is harmless.
 */
final class Notices
{
    public function send(User|int $user, NoticeKind $kind, string $body, string $dedupeKey): bool
    {
        return DB::table('notices')->insertOrIgnore([
            'user_id' => $user instanceof User ? $user->id : $user,
            'kind' => $kind->value,
            'body' => $body,
            'dedupe_key' => $dedupeKey,
            'created_at' => now(),
        ]) === 1;
    }
}
