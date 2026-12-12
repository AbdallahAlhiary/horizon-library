<?php

namespace App\Domain;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Role checks repeated inside the services, so a missing policy check in a
 * controller can never let a member issue loans or an inactive account act.
 */
final class Guard
{
    public static function staff(User $actor): void
    {
        if (! $actor->isActive() || ! $actor->isStaff()) {
            throw new AuthorizationException('Only library staff can do this.');
        }
    }

    public static function admin(User $actor): void
    {
        if (! $actor->isActive() || ! $actor->isAdmin()) {
            throw new AuthorizationException('Only an administrator can do this.');
        }
    }

    /** The member themselves, or any staff account. */
    public static function selfOrStaff(User $actor, int $memberId): void
    {
        if (! $actor->isActive() || ($actor->id !== $memberId && ! $actor->isStaff())) {
            throw new AuthorizationException('You can only manage your own account.');
        }
    }
}
