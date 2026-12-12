<?php

namespace App\Domain;

use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Append-only record of who did what. Written inside the same transaction as the change. */
final class AuditLog
{
    /** @param  array<string, mixed>  $details */
    public function record(?User $actor, string $action, Model $subject, array $details = []): void
    {
        AuditEvent::query()->create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'subject_type' => $subject->getTable(),
            'subject_id' => $subject->getKey(),
            'details' => $details,
        ]);
    }
}
