<?php

namespace App\Http\Middleware;

use App\Domain\Demo\DemoAccounts;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * In the public demo, a shared account cannot change its own name, email,
 * password or two-factor setting (see DemoAccounts).
 */
class ProtectDemoAccounts
{
    /** Self-service routes that change the signed-in account. */
    private const ROUTES = [
        'profile.update',
        'user-password.update',
        'two-factor.enable',
        'two-factor.confirm',
        'two-factor.disable',
        'two-factor.regenerate-recovery-codes',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (
            $user instanceof User
            && in_array($request->route()?->getName(), self::ROUTES, true)
            && DemoAccounts::isProtected($user)
        ) {
            if ($request->expectsJson()) {
                return response()->json(['message' => DemoAccounts::MESSAGE], 403);
            }
            Inertia::flash('toast', ['type' => 'error', 'message' => DemoAccounts::MESSAGE]);

            return back();
        }

        return $next($request);
    }
}
