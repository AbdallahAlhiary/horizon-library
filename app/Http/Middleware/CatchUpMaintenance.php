<?php

namespace App\Http\Middleware;

use App\Domain\Maintenance\MaintenanceRunner;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * When the app wakes from sleep the hourly schedule has been missed, so the
 * first request that finds maintenance stale runs it after the response is
 * sent. The member never waits for it.
 */
class CatchUpMaintenance
{
    public function __construct(private readonly MaintenanceRunner $runner) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($this->runner->isStale()) {
            defer(fn () => $this->runner->run(), 'library-maintenance');
        }

        return $response;
    }
}
