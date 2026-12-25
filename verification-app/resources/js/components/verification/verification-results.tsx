import { Link } from '@inertiajs/react';
import {
    EligibilityBadge,
    FormTypeBadge,
    VerificationStatusBadge,
} from '@/components/verification/verification-badges';
import { printPdf } from '@/lib/pdf';
import { cn } from '@/lib/utils';
import { formatDate } from '@/lib/verification';
import { show as patientHistory } from '@/routes/patients';
import { edit, show } from '@/routes/verifications';
import { latest as latestPdf } from '@/routes/verifications/pdf';
import type { Paginated, VerificationRow } from '@/types/verification';

const linkClass =
    'font-semibold text-[#14625F] underline-offset-2 hover:underline';

/**
 * Verifications as a table, with View, Edit (when allowed), PDF and Print
 * (Completed and Failed only) and the patient's history on every row. The
 * date of birth and patient ID under each name tell apart patients who
 * share a name. Used by the list, the search page and patient history.
 */
export function VerificationResults({
    records,
    emptyMessage,
    showPatient = true,
    countLabel = 'verifications',
}: {
    records: Paginated<VerificationRow>;
    emptyMessage: string;
    showPatient?: boolean;
    countLabel?: string;
}) {
    const headings = [
        'Record',
        ...(showPatient ? ['Patient'] : []),
        'Practice',
        'Insurance company',
        'Verified',
        'Status and eligibility',
    ];

    return (
        <>
            <div className="overflow-x-auto rounded-2xl border border-border bg-card">
                <table className="w-full min-w-[960px] border-separate border-spacing-0 text-sm">
                    <thead>
                        <tr className="bg-[#F8FAF9] text-left text-xs font-bold tracking-wide text-muted-foreground uppercase">
                            {headings.map((heading) => (
                                <th
                                    key={heading}
                                    scope="col"
                                    className="border-b border-border px-4 py-3"
                                >
                                    {heading}
                                </th>
                            ))}
                            <th
                                scope="col"
                                className="border-b border-border px-4 py-3"
                            >
                                <span className="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {records.data.length === 0 && (
                            <tr>
                                <td
                                    colSpan={headings.length + 1}
                                    className="px-4 py-10 text-center text-muted-foreground"
                                >
                                    {emptyMessage}
                                </td>
                            </tr>
                        )}
                        {records.data.map((row) => (
                            <tr key={row.id} className="align-top">
                                <td className="border-b border-border px-4 py-3">
                                    <Link
                                        href={show(row.id)}
                                        className={cn(
                                            linkClass,
                                            'whitespace-nowrap',
                                        )}
                                    >
                                        {row.recordNumber}
                                    </Link>
                                    <div className="mt-1">
                                        <FormTypeBadge
                                            formType={row.formType}
                                        />
                                    </div>
                                </td>
                                {showPatient && (
                                    <td className="border-b border-border px-4 py-3">
                                        <span className="font-semibold">
                                            {row.patient.name}
                                        </span>
                                        <div className="text-xs whitespace-nowrap text-muted-foreground">
                                            {row.patient.dob
                                                ? `Born ${formatDate(row.patient.dob)}`
                                                : 'Birth date not recorded'}
                                        </div>
                                        {row.patient.practicePatientId && (
                                            <div className="text-xs text-muted-foreground">
                                                ID{' '}
                                                {row.patient.practicePatientId}
                                            </div>
                                        )}
                                    </td>
                                )}
                                <td className="border-b border-border px-4 py-3">
                                    {row.practice}
                                </td>
                                <td className="border-b border-border px-4 py-3">
                                    {row.insuranceCompany ?? (
                                        <span className="text-muted-foreground">
                                            Not chosen
                                        </span>
                                    )}
                                </td>
                                <td className="border-b border-border px-4 py-3 whitespace-nowrap">
                                    {formatDate(row.verificationDate) ?? '—'}
                                    {row.verifiedBy && (
                                        <div className="text-xs text-muted-foreground">
                                            {row.verifiedBy}
                                        </div>
                                    )}
                                    {row.dateOfService && (
                                        <div className="text-xs text-muted-foreground">
                                            Service{' '}
                                            {formatDate(row.dateOfService)}
                                        </div>
                                    )}
                                </td>
                                <td className="border-b border-border px-4 py-3">
                                    {/* Two separate facts: how the verification went, and what the payer said. */}
                                    <div className="flex flex-col items-start gap-1">
                                        <VerificationStatusBadge
                                            status={row.status}
                                        />
                                        {row.eligibilityStatus && (
                                            <EligibilityBadge
                                                status={row.eligibilityStatus}
                                            />
                                        )}
                                    </div>
                                </td>
                                <td className="border-b border-border px-4 py-3">
                                    <RowActions
                                        row={row}
                                        showHistory={showPatient}
                                    />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <Pagination records={records} countLabel={countLabel} />
        </>
    );
}

function RowActions({
    row,
    showHistory,
}: {
    row: VerificationRow;
    showHistory: boolean;
}) {
    const actions = [
        <Link key="view" href={show(row.id)} className={linkClass}>
            View
            <span className="sr-only"> {row.recordNumber}</span>
        </Link>,
    ];

    if (row.canEdit) {
        actions.push(
            <Link key="edit" href={edit(row.id)} className={linkClass}>
                Edit
                <span className="sr-only"> {row.recordNumber}</span>
            </Link>,
        );
    }

    if (row.canPdf) {
        actions.push(
            <a
                key="pdf"
                href={latestPdf(row.id).url}
                target="_blank"
                rel="noopener"
                className={linkClass}
            >
                PDF
                <span className="sr-only">
                    {' '}
                    of {row.recordNumber} (opens in a new tab)
                </span>
            </a>,
            <button
                key="print"
                type="button"
                onClick={() =>
                    printPdf(latestPdf(row.id, { query: { as: 'print' } }).url)
                }
                className={linkClass}
            >
                Print
                <span className="sr-only"> {row.recordNumber}</span>
            </button>,
        );
    }

    if (showHistory) {
        actions.push(
            <Link
                key="history"
                href={patientHistory(row.patient.id)}
                className={linkClass}
            >
                History
                <span className="sr-only"> of {row.patient.name}</span>
            </Link>,
        );
    }

    return (
        <div className="flex flex-wrap justify-end gap-x-3 gap-y-1 whitespace-nowrap">
            {actions}
        </div>
    );
}

export function Pagination({
    records,
    countLabel,
}: {
    records: Pick<Paginated<unknown>, 'links' | 'total'>;
    countLabel: string;
}) {
    return (
        <nav
            aria-label="Pages"
            className="mt-4 flex flex-wrap items-center gap-1"
        >
            {records.links.length > 3 &&
                records.links.map((link, i) =>
                    link.url ? (
                        <Link
                            key={i}
                            href={link.url}
                            preserveScroll
                            aria-current={link.active ? 'page' : undefined}
                            className={cn(
                                'inline-flex min-h-10 min-w-10 items-center justify-center rounded-lg border px-3 text-sm font-semibold',
                                link.active
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-input bg-card hover:bg-secondary',
                            )}
                            dangerouslySetInnerHTML={{ __html: link.label }}
                        />
                    ) : (
                        <span
                            key={i}
                            className="inline-flex min-h-10 min-w-10 items-center justify-center px-3 text-sm text-muted-foreground"
                            dangerouslySetInnerHTML={{ __html: link.label }}
                        />
                    ),
                )}
            <span className="ml-2 text-sm text-muted-foreground">
                {records.total.toLocaleString('en-US')} {countLabel}
            </span>
        </nav>
    );
}
