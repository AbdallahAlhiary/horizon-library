<?php

namespace App\Http\Middleware;

use App\Enums\Role;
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
        $user = $request->user();

        $allowed = match ($role) {
            'staff' => $user?->isStaff(),
            'admin' => $user?->role === Role::Admin,
            'member' => $user?->isMember(),
            default => false,
        };

        abort_unless($allowed, 403);

        return $next($request);
    }
}
