import { Head, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    filterQuery,
    ResultFilterFields,
    selectClass,
} from '@/components/verification/result-filters';
import type { FilterValues } from '@/components/verification/result-filters';
import { VerificationResults } from '@/components/verification/verification-results';
import { search } from '@/routes';
import type {
    Option,
    Paginated,
    PracticeOption,
    ResultFilters,
    SearchFieldOption,
    VerificationOptions,
    VerificationRow,
} from '@/types/verification';

type Props = {
    results: Paginated<VerificationRow> | null;
    searchError: string | null;
    filters: ResultFilters & { field: string; q: string | null };
    fields: SearchFieldOption[];
    practices: PracticeOption[];
    employees: Option[];
    options: VerificationOptions;
};

/**
 * The universal search: choose what to search in, type the term, and
 * narrow with filters. Results list each verification with the patient's
 * date of birth and ID, so patients who share a name stay separate.
 */
export default function SearchIndex({
    results,
    searchError,
    filters,
    fields,
    practices,
    employees,
    options,
}: Props) {
    const [values, setValues] = useState<
        FilterValues & { field: string; q: string }
    >({
        field: filters.field,
        q: filters.q ?? '',
        practice: filters.practice ?? '',
        status: filters.status ?? '',
        form: filters.form ?? '',
        employee: filters.employee ?? '',
        from: filters.from ?? '',
        to: filters.to ?? '',
        order: `${filters.sort}:${filters.direction}`,
    });

    const field =
        fields.find((option) => option.value === values.field) ?? fields[0];

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        router.get(search().url, filterQuery(values), {
            preserveScroll: true,
            preserveState: true,
        });
    };

    const chooseField = (value: string) => {
        const next = fields.find((option) => option.value === value);
        // A typed name isn't a date (and the other way round), so start afresh.
        const keepTerm = next?.isDate === field.isDate;
        setValues({ ...values, field: value, q: keepTerm ? values.q : '' });
    };

    return (
        <>
            <Head title="Patient search" />
            <PageHeader
                title="Patient search"
                description="Find verifications by patient, subscriber, insurance or verification details. Only the practices you can see are searched."
            />

            <form
                onSubmit={submit}
                role="search"
                className="mb-6 space-y-4 rounded-2xl border border-border bg-card p-4 md:p-5"
            >
                <div className="grid items-start gap-3 md:grid-cols-[minmax(0,220px)_minmax(0,1fr)_auto]">
                    <div className="grid gap-1.5">
                        <Label htmlFor="search-field">Search in</Label>
                        <select
                            id="search-field"
                            className={selectClass}
                            value={values.field}
                            onChange={(e) => chooseField(e.target.value)}
                        >
                            {fields.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="search-q">{field.label}</Label>
                        <Input
                            id="search-q"
                            type={field.isDate ? 'date' : 'search'}
                            value={values.q}
                            required
                            maxLength={100}
                            autoComplete="off"
                            aria-invalid={searchError ? true : undefined}
                            aria-describedby="search-q-hint"
                            onChange={(e) =>
                                setValues({ ...values, q: e.target.value })
                            }
                            className="h-11"
                        />
                        <p
                            id="search-q-hint"
                            className="text-sm text-muted-foreground"
                        >
                            {searchError ? (
                                <InputError
                                    message={searchError}
                                    className="inline"
                                />
                            ) : (
                                field.hint
                            )}
                        </p>
                    </div>
                    <Button type="submit" className="h-11 md:mt-[1.6rem]">
                        <Search className="size-4" aria-hidden="true" />
                        Search
                    </Button>
                </div>

                <fieldset className="grid grid-cols-[repeat(auto-fit,minmax(min(180px,100%),1fr))] items-end gap-3 border-t border-border pt-4">
                    <legend className="sr-only">Narrow the results</legend>
                    <ResultFilterFields
                        idPrefix="search"
                        values={values}
                        onChange={(changes) =>
                            setValues({ ...values, ...changes })
                        }
                        practices={practices}
                        employees={employees}
                        options={options}
                    />
                </fieldset>
            </form>

            {results === null ? (
                <div className="rounded-2xl border border-dashed border-border bg-card px-6 py-10 text-center">
                    <p className="font-semibold">
                        Choose what to search in, type what you're looking for,
                        and press Search.
                    </p>
                    <p className="mx-auto mt-2 max-w-2xl text-sm text-muted-foreground">
                        You can search by{' '}
                        {fields
                            .map(
                                // "Patient ID" → "patient ID": only the first letter.
                                (option) =>
                                    option.label.charAt(0).toLowerCase() +
                                    option.label.slice(1),
                            )
                            .join(', ')}
                        . Patients who share a name are listed separately, with
                        their date of birth and patient ID.
                    </p>
                </div>
            ) : (
                <VerificationResults
                    records={results}
                    emptyMessage="No verifications match. Check the spelling, or try searching in another field."
                    countLabel={
                        results.total === 1 ? 'verification' : 'verifications'
                    }
                />
            )}
        </>
    );
}
