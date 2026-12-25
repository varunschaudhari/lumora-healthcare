import { Form } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import TwoFactorRecoveryCodes from '@/components/two-factor-recovery-codes';
import TwoFactorSetupModal from '@/components/two-factor-setup-modal';
import { Button } from '@/components/ui/button';
import { useTwoFactorAuth } from '@/hooks/use-two-factor-auth';
import { enable } from '@/routes/two-factor';

export type Props = {
    twoFactorEnabled: boolean;
    /** Setup was started earlier but the code was never confirmed. */
    setupStarted?: boolean;
};

/**
 * Turns two-factor sign-in on and shows recovery codes. Once on it can't be
 * switched off (an admin can reset it for a lost phone).
 */
export default function ManageTwoFactor({
    twoFactorEnabled,
    setupStarted = false,
}: Props) {
    const {
        qrCodeSvg,
        hasSetupData,
        manualSetupKey,
        clearSetupData,
        fetchSetupData,
        recoveryCodesList,
        fetchRecoveryCodes,
        errors,
    } = useTwoFactorAuth();
    const [showSetupModal, setShowSetupModal] = useState<boolean>(false);

    if (twoFactorEnabled) {
        return (
            <div className="space-y-4">
                <p className="flex items-center gap-2 text-sm font-semibold text-[#11734F]">
                    <ShieldCheck className="size-5" />
                    Two-factor sign-in is on for your account.
                </p>
                <p className="text-sm text-muted-foreground">
                    Each sign-in asks for the 6-digit code from your
                    authenticator app. If you lose your phone, use a recovery
                    code, or ask an admin to reset your two-factor sign-in.
                </p>
                <TwoFactorRecoveryCodes
                    recoveryCodesList={recoveryCodesList}
                    fetchRecoveryCodes={fetchRecoveryCodes}
                    errors={errors}
                />
            </div>
        );
    }

    return (
        <div className="space-y-4">
            <ol className="list-decimal space-y-2 pl-5 text-sm text-muted-foreground">
                <li>
                    Install an authenticator app on your phone, such as Google
                    Authenticator or Microsoft Authenticator.
                </li>
                <li>Scan the QR code shown on the next screen.</li>
                <li>Enter the 6-digit code the app shows.</li>
            </ol>

            {hasSetupData || setupStarted ? (
                <Button
                    onClick={() => {
                        setShowSetupModal(true);
                    }}
                >
                    <ShieldCheck />
                    Continue setup
                </Button>
            ) : (
                <Form
                    {...enable.form()}
                    onSuccess={() => setShowSetupModal(true)}
                >
                    {({ processing }) => (
                        <Button type="submit" disabled={processing}>
                            <ShieldCheck />
                            Set up my authenticator app
                        </Button>
                    )}
                </Form>
            )}

            <TwoFactorSetupModal
                isOpen={showSetupModal}
                onClose={() => setShowSetupModal(false)}
                requiresConfirmation={true}
                twoFactorEnabled={twoFactorEnabled}
                qrCodeSvg={qrCodeSvg}
                manualSetupKey={manualSetupKey}
                clearSetupData={clearSetupData}
                fetchSetupData={fetchSetupData}
                errors={errors}
            />
        </div>
    );
}
