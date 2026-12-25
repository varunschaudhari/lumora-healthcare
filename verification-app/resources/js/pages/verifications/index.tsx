import { Head, Link, router } from '@inertiajs/react';
import { FilePlus2 } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    filterQuery,
    ResultFilterFields,
} from '@/components/verification/result-filters';
import type { FilterValues } from '@/components/verification/result-filters';
import { VerificationResults } from '@/components/verification/verification-results';
import { cn } from '@/lib/utils';
import { create, index } from '@/routes/verifications';
import type {
    Option,
    Paginated,
    PracticeOption,
    ResultFilters,
    VerificationOptions,
    VerificationRow,
} from '@/types/verification';

type Props = {
    records: Paginated<VerificationRow>;
    searchError: string | null;
    filters: ResultFilters & { q: string | null };
    practices: PracticeOption[];
    employees: Option[];
    options: VerificationOptions;
};

export default function VerificationsIndex({
    records,
    searchError,
    filters,
    practices,
    employees,
    options,
}: Props) {
    const [values, setValues] = useState<FilterValues & { q: string }>({
        q: filters.q ?? '',
        practice: filters.practice ?? '',
        status: filters.status ?? '',
        form: filters.form ?? '',
        employee: filters.employee ?? '',
        from: filters.from ?? '',
        to: filters.to ?? '',
        order: `${filters.sort}:${filters.direction}`,
    });

    const visit = (changes: Partial<typeof values> = {}) => {
        const next = { ...values, ...changes };
        setValues(next);
        router.get(index().url, filterQuery(next), {
            preserveScroll: true,
            preserveState: true,
        });
    };

    const tabs = [{ value: '', label: 'All' }, ...options.statuses];

    return (
        <>
            <Head title="All verifications" />
            <PageHeader
                title="All verifications"
                description="Status is how the verification went; eligibility is what the payer said."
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
                    visit();
                }}
                className="mb-4 grid grid-cols-[repeat(auto-fit,minmax(min(190px,100%),1fr))] items-end gap-3 rounded-2xl border border-border bg-card p-4"
            >
                <div className="grid gap-1.5">
                    <Label htmlFor="list-q">Verification ID or patient</Label>
                    <Input
                        id="list-q"
                        value={values.q}
                        placeholder="VER-2026-… or a name"
                        aria-invalid={searchError ? true : undefined}
                        aria-describedby={
                            searchError ? 'list-q-error' : undefined
                        }
                        onChange={(e) =>
                            setValues({ ...values, q: e.target.value })
                        }
                        className="h-11"
                    />
                </div>
                <ResultFilterFields
                    idPrefix="list"
                    values={values}
                    onChange={(changes) => setValues({ ...values, ...changes })}
                    practices={practices}
                    employees={employees}
                    options={options}
                    showStatus={false}
                />
                <Button type="submit" className="h-11">
                    Apply filters
                </Button>
                {searchError && (
                    <InputError
                        id="list-q-error"
                        message={searchError}
                        className="col-span-full"
                    />
                )}
            </form>

            <nav
                aria-label="Filter by status"
                className="mb-4 flex flex-wrap gap-2"
            >
                {tabs.map((tab) => {
                    const active = values.status === tab.value;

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

            <VerificationResults
                records={records}
                emptyMessage="No verifications match these filters."
            />
        </>
    );
}
