<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AcceptInvitationRequest;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Invitations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * An invited person follows their emailed link and chooses a password.
 */
class InvitationController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $email = Str::lower((string) $request->query('email'));
        $user = User::query()->where('email', $email)->first();

        $valid = $user !== null
            && $user->is_active
            && $user->hasPendingInvitation()
            && Invitations::broker()->tokenExists($user, $token);

        return Inertia::render('auth/accept-invitation', [
            'valid' => $valid,
            'email' => $valid ? $email : null,
            'name' => $valid ? $user->name : null,
            'token' => $valid ? $token : null,
            'passwordRules' => PasswordRule::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(AcceptInvitationRequest $request, AuditLogger $audit): RedirectResponse
    {
        $invalid = back()->withErrors(['email' => __('This invitation link is no longer valid. Ask a Lumora admin to send a new one.')]);

        $invited = User::query()->where('email', $request->string('email')->toString())->first();
        if ($invited === null || ! $invited->is_active || ! $invited->hasPendingInvitation()) {
            return $invalid;
        }

        $status = Invitations::broker()->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) use ($audit): void {
                $user->forceFill([
                    'password' => $password,
                    'email_verified_at' => now(),
                    'password_changed_at' => now(),
                ])->save();

                $audit->record('user.invitation_accepted', $user, actor: $user);
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return $invalid;
        }

        return redirect()->route('login')->with('status', __('Your password is set. Sign in to finish setting up two-factor authentication.'));
    }
}
