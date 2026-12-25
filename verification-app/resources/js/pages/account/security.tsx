import { Form, Head } from '@inertiajs/react';
import { useRef } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ManageTwoFactor from '@/components/manage-two-factor';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { update } from '@/routes/account/password';
import { edit } from '@/routes/account/security';

type Props = {
    passwordRules: string;
    twoFactorEnabled: boolean;
    mfaRequired: boolean;
};

export default function Security({
    passwordRules,
    twoFactorEnabled,
    mfaRequired,
}: Props) {
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);

    return (
        <>
            <Head title="Password and two-factor" />

            <div className="space-y-10">
                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title="Change password"
                        description="At least 12 characters. A long passphrase is easier to remember and harder to guess."
                    />

                    <Form
                        {...update.form()}
                        options={{ preserveScroll: true }}
                        resetOnError={[
                            'password',
                            'password_confirmation',
                            'current_password',
                        ]}
                        resetOnSuccess
                        onError={(errors) => {
                            if (errors.password) {
                                passwordInput.current?.focus();
                            }

                            if (errors.current_password) {
                                currentPasswordInput.current?.focus();
                            }
                        }}
                        className="space-y-6"
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="current_password">
                                        Current password
                                    </Label>
                                    <PasswordInput
                                        id="current_password"
                                        ref={currentPasswordInput}
                                        name="current_password"
                                        autoComplete="current-password"
                                        className="h-11"
                                    />
                                    <InputError
                                        message={errors.current_password}
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="password">
                                        New password
                                    </Label>
                                    <PasswordInput
                                        id="password"
                                        ref={passwordInput}
                                        name="password"
                                        autoComplete="new-password"
                                        passwordrules={passwordRules}
                                        className="h-11"
                                    />
                                    <InputError message={errors.password} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="password_confirmation">
                                        Confirm new password
                                    </Label>
                                    <PasswordInput
                                        id="password_confirmation"
                                        name="password_confirmation"
                                        autoComplete="new-password"
                                        passwordrules={passwordRules}
                                        className="h-11"
                                    />
                                    <InputError
                                        message={errors.password_confirmation}
                                    />
                                </div>

                                <Button
                                    disabled={processing}
                                    data-test="update-password-button"
                                >
                                    Save password
                                </Button>
                            </>
                        )}
                    </Form>
                </div>

                <div className="space-y-4 border-t border-border pt-8">
                    <Heading
                        variant="small"
                        title="Two-factor sign-in"
                        description={
                            mfaRequired
                                ? 'Required for every Lumora account.'
                                : 'Optional: once on, each sign-in also asks for a code from your phone.'
                        }
                    />
                    <ManageTwoFactor twoFactorEnabled={twoFactorEnabled} />
                </div>
            </div>
        </>
    );
}

Security.layout = {
    breadcrumbs: [{ title: 'My account', href: edit() }],
};
