<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser security headers for every response, including a strict
 * Content-Security-Policy. Scripts must carry this request's nonce, so only
 * the app's own bundled scripts run.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Str::random(32);
        Vite::useCspNonce($nonce);

        $response = $next($request);

        // A PDF is shown by the browser's own viewer, which a page policy can
        // block, and Print loads it in a hidden frame on our own page. So PDFs
        // may be framed by this site only, and nothing else.
        if (str_starts_with((string) $response->headers->get('Content-Type'), 'application/pdf')) {
            $response->headers->set('Content-Security-Policy', "frame-ancestors 'self'");
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        } else {
            $response->headers->set('Content-Security-Policy', $this->policy($nonce));
            $response->headers->set('X-Frame-Options', 'DENY');
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Pages can show patient information: never store them in a shared or browser cache.
        if ($request->user() !== null && ! $response->headers->has('Content-Disposition')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    private function policy(string $nonce): string
    {
        $scripts = ["'self'", "'nonce-{$nonce}'"];
        $connect = ["'self'"];
        $styles = ["'self'", "'unsafe-inline'"];
        $fonts = ["'self'", 'data:'];

        // The Vite dev server (npm run dev) serves scripts and hot reload from its own origin.
        if (app()->isLocal() && Vite::isRunningHot()) {
            $hot = rtrim((string) file_get_contents(public_path('hot')));
            $scripts[] = $hot;
            $styles[] = $hot;
            $fonts[] = $hot;
            $connect[] = $hot;
            $connect[] = preg_replace('#^http#', 'ws', $hot);
        }

        return implode('; ', [
            "default-src 'self'",
            'script-src '.implode(' ', $scripts),
            'style-src '.implode(' ', $styles),
            'img-src \'self\' data:',
            'font-src '.implode(' ', $fonts),
            'connect-src '.implode(' ', $connect),
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }
}
