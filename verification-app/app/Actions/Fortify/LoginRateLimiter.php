<?php

namespace App\Actions\Fortify;

use Illuminate\Http\Request;
use Laravel\Fortify\LoginRateLimiter as FortifyLoginRateLimiter;

/**
 * Counts only failed sign-ins: after 5 (lumora.login.max_attempts) for one
 * email + IP address, that pair is locked out for 15 minutes
 * (lumora.login.decay_minutes). A successful sign-in clears the count.
 * Fortify fires a Lockout event, which is written to the audit log.
 */
class LoginRateLimiter extends FortifyLoginRateLimiter
{
    /**
     * @return bool
     */
    public function tooManyAttempts(Request $request)
    {
        return $this->limiter->tooManyAttempts($this->throttleKey($request), (int) config('lumora.login.max_attempts'));
    }

    /**
     * @return void
     */
    public function increment(Request $request)
    {
        $this->limiter->hit($this->throttleKey($request), (int) config('lumora.login.decay_minutes') * 60);
    }
}
