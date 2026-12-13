<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route guard by role: `role:staff` (librarians and administrators) or
 * `role:admin`. Services check again, so this is the first of two locks.
 */
class RequireRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        abort_unless(self::allows($request->user(), $role), 403);

        return $next($request);
    }

    public static function allows(?User $user, string $role): bool
    {
        return match ($role) {
            'staff' => $user?->isStaff() ?? false,
            'admin' => $user?->role === Role::Admin,
            'member' => $user?->isMember() ?? false,
            default => false,
        };
    }
}
