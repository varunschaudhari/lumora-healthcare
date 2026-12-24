import { Head } from '@inertiajs/react';
import { index as settingsIndex } from '@/routes/settings';

type Policy = {
    mfaRequired: boolean;
    idleMinutes: number;
    maxSessionHours: number;
    loginMaxAttempts: number;
    loginLockoutMinutes: number;
    passwordMinLength: number;
    breachedPasswordCheck: boolean;
    invitationHours: number;
    passwordResetMinutes: number;
    auditRetentionYears: number;
};

export default function SecuritySettings({ policy }: { policy: Policy }) {
    const rows: [string, string][] = [
        [
            'Two-factor sign-in (authenticator app)',
            policy.mfaRequired
                ? 'Required for everyone; can’t be turned off'
                : 'Optional',
        ],
        ['Sign out after inactivity', `${policy.idleMinutes} minutes`],
        [
            'Longest session',
            `${policy.maxSessionHours} hours, then sign in again`,
        ],
        [
            'Failed sign-ins before lockout',
            `${policy.loginMaxAttempts}, then locked for ${policy.loginLockoutMinutes} minutes`,
        ],
        [
            'Passwords',
            `At least ${policy.passwordMinLength} characters${policy.breachedPasswordCheck ? ', checked against known breached passwords' : ' (breached-password check runs in production)'}`,
        ],
        ['Invitation links', `Valid for ${policy.invitationHours} hours, once`],
        [
            'Password reset links',
            `Valid for ${policy.passwordResetMinutes} minutes, once`,
        ],
        ['Audit log', `Kept for at least ${policy.auditRetentionYears} years`],
    ];

    return (
        <>
            <Head title="Security settings" />
            <p className="mb-4 max-w-2xl text-sm text-muted-foreground">
                The security rules in force. They are set in the app&rsquo;s
                configuration so they can&rsquo;t be weakened by accident from
                this screen.
            </p>
            <div className="max-w-3xl overflow-hidden rounded-2xl border border-border bg-card">
                <table className="w-full border-separate border-spacing-0 text-sm">
                    <tbody>
                        {rows.map(([label, value]) => (
                            <tr key={label}>
                                <th
                                    scope="row"
                                    className="w-1/2 border-b border-border px-5 py-3 text-left font-semibold"
                                >
                                    {label}
                                </th>
                                <td className="border-b border-border px-5 py-3">
                                    {value}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </>
    );
}

SecuritySettings.layout = {
    breadcrumbs: [{ title: 'Settings', href: settingsIndex() }],
};
