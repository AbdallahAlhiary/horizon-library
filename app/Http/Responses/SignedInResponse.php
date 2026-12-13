<?php

namespace App\Http\Responses;

use App\Http\Middleware\RequireRole;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Where a person lands after signing in (with or without the two-step code).
 *
 * Laravel remembers the page a signed-out visitor last asked for and returns
 * them there. On a shared computer that page may belong to the previous
 * person's role, such as an administrator's audit log, so it is only used
 * when the person now signing in may open it; otherwise they start on their
 * own home page instead of a "not for your account" error.
 */
final class SignedInResponse implements LoginResponse, TwoFactorLoginResponse
{
    public function __construct(private readonly Router $router) {}

    /** @param  Request  $request */
    public function toResponse($request): Response
    {
        if ($request->wantsJson()) {
            return $request->routeIs('two-factor.login.store')
                ? new JsonResponse('', 204)
                : new JsonResponse(['two_factor' => false]);
        }

        $intended = $request->session()->pull('url.intended');
        $user = $request->user();

        if (is_string($intended) && $user instanceof User && $this->mayOpen($user, $request, $intended)) {
            return new RedirectResponse($intended);
        }

        return redirect()->route('dashboard');
    }

    private function mayOpen(User $user, Request $request, string $url): bool
    {
        if (parse_url($url, PHP_URL_HOST) !== $request->getHost()) {
            return false;
        }

        try {
            $route = $this->router->getRoutes()->match(Request::create($url));
        } catch (Throwable) {
            return false;
        }

        return $this->roleAllows($user, $route);
    }

    private function roleAllows(User $user, Route $route): bool
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware) || ! str_starts_with($middleware, 'role:')) {
                continue;
            }
            if (! RequireRole::allows($user, substr($middleware, 5))) {
                return false;
            }
        }

        return true;
    }
}
