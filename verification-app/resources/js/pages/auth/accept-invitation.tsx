import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/invitation';

type Props = {
    valid: boolean;
    email: string | null;
    name: string | null;
    token: string | null;
    passwordRules: string;
};

/**
 * Following an invitation email: choose a password. MFA setup comes next,
 * at the first sign-in.
 */
export default function AcceptInvitation({
    valid,
    email,
    name,
    token,
    passwordRules,
}: Props) {
    if (!valid) {
        return (
            <>
                <Head title="Invitation expired" />
                <div className="space-y-4">
                    <p className="text-sm text-muted-foreground">
                        This invitation link has expired or has already been
                        used. Invitation links work once, for 48 hours.
                    </p>
                    <p className="text-sm text-muted-foreground">
                        Ask a Lumora admin to send you a new invitation, or{' '}
                        <TextLink href={login()}>sign in</TextLink> if you
                        already chose a password.
                    </p>
                </div>
            </>
        );
    }

    return (
        <>
            <Head title="Choose your password" />
            <p className="mb-5 text-sm text-muted-foreground">
                Welcome, <strong className="text-foreground">{name}</strong>.
                Choose a password of at least 12 characters for{' '}
                <strong className="text-foreground">{email}</strong>.
            </p>

            <Form
                {...store.form()}
                resetOnSuccess={['password', 'password_confirmation']}
                className="flex flex-col gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <input type="hidden" name="token" value={token ?? ''} />
                        <input type="hidden" name="email" value={email ?? ''} />
                        <div className="grid gap-2">
                            <Label htmlFor="password">New password</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                autoFocus
                                autoComplete="new-password"
                                passwordrules={passwordRules}
                                className="h-11"
                            />
                            <InputError message={errors.password} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password_confirmation">
                                Confirm password
                            </Label>
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                required
                                autoComplete="new-password"
                                passwordrules={passwordRules}
                                className="h-11"
                            />
                            <InputError
                                message={errors.password_confirmation}
                            />
                        </div>

                        <InputError message={errors.email} />

                        <Button
                            type="submit"
                            className="h-11 w-full"
                            disabled={processing}
                        >
                            {processing && <Spinner />}
                            Save password
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

AcceptInvitation.layout = {
    title: 'Set up your account',
    description: 'You were invited to Lumora Verification.',
};
