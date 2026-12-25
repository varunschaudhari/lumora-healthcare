<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\PasswordUpdateRequest;
use App\Http\Requests\Account\TwoFactorAuthenticationRequest;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A staff member's own password and two-factor recovery codes. Once set up,
 * two-factor can't be switched off (an admin can reset it).
 */
class SecurityController extends Controller
{
    public function edit(TwoFactorAuthenticationRequest $request): Response
    {
        $request->ensureStateIsValid();

        return Inertia::render('account/security', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'twoFactorEnabled' => $request->user()->hasEnabledTwoFactorAuthentication(),
            'mfaRequired' => (bool) config('lumora.mfa_required'),
        ]);
    }

    public function update(PasswordUpdateRequest $request, AuditLogger $audit): RedirectResponse
    {
        $request->user()->forceFill([
            'password' => $request->password,
            'password_changed_at' => now(),
        ])->save();

        $audit->record('auth.password_changed', $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Password updated.')]);

        return back();
    }
}
