<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admins only: the security settings in force, read from configuration.
 */
class SecurityPolicyController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('settings/security', [
            'policy' => [
                'mfaRequired' => (bool) config('lumora.mfa_required'),
                'idleMinutes' => (int) config('session.lifetime'),
                'maxSessionHours' => (int) config('lumora.session.max_hours'),
                'loginMaxAttempts' => (int) config('lumora.login.max_attempts'),
                'loginLockoutMinutes' => (int) config('lumora.login.decay_minutes'),
                'passwordMinLength' => (int) config('lumora.passwords.min_length'),
                'breachedPasswordCheck' => app()->isProduction(),
                'invitationHours' => (int) round(config('auth.passwords.invitations.expire') / 60),
                'passwordResetMinutes' => (int) config('auth.passwords.users.expire'),
                'auditRetentionYears' => (int) config('lumora.audit.retention_years'),
            ],
        ]);
    }
}
