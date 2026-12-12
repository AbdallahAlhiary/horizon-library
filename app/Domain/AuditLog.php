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
        $this->write($actor?->id, $action, $subject->getTable(), (int) $subject->getKey(), $details);
    }

    /** @param  array<string, mixed>  $details */
    public function write(?int $actorId, string $action, string $subjectType, ?int $subjectId, array $details = []): void
    {
        AuditEvent::query()->create([
            'actor_id' => $actorId,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'details' => $details,
        ]);
    }
}
