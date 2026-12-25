import { Head, Link, router } from '@inertiajs/react';
import { FilePlus2 } from 'lucide-react';
import { useState } from 'react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    EligibilityBadge,
    FormTypeBadge,
    VerificationStatusBadge,
} from '@/components/verification/verification-badges';
import { cn } from '@/lib/utils';
import { formatDate } from '@/lib/verification';
import { create, edit, index, show } from '@/routes/verifications';
import { latest as latestPdf } from '@/routes/verifications/pdf';
import type { PracticeOption, VerificationOptions } from '@/types/verification';

type Row = {
    id: string;
    recordNumber: string;
    practice: string;
    patient: string;
    insuranceCompany: string | null;
    formType: string;
    status: string;
    eligibilityStatus: string | null;
    verificationDate: string | null;
    verifiedBy: string | null;
    updatedAt: string | null;
    canEdit: boolean;
    canPdf: boolean;
};

type Props = {
    records: {
        data: Row[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    filters: {
        practice: string | null;
        status: string | null;
        form: string | null;
        q: string | null;
    };
    practices: PracticeOption[];
    options: VerificationOptions;
};

const selectClass =
    'h-11 w-full rounded-md border border-input bg-card px-3 text-sm shadow-xs';

export default function VerificationsIndex({
    records,
    filters,
    practices,
    options,
}: Props) {
    const [values, setValues] = useState({
        q: filters.q ?? '',
        practice: filters.practice ?? '',
        form: filters.form ?? '',
    });

    const visit = (changes: Partial<Props['filters']>) =>
        router.get(
            index().url,
            Object.fromEntries(
                Object.entries({
                    ...filters,
                    ...values,
                    ...changes,
                }).filter(([, value]) => value !== null && value !== ''),
            ),
            { preserveScroll: true, preserveState: true },
        );

    const tabs = [{ value: '', label: 'All' }, ...options.statuses];

    return (
        <>
            <Head title="All verifications" />
            <PageHeader
                title="All verifications"
                description="Newest first. Status is how the verification went; eligibility is what the payer said."
                actions={
                    <Button asChild>
                        <Link href={create()}>
                            <FilePlus2 className="size-4" aria-hidden="true" />
                            New verification
                        </Link>
                    </Button>
                }
            />

            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    visit({});
                }}
                className="mb-4 grid grid-cols-[repeat(auto-fit,minmax(180px,1fr))] items-end gap-3 rounded-2xl border border-border bg-card p-4"
            >
                <div className="grid gap-1.5">
                    <Label htmlFor="filter-q">Record number or patient</Label>
                    <Input
                        id="filter-q"
                        value={values.q}
                        placeholder="VER-2026-… or a name"
                        onChange={(e) =>
                            setValues({ ...values, q: e.target.value })
                        }
                        className="h-11"
                    />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="filter-practice">Practice</Label>
                    <select
                        id="filter-practice"
                        className={selectClass}
                        value={values.practice}
                        onChange={(e) =>
                            setValues({ ...values, practice: e.target.value })
                        }
                    >
                        <option value="">All practices</option>
                        {practices.map((practice) => (
                            <option key={practice.id} value={practice.id}>
                                {practice.name}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="filter-form">Form</Label>
                    <select
                        id="filter-form"
                        className={selectClass}
                        value={values.form}
                        onChange={(e) =>
                            setValues({ ...values, form: e.target.value })
                        }
                    >
                        <option value="">Both forms</option>
                        {options.formTypes.map((type) => (
                            <option key={type.value} value={type.value}>
                                {type.label}
                            </option>
                        ))}
                    </select>
                </div>
                <Button type="submit" className="h-11">
                    Apply filters
                </Button>
            </form>

            <nav
                aria-label="Filter by status"
                className="mb-4 flex flex-wrap gap-2"
            >
                {tabs.map((tab) => {
                    const active = (filters.status ?? '') === tab.value;

                    return (
                        <button
                            key={tab.value}
                            type="button"
                            aria-pressed={active}
                            onClick={() => visit({ status: tab.value })}
                            className={cn(
                                'inline-flex min-h-10 items-center rounded-lg border px-4 text-sm font-semibold transition-colors',
                                active
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-input bg-card hover:bg-secondary',
                            )}
                        >
                            {tab.label}
                        </button>
                    );
                })}
            </nav>

            <div className="overflow-x-auto rounded-2xl border border-border bg-card">
                <table className="w-full min-w-[980px] border-separate border-spacing-0 text-sm">
                    <thead>
                        <tr className="bg-[#F8FAF9] text-left text-xs font-bold tracking-wide text-muted-foreground uppercase">
                            {[
                                'Record',
                                'Patient',
                                'Practice',
                                'Insurance company',
                                'Verified',
                                'Status',
                                'Eligibility',
                                '',
                            ].map((heading, i) => (
                                <th
                                    key={i}
                                    scope="col"
                                    className="border-b border-border px-4 py-3"
                                >
                                    {heading === '' ? (
                                        <span className="sr-only">Actions</span>
                                    ) : (
                                        heading
                                    )}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {records.data.length === 0 && (
                            <tr>
                                <td
                                    colSpan={8}
                                    className="px-4 py-10 text-center text-muted-foreground"
                                >
                                    No verifications match these filters.
                                </td>
                            </tr>
                        )}
                        {records.data.map((row) => (
                            <tr key={row.id} className="align-top">
                                <td className="border-b border-border px-4 py-3">
                                    <Link
                                        href={show(row.id)}
                                        className="font-semibold whitespace-nowrap text-[#14625F] underline-offset-2 hover:underline"
                                    >
                                        {row.recordNumber}
                                    </Link>
                                    <div className="mt-1">
                                        <FormTypeBadge
                                            formType={row.formType}
                                        />
                                    </div>
                                </td>
                                <td className="border-b border-border px-4 py-3 font-semibold">
                                    {row.patient}
                                </td>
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
                                </td>
                                <td className="border-b border-border px-4 py-3">
                                    <VerificationStatusBadge
                                        status={row.status}
                                    />
                                </td>
                                <td className="border-b border-border px-4 py-3">
                                    <EligibilityBadge
                                        status={row.eligibilityStatus}
                                    />
                                </td>
                                <td className="border-b border-border px-4 py-3 text-right whitespace-nowrap">
                                    <Link
                                        href={show(row.id)}
                                        className="font-semibold text-[#14625F] underline-offset-2 hover:underline"
                                    >
                                        View
                                    </Link>
                                    {row.canEdit && (
                                        <>
                                            {' · '}
                                            <Link
                                                href={edit(row.id)}
                                                className="font-semibold text-[#14625F] underline-offset-2 hover:underline"
                                            >
                                                Edit
                                            </Link>
                                        </>
                                    )}
                                    {row.canPdf && (
                                        <>
                                            {' · '}
                                            <a
                                                href={latestPdf(row.id).url}
                                                target="_blank"
                                                rel="noopener"
                                                className="font-semibold text-[#14625F] underline-offset-2 hover:underline"
                                            >
                                                PDF
                                                <span className="sr-only">
                                                    {' '}
                                                    of {row.recordNumber} (opens
                                                    in a new tab)
                                                </span>
                                            </a>
                                        </>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            {records.links.length > 3 && (
                <nav
                    aria-label="Pages"
                    className="mt-4 flex flex-wrap items-center gap-1"
                >
                    {records.links.map((link, i) =>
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
                        {records.total.toLocaleString('en-US')} verifications
                    </span>
                </nav>
            )}
        </>
    );
}
