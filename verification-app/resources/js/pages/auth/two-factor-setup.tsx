import { Head, Link } from '@inertiajs/react';
import ManageTwoFactor from '@/components/manage-two-factor';
import { Button } from '@/components/ui/button';
import { dashboard, logout } from '@/routes';

type Props = {
    setupStarted: boolean;
    confirmed: boolean;
};

/**
 * The mandatory first-sign-in step. Nothing else in the app opens until
 * an authenticator app is confirmed.
 */
export default function TwoFactorSetup({ setupStarted, confirmed }: Props) {
    return (
        <>
            <Head title="Set up two-factor sign-in" />

            {confirmed ? (
                <div className="space-y-6">
                    <ManageTwoFactor twoFactorEnabled={true} />
                    <p className="text-sm text-muted-foreground">
                        Save your recovery codes somewhere safe, such as a
                        password manager. Each one works once if you can&rsquo;t
                        use your phone.
                    </p>
                    <Button asChild className="w-full">
                        <Link href={dashboard()}>
                            Continue to the dashboard
                        </Link>
                    </Button>
                </div>
            ) : (
                <div className="space-y-6">
                    <ManageTwoFactor
                        twoFactorEnabled={false}
                        setupStarted={setupStarted}
                    />
                    <p className="text-sm text-muted-foreground">
                        Not now?{' '}
                        <Link
                            href={logout()}
                            as="button"
                            className="font-semibold text-[#14625F] underline underline-offset-4"
                        >
                            Sign out
                        </Link>
                    </p>
                </div>
            )}
        </>
    );
}

TwoFactorSetup.layout = {
    title: 'Set up two-factor sign-in',
    description:
        'Every Lumora account needs a code from an authenticator app at sign-in. This takes about two minutes.',
};
