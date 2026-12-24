<?php

namespace App\Listeners;

use App\Http\Middleware\AbsoluteSessionTimeout;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/**
 * Writes every sign-in event to the audit log, and records the time of
 * sign-in for the 12-hour session limit.
 */
class AuthenticationAuditSubscriber
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handleLogin(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $request = request();

        $event->user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->saveQuietly();

        if ($request->hasSession()) {
            $request->session()->put(AbsoluteSessionTimeout::SESSION_KEY, now()->getTimestamp());
            // They just typed their password, so MFA setup can start without asking again.
            $request->session()->put('auth.password_confirmed_at', now()->getTimestamp());
        }

        $this->audit->record('auth.login', $event->user, actor: $event->user);
    }

    public function handleFailed(Failed $event): void
    {
        $this->audit->record('auth.login_failed', meta: [
            'email' => Str::lower((string) ($event->credentials['email'] ?? '')),
        ], actor: $event->user instanceof User ? $event->user : null);
    }

    public function handleLockout(Lockout $event): void
    {
        $this->audit->record('auth.lockout', meta: [
            'email' => Str::lower((string) $event->request->input('email')),
        ]);
    }

    public function handleLogout(Logout $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $action = request()->input('reason') === 'idle' ? 'auth.idle_timeout' : 'auth.logout';

        $this->audit->record($action, $event->user, actor: $event->user);
    }

    public function handlePasswordReset(PasswordReset $event): void
    {
        if ($event->user instanceof User) {
            $this->audit->record('auth.password_reset', $event->user, actor: $event->user);
        }
    }

    public function handleMfaConfirmed(TwoFactorAuthenticationConfirmed $event): void
    {
        $this->recordFor('auth.mfa_enabled', $event->user);
    }

    public function handleMfaFailed(TwoFactorAuthenticationFailed $event): void
    {
        $this->recordFor('auth.mfa_failed', $event->user);
    }

    public function handleRecoveryCodesGenerated(RecoveryCodesGenerated $event): void
    {
        $this->recordFor('auth.recovery_codes_generated', $event->user);
    }

    public function handleRecoveryCodeUsed(RecoveryCodeReplaced $event): void
    {
        $this->recordFor('auth.recovery_code_used', $event->user);
    }

    private function recordFor(string $action, mixed $user): void
    {
        if ($user instanceof User) {
            $this->audit->record($action, $user, actor: $user);
        }
    }

    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'handleLogin',
            Failed::class => 'handleFailed',
            Lockout::class => 'handleLockout',
            Logout::class => 'handleLogout',
            PasswordReset::class => 'handlePasswordReset',
            TwoFactorAuthenticationConfirmed::class => 'handleMfaConfirmed',
            TwoFactorAuthenticationFailed::class => 'handleMfaFailed',
            RecoveryCodesGenerated::class => 'handleRecoveryCodesGenerated',
            RecoveryCodeReplaced::class => 'handleRecoveryCodeUsed',
        ];
    }
}
