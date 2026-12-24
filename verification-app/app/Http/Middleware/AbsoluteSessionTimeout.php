<?php

namespace App\Http\Middleware;

use App\Services\Audit\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends a session 12 hours after sign-in (LUMORA_SESSION_MAX_HOURS), however
 * active it is. The 15-minute idle limit is SESSION_LIFETIME.
 */
class AbsoluteSessionTimeout
{
    public const SESSION_KEY = 'auth.started_at';

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check() || ! $request->hasSession()) {
            return $next($request);
        }

        $startedAt = $request->session()->get(self::SESSION_KEY);

        if ($startedAt === null) {
            $request->session()->put(self::SESSION_KEY, now()->getTimestamp());

            return $next($request);
        }

        $maxSeconds = (int) config('lumora.session.max_hours') * 3600;

        if (now()->getTimestamp() - (int) $startedAt >= $maxSeconds) {
            $this->audit->record('auth.session_expired', $request->user(), meta: ['reason' => 'max_length']);

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', __('For your security you were signed out after :hours hours. Please sign in again.', ['hours' => config('lumora.session.max_hours')]));
        }

        return $next($request);
    }
}
