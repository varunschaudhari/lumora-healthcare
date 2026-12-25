import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, RefreshCcw } from 'lucide-react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { VerificationResults } from '@/components/verification/verification-results';
import { formatDate } from '@/lib/verification';
import { search } from '@/routes';
import { create } from '@/routes/verifications';
import type { Paginated, VerificationRow } from '@/types/verification';

type Props = {
    patient: {
        id: string;
        name: string;
        dob: string | null;
        practicePatientId: string | null;
        practice: string;
    };
    latest: { id: string; recordNumber: string } | null;
    records: Paginated<VerificationRow>;
};

/**
 * One patient's verification history: every verification recorded for
 * them, newest first. Each one is its own record; a later verification
 * never changes an earlier one.
 */
export default function PatientShow({ patient, latest, records }: Props) {
    return (
        <>
            <Head title={`${patient.name}: history`} />
            <Link
                href={search()}
                className="mb-4 inline-flex items-center gap-1 text-sm font-semibold text-[#14625F]"
            >
                <ArrowLeft className="size-4" aria-hidden="true" /> Patient
                search
            </Link>

            <PageHeader
                eyebrow={patient.practice}
                title={patient.name}
                description="Verification history, newest first. Each verification is kept as it was recorded."
                actions={
                    latest && (
                        <Button asChild>
                            <Link href={create({ query: { from: latest.id } })}>
                                <RefreshCcw
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                Re-verify from {latest.recordNumber}
                            </Link>
                        </Button>
                    )
                }
            />

            <dl className="mb-6 grid grid-cols-[repeat(auto-fit,minmax(min(180px,100%),1fr))] gap-4 rounded-2xl border border-border bg-card p-5">
                {[
                    ['Date of birth', formatDate(patient.dob)],
                    ['Patient ID', patient.practicePatientId],
                    ['Practice', patient.practice],
                    ['Verifications', records.total.toLocaleString('en-US')],
                ].map(([label, value]) => (
                    <div key={label}>
                        <dt className="text-xs font-bold tracking-wide text-muted-foreground uppercase">
                            {label}
                        </dt>
                        <dd className="mt-1 text-[15px]">
                            {value ?? (
                                <span className="text-muted-foreground">
                                    Not stated
                                </span>
                            )}
                        </dd>
                    </div>
                ))}
            </dl>

            <VerificationResults
                records={records}
                showPatient={false}
                emptyMessage="No verifications for this patient yet."
                countLabel={
                    records.total === 1 ? 'verification' : 'verifications'
                }
            />
        </>
    );
}
