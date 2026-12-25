import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Download,
    ExternalLink,
    FileText,
    Paperclip,
    Pencil,
    Printer,
    RefreshCcw,
    RotateCcw,
    Trash2,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    EligibilityBadge,
    FormTypeBadge,
    VerificationStatusBadge,
} from '@/components/verification/verification-badges';
import { AssigneeControl } from '@/components/worklist/assignee-control';
import { DueLabel } from '@/components/worklist/due-label';
import { formatDateTime } from '@/lib/format';
import { printPdf } from '@/lib/pdf';
import {
    formatBytes,
    formatDate,
    formatMoney,
    optionLabel,
} from '@/lib/verification';
import { show as patientHistory } from '@/routes/patients';
import { create, edit, index, show } from '@/routes/verifications';
import {
    destroy as destroyDocument,
    show as downloadDocument,
    store as storeDocument,
} from '@/routes/verifications/documents';
import {
    latest as latestPdf,
    show as showPdf,
} from '@/routes/verifications/pdf';
import type {
    VerificationFields,
    VerificationOptions,
} from '@/types/verification';
import type { DueBucket, StaffOption } from '@/types/worklist';

type Props = {
    verification: VerificationFields;
    meta: {
        id: string;
        recordNumber: string;
        practice: string;
        insuranceCompany: string | null;
        verifiedBy: string | null;
        createdBy: string | null;
        updatedBy: string | null;
        createdAt: string | null;
        updatedAt: string | null;
        completedAt: string | null;
        previous: { id: string; recordNumber: string } | null;
        worklist: {
            assignee: { id: string; name: string } | null;
            due: string | null;
            retryOn: string | null;
            attempt: number;
            followUp: { id: string; recordNumber: string } | null;
        };
    };
    history: {
        id: number;
        from: string | null;
        to: string;
        failureReason: string | null;
        comment: string | null;
        by: string | null;
        at: string;
    }[];
    documents: {
        id: string;
        name: string;
        sizeBytes: number;
        uploadedBy: string | null;
        uploadedAt: string | null;
        removedAt: string | null;
    }[];
    otherVerifications: {
        id: string;
        recordNumber: string;
        formType: string;
        status: string;
        eligibilityStatus: string | null;
        verificationDate: string | null;
    }[];
    pdf: {
        available: boolean;
        latestIsCurrent: boolean | null;
        versions: {
            id: string;
            versionNo: number;
            reason: string;
            generatedBy: string;
            generatedAt: string;
            sizeBytes: number;
        }[];
    };
    can: {
        edit: boolean;
        manageDocuments: boolean;
        claim: boolean;
        release: boolean;
        assign: boolean;
    };
    staff: StaffOption[];
    today: string;
    nextWorkingDay: string;
    attachments: { maxKb: number; types: string[] };
    options: VerificationOptions;
};

/**
 * A blank value reads "Not stated": the payer didn't give it, which is not
 * the same as zero or "none".
 */
function Value({ children }: { children: ReactNode }) {
    if (children === null || children === undefined || children === '') {
        return <span className="text-muted-foreground">Not stated</span>;
    }

    return <>{children}</>;
}

function Fields({ items }: { items: [string, ReactNode][] }) {
    return (
        <dl className="grid grid-cols-[repeat(auto-fit,minmax(min(200px,100%),1fr))] gap-x-6 gap-y-4">
            {items.map(([label, value]) => (
                <div key={label} className="min-w-0">
                    <dt className="text-xs font-bold tracking-wide text-muted-foreground uppercase">
                        {label}
                    </dt>
                    <dd className="mt-1 text-[15px] break-words whitespace-pre-line">
                        <Value>{value}</Value>
                    </dd>
                </div>
            ))}
        </dl>
    );
}

function Card({
    title,
    children,
    actions,
}: {
    title: string;
    children: ReactNode;
    actions?: ReactNode;
}) {
    return (
        <section className="rounded-2xl border border-border bg-card p-5 md:p-6">
            <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-lg font-bold">{title}</h2>
                {actions}
            </div>
            {children}
        </section>
    );
}

