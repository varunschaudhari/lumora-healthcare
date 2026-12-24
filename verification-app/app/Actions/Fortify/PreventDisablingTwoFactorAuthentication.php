<?php

namespace App\Actions\Fortify;

use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

/**
 * Replaces Fortify's "disable two-factor" action. MFA is mandatory, so once
 * it is confirmed it can't be switched off; a setup that was started but not
 * confirmed may still be cancelled. An admin can reset someone's MFA for a
 * lost phone (App\Actions\Users\ResetEmployeeMfa).
 */
class PreventDisablingTwoFactorAuthentication extends DisableTwoFactorAuthentication
{
    /**
     * @param  mixed  $user
     * @return void
     */
    public function __invoke($user)
    {
        if ($user->two_factor_confirmed_at !== null) {
            abort(403, __('Two-factor authentication is required for every account and cannot be turned off.'));
        }

        parent::__invoke($user);
    }
}
