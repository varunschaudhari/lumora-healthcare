<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The mandatory first-sign-in step: set up an authenticator app. Uses
 * Fortify's two-factor endpoints; this page just guides the person through.
 */
class TwoFactorSetupController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $justConfirmed = $request->session()->get('status') === 'two-factor-authentication-confirmed';

        // Already set up: carry on, unless they've just finished and should save their recovery codes.
        if ($user->hasConfirmedTwoFactor() && ! $justConfirmed) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('auth/two-factor-setup', [
            'setupStarted' => $user->two_factor_secret !== null && ! $user->hasConfirmedTwoFactor(),
            'confirmed' => $user->hasConfirmedTwoFactor(),
        ]);
    }
}
