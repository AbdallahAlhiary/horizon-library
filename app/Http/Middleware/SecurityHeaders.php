<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser hardening headers. The content security policy allows only this
 * origin plus a per-request nonce for the two inline snippets in the page
 * shell; during local development the Vite dev server is allowed too.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        Vite::useCspNonce();

        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        $headers->set('Content-Security-Policy', $this->policy(Vite::cspNonce()));

        return $response;
    }

    private function policy(string $nonce): string
    {
        $dev = app()->environment('local') && Vite::isRunningHot() ? ' '.$this->devServer() : '';

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'{$dev}",
            "style-src 'self' 'nonce-{$nonce}'{$dev}",
            "img-src 'self' data:",
            "font-src 'self'",
            "connect-src 'self'".($dev ? $dev.' '.str_replace('http', 'ws', $this->devServer()) : ''),
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }

    private function devServer(): string
    {
        $hot = trim((string) @file_get_contents(public_path('hot')));

        return $hot !== '' ? rtrim($hot, '/') : 'http://localhost:5173';
    }
}
