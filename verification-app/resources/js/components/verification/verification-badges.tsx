import { StatusBadge } from '@/components/status-badge';

const statusTones = {
    draft: 'inactive',
    pending: 'invited',
    completed: 'active',
    failed: 'warning',
} as const;

const statusLabels: Record<string, string> = {
    draft: 'Draft',
    pending: 'Pending',
    completed: 'Completed',
    failed: 'Failed',
};

const eligibilityTones = {
    active: 'active',
    inactive: 'inactive',
    terminated: 'warning',
    not_yet_effective: 'invited',
    unknown: 'inactive',
} as const;

const eligibilityLabels: Record<string, string> = {
    active: 'Active',
    inactive: 'Inactive',
    terminated: 'Terminated',
    not_yet_effective: 'Not yet effective',
    unknown: 'Unknown',
};

/**
 * How the verification went.
 */
export function VerificationStatusBadge({ status }: { status: string }) {
    const tone = statusTones[status as keyof typeof statusTones] ?? 'inactive';

    return (
        <StatusBadge tone={tone}>{statusLabels[status] ?? status}</StatusBadge>
    );
}

/**
 * What the payer said about coverage. Shown separately from the status.
 */
export function EligibilityBadge({ status }: { status: string | null }) {
    if (status === null) {
        return <span className="text-muted-foreground">—</span>;
    }

    const tone =
        eligibilityTones[status as keyof typeof eligibilityTones] ?? 'inactive';

    return (
        <StatusBadge tone={tone}>
            Eligibility: {eligibilityLabels[status] ?? status}
        </StatusBadge>
    );
}

export function FormTypeBadge({ formType }: { formType: string }) {
    return (
        <span className="inline-flex items-center rounded-full border border-border px-2.5 py-0.5 text-xs font-bold whitespace-nowrap text-[#14625F]">
            {formType === 'full' ? 'Full form' : 'Short form'}
        </span>
    );
}
