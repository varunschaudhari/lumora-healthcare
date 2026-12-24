<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Remember me" would keep someone signed in for years and bypass the
 * 15-minute idle timeout, so the option is ignored wherever it is sent.
 */
class DisableRememberMe
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->has('remember')) {
            $request->merge(['remember' => false]);
        }

        return $next($request);
    }
}
