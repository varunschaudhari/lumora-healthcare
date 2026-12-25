<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * At most five "forgot password" and "reset password" submissions a minute
 * from one address, so the form can't be used to flood inboxes or guess at
 * accounts. (Fortify limits each email address on its own, but not each
 * visitor.) Applied by route name so it holds with the route cache too.
 */
class ThrottleAccountRecovery
{
    public const ATTEMPTS = 5;

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route()?->getName();

        if ($request->isMethod('post') && in_array($route, ['password.email', 'password.update'], true)) {
            $key = 'account-recovery:'.$request->ip();

            if (RateLimiter::tooManyAttempts($key, self::ATTEMPTS)) {
                throw ValidationException::withMessages([
                    'email' => 'Too many attempts. Wait '.RateLimiter::availableIn($key).' seconds and try again.',
                ]);
            }

            RateLimiter::hit($key, 60);
        }

        return $next($request);
    }
}