export default function VerificationShow({
    verification: v,
    meta,
    history,
    documents,
    otherVerifications,
    pdf,
    can,
    staff,
    today,
    nextWorkingDay,
    attachments,
    options,
}: Props) {
    const isFull = v.form_type === 'full';
    const work = meta.worklist;
    // A failed verification nobody has followed up yet: the main action is to try again.
    const isRetryable = v.status === 'failed' && work.followUp === null;
    const workDue = v.status === 'failed' ? work.retryOn : work.due;
    const dueBucket = (due: string | null): DueBucket | null => {
        if (due === null) {
            return null;
        }

        return due < today
            ? 'overdue'
            : due === today
              ? 'today'
              : due <= nextWorkingDay
                ? 'next'
                : 'later';
    };
    const upload = useForm<{ file: File | null }>({ file: null });
    const [removing, setRemoving] = useState<Props['documents'][number] | null>(
        null,
    );
    const [fileKey, setFileKey] = useState(0);
    const [printing, setPrinting] = useState(false);
    const [refreshPdf, setRefreshPdf] = useState(false);

    // Opening the PDF can make a new version. Refresh the version list when
    // the user comes back from the PDF tab.
    useEffect(() => {
        if (!refreshPdf) {
            return;
        }

        const onVisible = () => {
            if (document.visibilityState === 'visible') {
                setRefreshPdf(false);
                router.reload({ only: ['pdf'] });
            }
        };
        document.addEventListener('visibilitychange', onVisible);

        return () =>
            document.removeEventListener('visibilitychange', onVisible);
    }, [refreshPdf]);

    const latestVersion = pdf.versions[0] ?? null;
    const latestUrl = (as: 'preview' | 'print' | 'download') =>
        latestPdf(meta.id, { query: { as } }).url;

    const print = () => {
        setPrinting(true);
        printPdf(latestUrl('print'), () => {
            setPrinting(false);
            router.reload({ only: ['pdf'] });
        });
    };

    const download = () => {
        window.location.href = latestUrl('download');
        // A download doesn't leave the page, so refresh the list shortly after.
        window.setTimeout(() => router.reload({ only: ['pdf'] }), 4000);
    };

    const submitUpload = (event: React.FormEvent) => {
        event.preventDefault();
        upload.submit(storeDocument(meta.id), {
            preserveScroll: true,
            onSuccess: () => {
                upload.reset();
                setFileKey((key) => key + 1);
            },
        });
    };

    const remove = () => {
        if (!removing) {
            return;
        }

        router.visit(
            destroyDocument({ verification: meta.id, document: removing.id }),
            { preserveScroll: true, onFinish: () => setRemoving(null) },
        );
    };

    const subscriberName =
        v.relationship_to_subscriber === 'self'
            ? `${v.patient_first_name ?? ''} ${v.patient_last_name ?? ''} (the patient)`
            : [v.subscriber_first_name, v.subscriber_last_name]
                  .filter(Boolean)
                  .join(' ');

    const activeDocuments = documents.filter((d) => d.removedAt === null);
    const removedDocuments = documents.filter((d) => d.removedAt !== null);

    return (
        <>
            <Head title={meta.recordNumber} />
            <Link
                href={index()}
                className="mb-4 inline-flex items-center gap-1 text-sm font-semibold text-[#14625F]"
            >
                <ArrowLeft className="size-4" aria-hidden="true" /> All
                verifications
            </Link>

            <PageHeader
                eyebrow={meta.practice}
                title={meta.recordNumber}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        <VerificationStatusBadge status={v.status} />
                        {v.eligibility_status && (
                            <EligibilityBadge status={v.eligibility_status} />
                        )}
                        <FormTypeBadge formType={v.form_type} />
                    </span>
                }
                actions={
                    <>
                        {can.edit && (
                            <Button asChild variant="outline">
                                <Link href={edit(meta.id)}>
                                    <Pencil
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    Edit
                                </Link>
                            </Button>
                        )}
                        <Button asChild>
                            <Link href={create({ query: { from: meta.id } })}>
                                {isRetryable ? (
                                    <RotateCcw
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <RefreshCcw
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                )}
                                {isRetryable ? 'Retry' : 'Re-verify'}
                            </Link>
                        </Button>
                        {pdf.available && (
                            <Button asChild variant="outline">
                                <a
                                    href={latestUrl('preview')}
                                    target="_blank"
                                    rel="noopener"
                                    onClick={() => setRefreshPdf(true)}
                                >
                                    <FileText
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    Preview PDF
                                    <span className="sr-only">
                                        (opens in a new tab)
                                    </span>
                                </a>
                            </Button>
                        )}
                    </>
                }
            />

            {!can.edit && v.status === 'completed' && (
                <p className="mb-4 rounded-xl border border-border bg-secondary/60 px-4 py-3 text-sm text-muted-foreground">
                    This verification is completed. Only staff allowed to edit
                    completed verifications for this practice can change it. Use
                    Re-verify to record a new verification.
                </p>
            )}

            <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_340px]">
                <div className="min-w-0 space-y-6">
                    <Card title="Patient">
                        <Fields
                            items={[
                                [
                                    'Patient name',
                                    `${v.patient_first_name ?? ''} ${v.patient_last_name ?? ''}`.trim(),
                                ],
                                ['Patient ID', v.practice_patient_id],
                                ['Date of birth', formatDate(v.patient_dob)],
                                [
                                    'Date of service',
                                    formatDate(v.date_of_service),
                                ],
                                ['Subscriber', subscriberName],
                                [
                                    'Relationship to subscriber',
                                    optionLabel(
                                        options.relationships,
                                        v.relationship_to_subscriber,
                                    ),
                                ],
                                ...(v.relationship_to_subscriber !== 'self'
                                    ? ([
                                          [
                                              'Subscriber date of birth',
                                              formatDate(v.subscriber_dob),
                                          ],
                                      ] as [string, ReactNode][])
                                    : []),
                            ]}
                        />
                    </Card>

                    <Card title="Insurance">
                        <Fields
                            items={[
                                ['Insurance company', meta.insuranceCompany],
                                ['Plan name', v.plan_name],
                                ['Member ID', v.member_id],
                                ['Group name', v.group_name],
                                ['Group number', v.group_number],
                                ['Payer ID', v.payer_id],
                            ]}
                        />
                    </Card>

                    <Card
                        title={
                            isFull
                                ? 'Eligibility and deductibles'
                                : 'Eligibility'
                        }
                    >
                        <Fields
                            items={[
                                [
                                    'Verification date',
                                    formatDate(v.verification_date),
                                ],
                                [
                                    'Eligibility status',
                                    optionLabel(
                                        options.eligibilityStatuses,
                                        v.eligibility_status,
                                    ),
                                ],
                                [
                                    'Effective date',
                                    formatDate(v.effective_date),
                                ],
                                [
                                    'Termination date',
                                    formatDate(v.termination_date),
                                ],
                                [
                                    'Individual deductible',
                                    formatMoney(v.individual_deductible),
                                ],
                                [
                                    isFull
                                        ? 'Remaining individual deductible'
                                        : 'Remaining deductible',
                                    formatMoney(
                                        v.remaining_individual_deductible,
                                    ),
                                ],
                                ...(isFull
                                    ? ([
                                          [
                                              'Family deductible',
                                              formatMoney(v.family_deductible),
                                          ],
                                          [
                                              'Remaining family deductible',
                                              formatMoney(
                                                  v.remaining_family_deductible,
                                              ),
                                          ],
                                      ] as [string, ReactNode][])
                                    : []),
                                [
                                    'Annual maximum',
                                    formatMoney(v.annual_maximum),
                                ],
                                [
                                    'Remaining annual maximum',
                                    formatMoney(v.remaining_annual_maximum),
                                ],
                            ]}
                        />
                    </Card>

                    {isFull && (
                        <Card title="Coverage details">
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[620px] text-sm">
                                    <thead>
                                        <tr className="text-left text-xs font-bold tracking-wide text-muted-foreground uppercase">
                                            <th
                                                scope="col"
                                                className="py-2 pr-3"
                                            >
                                                Category
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-2 py-2"
                                            >
                                                Coverage
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-2 py-2"
                                            >
                                                Waiting period
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-2 py-2"
                                            >
                                                Frequency
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-2 py-2"
                                            >
                                                Remaining
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-2 py-2"
                                            >
                                                Restrictions and notes
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {options.benefitCategories.map(
                                            (category) => {
                                                const b =
                                                    v.benefits[category.value];
                                                const coverage = [
                                                    b?.coverage_percent
                                                        ? `${Number(b.coverage_percent)}%`
                                                        : null,
                                                    b?.coverage_text,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ');

                                                return (
                                                    <tr
                                                        key={category.value}
                                                        className="border-t border-border align-top"
                                                    >
                                                        <th
                                                            scope="row"
                                                            className="py-2 pr-3 text-left font-semibold"
                                                        >
                                                            {category.label}
                                                        </th>
                                                        <td className="px-2 py-2">
                                                            <Value>
                                                                {coverage}
                                                            </Value>
                                                        </td>
                                                        <td className="px-2 py-2">
                                                            <Value>
                                                                {
                                                                    b?.waiting_period
                                                                }
                                                            </Value>
                                                        </td>
                                                        <td className="px-2 py-2">
                                                            <Value>
                                                                {
                                                                    b?.frequency_limits
                                                                }
                                                            </Value>
                                                        </td>
                                                        <td className="px-2 py-2">
                                                            <Value>
                                                                {
                                                                    b?.remaining_benefits
                                                                }
                                                            </Value>
                                                        </td>
                                                        <td className="px-2 py-2 whitespace-pre-line">
                                                            <Value>
                                                                {[
                                                                    b?.restrictions,
                                                                    b?.notes,
                                                                ]
                                                                    .filter(
                                                                        Boolean,
                                                                    )
                                                                    .join('\n')}
                                                            </Value>
                                                        </td>
                                                    </tr>
                                                );
                                            },
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </Card>
                    )}

                    {isFull && (
                        <Card title="Additional benefits">
                            <Fields
                                items={[
                                    [
                                        'Missing tooth clause',
                                        [
                                            optionLabel(
                                                options.missingToothClauses,
                                                v.missing_tooth_clause,
                                            ),
                                            v.missing_tooth_notes,
                                        ]
                                            .filter(Boolean)
                                            .join('\n'),
                                    ],
                                    [
                                        'Replacement limitations',
                                        v.replacement_limitations,
                                    ],
                                    [
                                        'Downgrade provisions',
                                        v.downgrade_provisions,
                                    ],
                                    [
                                        'Alternate benefits',
                                        v.alternate_benefits,
                                    ],
                                    ['Age limitations', v.age_limitations],
                                    ['Exclusions', v.exclusions],
                                    [
                                        'Coordination of benefits',
                                        v.coordination_of_benefits,
                                    ],
                                    [
                                        'Out-of-network benefits',
                                        v.out_of_network_benefits,
                                    ],
                                    [
                                        'Claim submission address',
                                        v.claim_submission_address,
                                    ],
                                    [
                                        'Payer contact details',
                                        v.payer_contact_details,
                                    ],
                                ]}
                            />
                        </Card>
                    )}

                    {isFull && (
                        <Card title="Frequency limitations">
                            <Fields
                                items={v.frequency_limits.map((row) => [
                                    row.procedure_key === 'other'
                                        ? (row.procedure_label ?? 'Other')
                                        : (optionLabel(
                                              options.frequencyProcedures,
                                              row.procedure_key,
                                          ) ?? row.procedure_key),
                                    [
                                        row.limit_text,
                                        row.last_service_date
                                            ? `Last service ${formatDate(row.last_service_date)}`
                                            : null,
                                        row.notes,
                                    ]
                                        .filter(Boolean)
                                        .join('\n'),
                                ])}
                            />
                        </Card>
                    )}

                    {isFull && v.custom_fields.length > 0 && (
                        <Card title="Additional fields">
                            <Fields
                                items={v.custom_fields.map((row, i) => [
                                    row.label ?? `Field ${i + 1}`,
                                    row.value,
                                ])}
                            />
                        </Card>
                    )}

                    <Card title="Verification notes">
                        <Fields
                            items={[
                                [
                                    'Verification reference number',
                                    v.reference_number,
                                ],
                                ['Insurance representative', v.rep_name],
                                [
                                    'Call reference number',
                                    v.call_reference_number,
                                ],
                                ['Employee', meta.verifiedBy],
                                ['Additional remarks', v.remarks],
                            ]}
                        />
                    </Card>

                    <Card title="Outcome">
                        <Fields
                            items={[
                                [
                                    'Status',
                                    optionLabel(options.statuses, v.status),
                                ],
                                ...(v.status === 'failed'
                                    ? ([
                                          [
                                              'Failure reason',
                                              optionLabel(
                                                  options.failureReasons,
                                                  v.failure_reason,
                                              ),
                                          ],
                                          ['Comments', v.failure_comment],
                                      ] as [string, ReactNode][])
                                    : []),
                                [
                                    'Completed',
                                    meta.completedAt
                                        ? formatDateTime(meta.completedAt)
                                        : 'Not completed',
                                ],
                            ]}
                        />
                    </Card>
                </div>

                <aside className="min-w-0 space-y-6">
                    {v.status !== 'completed' && (
                        <Card title="Worklist">
                            <dl className="space-y-3 text-sm">
                                <div>
                                    <dt className="mb-1 text-muted-foreground">
                                        Assigned to
                                    </dt>
                                    <dd>
                                        <AssigneeControl
                                            recordId={meta.id}
                                            recordNumber={meta.recordNumber}
                                            practiceId={v.client_id ?? ''}
                                            assignee={work.assignee}
                                            can={{
                                                claim: can.claim,
                                                release: can.release,
                                                assign: can.assign,
                                            }}
                                            staff={staff}
                                        />
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground">
                                        {v.status === 'failed'
                                            ? 'Retry'
                                            : 'Due'}
                                    </dt>
                                    <dd className="mt-0.5">
                                        {work.followUp ? (
                                            <>
                                                Followed up by{' '}
                                                <Link
                                                    href={show(
                                                        work.followUp.id,
                                                    )}
                                                    className="font-semibold text-[#14625F] underline-offset-2 hover:underline"
                                                >
                                                    {work.followUp.recordNumber}
                                                </Link>
                                            </>
                                        ) : v.status === 'failed' &&
                                          workDue === null ? (
                                            <span className="text-muted-foreground">
                                                Waiting for the practice&rsquo;s
                                                corrected details
                                            </span>
                                        ) : (
                                            <DueLabel
                                                due={workDue}
                                                bucket={dueBucket(workDue)}
                                                isRetry={v.status === 'failed'}
                                            />
                                        )}
                                    </dd>
                                </div>
                                {work.attempt > 1 && (
                                    <div>
                                        <dt className="text-muted-foreground">
                                            Attempt
                                        </dt>
                                        <dd className="mt-0.5">
                                            {work.attempt}
                                        </dd>
                                    </div>
                                )}
                            </dl>
                        </Card>
                    )}
                    <Card title="Record">
                        <dl className="space-y-3 text-sm">
                            <div>
                                <dt className="text-muted-foreground">
                                    Created
                                </dt>
                                <dd>
                                    {formatDateTime(meta.createdAt)}
                                    {meta.createdBy && ` by ${meta.createdBy}`}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    Last changed
                                </dt>
                                <dd>
                                    {formatDateTime(meta.updatedAt)}
                                    {meta.updatedBy && ` by ${meta.updatedBy}`}
                                </dd>
                            </div>
                            {meta.previous && (
                                <div>
                                    <dt className="text-muted-foreground">
                                        Re-verification of
                                    </dt>
                                    <dd>
                                        <Link
                                            href={show(meta.previous.id)}
                                            className="font-semibold text-[#14625F] underline-offset-2 hover:underline"
                                        >
                                            {meta.previous.recordNumber}
                                        </Link>
                                    </dd>
                                </div>
                            )}
                        </dl>
                    </Card>

                    <Card title="PDF">
                        {!pdf.available ? (
                            <p className="text-sm text-muted-foreground">
                                A PDF can be made once the verification is
                                Completed or Failed.
                                {pdf.versions.length > 0 &&
                                    ' Earlier versions are still listed below.'}
                            </p>
                        ) : (
                            <>
                                <p className="text-sm text-muted-foreground">
                                    {latestVersion === null
                                        ? 'No PDF yet. Opening it makes version 1 from the saved record.'
                                        : pdf.latestIsCurrent
                                          ? `Version ${latestVersion.versionNo} shows the record as it is now.`
                                          : `The record changed after version ${latestVersion.versionNo}. Opening the PDF makes version ${latestVersion.versionNo + 1}.`}
                                </p>
                                <div className="mt-3 flex flex-wrap gap-2">
                                    <Button asChild variant="outline" size="sm">
                                        <a
                                            href={latestUrl('preview')}
                                            target="_blank"
                                            rel="noopener"
                                            onClick={() => setRefreshPdf(true)}
                                        >
                                            <ExternalLink
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            Preview
                                            <span className="sr-only">
                                                {' '}
                                                PDF (opens in a new tab)
                                            </span>
                                        </a>
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={print}
                                        disabled={printing}
                                    >
                                        <Printer
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        {printing ? 'Preparing…' : 'Print'}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={download}
                                    >
                                        <Download
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        Download
                                    </Button>
                                </div>
                            </>
                        )}
                        {pdf.versions.length > 0 && (
                            <ul className="mt-4 space-y-2">
                                {pdf.versions.map((version, i) => (
                                    <li
                                        key={version.id}
                                        className="rounded-lg border border-border px-3 py-2 text-sm"
                                    >
                                        <p className="font-semibold">
                                            Version {version.versionNo}
                                            {i === 0 && pdf.latestIsCurrent && (
                                                <span className="ml-2 rounded bg-secondary px-1.5 py-0.5 text-xs font-semibold text-[#14625F]">
                                                    Current
                                                </span>
                                            )}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {version.reason} ·{' '}
                                            {version.generatedBy},{' '}
                                            {formatDateTime(
                                                version.generatedAt,
                                            )}{' '}
                                            · {formatBytes(version.sizeBytes)}
                                        </p>
                                        <p className="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                                            <a
                                                href={
                                                    showPdf({
                                                        verification: meta.id,
                                                        pdfVersion: version.id,
                                                    }).url
                                                }
                                                target="_blank"
                                                rel="noopener"
                                                className="font-semibold text-[#14625F] underline-offset-2 hover:underline"
                                            >
                                                Open
                                                <span className="sr-only">
                                                    {' '}
                                                    version {
                                                        version.versionNo
                                                    }{' '}
                                                    (opens in a new tab)
                                                </span>
                                            </a>
                                            <a
                                                href={
                                                    showPdf(
                                                        {
                                                            verification:
                                                                meta.id,
                                                            pdfVersion:
                                                                version.id,
                                                        },
                                                        {
                                                            query: {
                                                                as: 'download',
                                                            },
                                                        },
                                                    ).url
                                                }
                                                className="font-semibold text-[#14625F] underline-offset-2 hover:underline"
                                            >
                                                Download
                                                <span className="sr-only">
                                                    {' '}
                                                    version {version.versionNo}
                                                </span>
                                            </a>
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>

                    <Card title="Attachments">
                        {activeDocuments.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                No files attached.
                            </p>
                        )}
                        <ul className="space-y-2">
                            {activeDocuments.map((document) => (
                                <li
                                    key={document.id}
                                    className="flex items-start justify-between gap-2 rounded-lg border border-border px-3 py-2 text-sm"
                                >
                                    <div className="min-w-0">
                                        <a
                                            href={
                                                downloadDocument({
                                                    verification: meta.id,
                                                    document: document.id,
                                                }).url
                                            }
                                            className="inline-flex items-center gap-1 font-semibold break-all text-[#14625F] underline-offset-2 hover:underline"
                                        >
                                            <Download
                                                className="size-4 shrink-0"
                                                aria-hidden="true"
                                            />
                                            {document.name}
                                        </a>
                                        <p className="text-xs text-muted-foreground">
                                            {formatBytes(document.sizeBytes)} ·{' '}
                                            {document.uploadedBy ?? 'Unknown'},{' '}
                                            {formatDateTime(
                                                document.uploadedAt,
                                            )}
                                        </p>
                                    </div>
                                    {can.manageDocuments && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`Remove ${document.name}`}
                                            onClick={() =>
                                                setRemoving(document)
                                            }
                                        >
                                            <Trash2
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                        {removedDocuments.length > 0 && (
                            <p className="mt-2 text-xs text-muted-foreground">
                                {removedDocuments.length} removed{' '}
                                {removedDocuments.length === 1
                                    ? 'attachment is'
                                    : 'attachments are'}{' '}
                                listed in the audit log.
                            </p>
                        )}
                        {can.manageDocuments && (
                            <form
                                onSubmit={submitUpload}
                                className="mt-4 space-y-2"
                            >
                                <label
                                    htmlFor="attachment"
                                    className="text-sm font-medium"
                                >
                                    Attach a file
                                </label>
                                <input
                                    key={fileKey}
                                    id="attachment"
                                    type="file"
                                    accept={attachments.types
                                        .map((type) => `.${type}`)
                                        .join(',')}
                                    onChange={(e) =>
                                        upload.setData(
                                            'file',
                                            e.target.files?.[0] ?? null,
                                        )
                                    }
                                    className="block w-full text-sm file:mr-3 file:min-h-10 file:rounded-md file:border-0 file:bg-secondary file:px-3 file:font-semibold"
                                />
                                <p className="text-xs text-muted-foreground">
                                    {attachments.types
                                        .map((type) => type.toUpperCase())
                                        .join(', ')}
                                    , up to{' '}
                                    {Math.round(attachments.maxKb / 1024)} MB.
                                    Stored encrypted.
                                </p>
                                <InputError message={upload.errors.file} />
                                <Button
                                    type="submit"
                                    variant="outline"
                                    disabled={
                                        !upload.data.file || upload.processing
                                    }
                                >
                                    <Paperclip
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    Attach
                                </Button>
                            </form>
                        )}
                    </Card>

                    <Card title="Status history">
                        <ol className="space-y-3">
                            {history.map((row) => (
                                <li
                                    key={row.id}
                                    className="border-l-2 border-[#14625F]/30 pl-3 text-sm"
                                >
                                    <p className="font-semibold">
                                        {row.from
                                            ? `${optionLabel(options.statuses, row.from)} → ${optionLabel(options.statuses, row.to)}`
                                            : `Saved as ${optionLabel(options.statuses, row.to)}`}
                                    </p>
                                    {row.failureReason && (
                                        <p>
                                            {optionLabel(
                                                options.failureReasons,
                                                row.failureReason,
                                            )}
                                        </p>
                                    )}
                                    {row.comment && (
                                        <p className="whitespace-pre-line text-muted-foreground">
                                            {row.comment}
                                        </p>
                                    )}
                                    <p className="text-xs text-muted-foreground">
                                        {row.by ?? 'Unknown'},{' '}
                                        {formatDateTime(row.at)}
                                    </p>
                                </li>
                            ))}
                        </ol>
                    </Card>

                    <Card
                        title="Other verifications for this patient"
                        actions={
                            <Link
                                href={patientHistory(v.patient_id ?? '')}
                                className="text-sm font-semibold text-[#14625F] underline-offset-2 hover:underline"
                            >
                                Full history
                            </Link>
                        }
                    >
                        {otherVerifications.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                None yet.
                            </p>
                        ) : (
                            <ul className="space-y-2">
                                {otherVerifications.map((other) => (
                                    <li
                                        key={other.id}
                                        className="rounded-lg border border-border px-3 py-2 text-sm"
                                    >
                                        <Link
                                            href={show(other.id)}
                                            className="font-semibold text-[#14625F] underline-offset-2 hover:underline"
                                        >
                                            {other.recordNumber}
                                        </Link>
                                        <span className="text-muted-foreground">
                                            {' '}
                                            ·{' '}
                                            {formatDate(
                                                other.verificationDate,
                                            ) ?? 'No date'}
                                        </span>
                                        <div className="mt-1 flex flex-wrap gap-1">
                                            <VerificationStatusBadge
                                                status={other.status}
                                            />
                                            {other.eligibilityStatus && (
                                                <EligibilityBadge
                                                    status={
                                                        other.eligibilityStatus
                                                    }
                                                />
                                            )}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                </aside>
            </div>

            <Dialog
                open={removing !== null}
                onOpenChange={(open) => !open && setRemoving(null)}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Remove this attachment?</DialogTitle>
                        <DialogDescription>
                            {removing?.name} will be deleted. The audit log
                            keeps a note that it was attached and removed.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setRemoving(null)}
                        >
                            Keep it
                        </Button>
                        <Button variant="destructive" onClick={remove}>
                            Remove
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
