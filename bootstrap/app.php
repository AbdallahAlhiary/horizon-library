<?php

use App\Domain\RuleViolation;
use App\Http\Middleware\CatchUpMaintenance;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ProtectDemoAccounts;
use App\Http\Middleware\RequireRole;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->alias(['role' => RequireRole::class]);

        // Global, so error pages for unknown addresses get the same headers.
        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            EnsureAccountIsActive::class,
            ProtectDemoAccounts::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            CatchUpMaintenance::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A refused library rule is an expected outcome, not an error: show it on the form.
        $exceptions->dontReport(RuleViolation::class);
        $exceptions->render(function (RuleViolation $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'reason' => $e->reason,
                    'overridable' => $e->overridable,
                ], 422);
            }

            return back()
                ->withInput($request->except(['password', 'password_confirmation']))
                ->withErrors(['rule' => $e->getMessage()])
                ->with('rule', ['reason' => $e->reason, 'overridable' => $e->overridable]);
        });

        // A database that cannot be reached (a restart, a sleeping free-tier database waking up)
        // is a temporary outage: answer 503 with Retry-After instead of a generic 500.
        // The outage is still logged.
        $exceptions->render(function (QueryException $e, Request $request) {
            $state = (string) ($e->errorInfo[0] ?? $e->getCode());
            if (! str_starts_with($state, '08') && $state !== '57P03') {
                return null;
            }

            return $request->expectsJson()
                ? response()->json(['message' => 'The library system is briefly unavailable.'], 503, ['Retry-After' => '30'])
                : response('The library system is briefly unavailable.', 503, ['Retry-After' => '30']);
        });

        // Inertia visits get a page in the app's own style instead of the framework's error screen.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();
            if ($request->expectsJson() || ! $request->header('X-Inertia') && app()->hasDebugModeEnabled()) {
                return $response;
            }
            if ($status === 419) {
                Inertia::flash('toast', ['type' => 'error', 'message' => 'The page had expired, so nothing was saved. Please try again.']);

                return back();
            }
            if (in_array($status, [403, 404, 405, 429, 500, 503], true)) {
                $page = Inertia::render('error', ['status' => $status])->toResponse($request)->setStatusCode($status);
                if ($response->headers->has('Retry-After')) {
                    $page->headers->set('Retry-After', $response->headers->get('Retry-After'));
                }

                return $page;
            }

            return $response;
        });
    })->create();
