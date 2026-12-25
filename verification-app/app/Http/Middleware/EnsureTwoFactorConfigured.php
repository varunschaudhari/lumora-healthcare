<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Two-factor sign-in is mandatory (unless LUMORA_MFA_REQUIRED is false). Until
 * a user has confirmed an authenticator app, every app page sends them to the
 * setup page. Applied to all app routes (alias: "mfa"); the setup page and
 * Fortify's own two-factor endpoints sit outside it.
 */
class EnsureTwoFactorConfigured
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! config('lumora.mfa_required')) {
            return $next($request);
        }

        if ($user instanceof User && ! $user->hasConfirmedTwoFactor()) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                abort(403, 'Two-factor authentication must be set up first.');
            }

            return redirect()->route('two-factor.setup');
        }

        return $next($request);
    }
}
