import {
    Head,
    Link,
    router,
    useForm,
    usePage,
    usePoll,
} from '@inertiajs/react';
import { Download, Loader2, Play, RotateCw } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { selectClass } from '@/components/verification/result-filters';
import { formatDateTime } from '@/lib/format';
import { formatDate } from '@/lib/verification';
import type * as importRoutes from '@/routes/settings/imports';
import type { Option } from '@/types/verification';

/** The routes of one kind of import (Settings history, or schedules): the same names for each. */
export type ImportRoutes = Pick<
    typeof importRoutes,
    | 'cancel'
    | 'duplicates'
    | 'errors'
    | 'index'
    | 'mapping'
    | 'payers'
    | 'resume'
    | 'sheet'
    | 'start'
>;

type Person = {
    firstName: string | null;
    lastName: string | null;
    dob: string | null;
    practicePatientId: string | null;
};

export type ImportPageProps = {
    import: {
        id: string;
        kind: 'history' | 'schedule';
        fileName: string;
        practice: string;
        formType: string;
        status:
            | 'uploaded'
            | 'checking'
            | 'checked'
            | 'importing'
            | 'completed'
            | 'failed'
            | 'cancelled';
        statusLabel: string;
        problem: string | null;
        sheets: string[];
        sheetName: string | null;
        headers: string[];
        mapping: (string | null)[];
        findings: {
            unknownEmployees: Record<string, number>;
            unknownPayers: Record<string, number>;
        };
        counts: {
            total: number;
            valid: number;
            duplicates: number;
            errors: number;
            imported: number;
            skipped: number;
            /** Schedules: appointments that already had a verification. */
            alreadyRequested: number;
        };
        unresolved: number;
        uploadedBy: string;
        createdAt: string | null;
        finishedAt: string | null;
        rawPurged: boolean;
        stalled: boolean;
    };
    fields: Option[];
    mappingProblems: string[];
    payers: { id: string; name: string }[];
    duplicates: {
        patientKey: string;
        rowNumber: number;
        rows: number;
        person: Person;
        candidates: (Person & {
            id: string;
            verifications: number;
            lastVerification: string | null;
            exact: boolean;
        })[];
    }[];
    errors: { row: number; messages: string[] }[];
    resolutions: Option[];
};

type Props = ImportPageProps & {
    routes: ImportRoutes;
    /** The list this import belongs to, for the back link. */
    backLabel: string;
};

const count = (value: number) => value.toLocaleString('en-US');
const personName = (person: Person) =>
    [person.firstName, person.lastName].filter(Boolean).join(' ') || 'No name';

/**
 * One import, step by step: match the columns, check the rows, decide
 * possible duplicate patients, then import. While rows are being checked or
 * imported the page refreshes itself. Used for both kinds of import: a
 * schedule's rows become Pending verifications.
 */
export function ImportWorkflow(props: Props) {
    const imp = props.import;
    const { routes } = props;
    const busy = imp.status === 'checking' || imp.status === 'importing';
    usePoll(
        3000,
        {
            only: [
                'import',
                'duplicates',
                'errors',
                'mappingProblems',
                'payers',
            ],
        },
        { autoStart: busy },
    );

    return (
        <>
            <Head title={`Import: ${imp.fileName}`} />
            <Link
                href={routes.index()}
                className="mb-3 inline-flex text-sm font-semibold text-[#14625F]"
            >
                ← {props.backLabel}
            </Link>
            <section className="mb-6 rounded-2xl border border-border bg-card p-5">
                <h2 className="text-lg font-bold break-all">{imp.fileName}</h2>
                <p className="text-sm text-muted-foreground">
                    {imp.kind === 'schedule' ? 'Appointment schedule · ' : ''}
                    {imp.practice} ·{' '}
                    {imp.formType === 'full' ? 'Full form' : 'Short form'}
                    {imp.sheetName ? ` · sheet “${imp.sheetName}”` : ''} ·
                    uploaded by {imp.uploadedBy},{' '}
                    {formatDateTime(imp.createdAt)}
                </p>
                <p className="mt-2 inline-flex rounded-md bg-secondary px-2 py-0.5 text-sm font-semibold">
                    {imp.statusLabel}
                </p>
                {imp.rawPurged && (
                    <p className="mt-2 text-sm text-muted-foreground">
                        The file and its raw rows have been deleted (30 days
                        after the import finished).
                    </p>
                )}
            </section>

            {imp.status === 'failed' && (
                <section className="mb-6 rounded-2xl border border-red-300 bg-red-50 p-5">
                    <p className="font-semibold">This import stopped.</p>
                    <p className="text-sm">
                        {imp.problem ??
                            'Something went wrong while reading the rows.'}
                    </p>
                    <Button
                        className="mt-3"
                        variant="outline"
                        onClick={() => router.post(routes.cancel(imp.id).url)}
                    >
                        Cancel this import
                    </Button>
                </section>
            )}

            {imp.status === 'uploaded' &&
                imp.sheetName === null &&
                imp.sheets.length > 1 && <ChooseSheet {...props} />}

            {(imp.status === 'uploaded' || imp.status === 'checked') &&
                imp.headers.length > 0 && <MatchColumns {...props} />}

            {imp.status === 'checking' && (
                <section
                    className="mb-6 flex items-center gap-3 rounded-2xl border border-border bg-card p-5"
                    role="status"
                >
                    <Loader2
                        className="size-5 animate-spin text-[#14625F]"
                        aria-hidden="true"
                    />
                    <p>
                        Checking every row. This page updates by itself; on the
                        live server it can take a minute to start.
                    </p>
                </section>
            )}

            {imp.status === 'checked' && <Summary {...props} />}

            {(imp.status === 'importing' || imp.status === 'completed') && (
                <Progress {...props} />
            )}

            {props.errors.length > 0 && <Errors {...props} />}
        </>
    );
}

function ChooseSheet({ import: imp, routes }: Props) {
    const form = useForm({ sheet: imp.sheets[0] ?? '' });

    return (
        <form
            className="mb-6 flex flex-wrap items-end gap-3 rounded-2xl border border-border bg-card p-5"
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(routes.sheet(imp.id));
            }}
        >
            <div className="grid gap-1.5">
                <label htmlFor="sheet" className="text-sm font-medium">
                    This workbook has {imp.sheets.length} sheets. Which one
                    holds the{' '}
                    {imp.kind === 'schedule' ? 'appointments' : 'verifications'}
                    ?
                </label>
                <select
                    id="sheet"
                    className={selectClass}
                    value={form.data.sheet}
                    onChange={(e) => form.setData('sheet', e.target.value)}
                >
                    {imp.sheets.map((name) => (
                        <option key={name} value={name}>
                            {name}
                        </option>
                    ))}
                </select>
            </div>
            <Button type="submit" disabled={form.processing}>
                Use this sheet
            </Button>
        </form>
    );
}

function MatchColumns({ import: imp, fields, mappingProblems, routes }: Props) {
    const form = useForm<{ mapping: (string | null)[] }>({
        mapping: imp.mapping.length ? imp.mapping : imp.headers.map(() => null),
    });
    const [open, setOpen] = useState(imp.status === 'uploaded');
    const problems = (form.errors as Record<string, string>)['mapping']
        ? [(form.errors as Record<string, string>)['mapping']]
        : mappingProblems;

    if (!open) {
        return (
            <p className="mb-4 text-sm">
                <button
                    type="button"
                    onClick={() => setOpen(true)}
                    className="font-semibold text-[#14625F] underline-offset-2 hover:underline"
                >
                    Change how the columns are matched
                </button>{' '}
                <span className="text-muted-foreground">
                    (checks every row again and clears duplicate decisions)
                </span>
            </p>
        );
    }

    return (
        <form
            className="mb-6 rounded-2xl border border-border bg-card p-5"
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(routes.mapping(imp.id), { preserveScroll: true });
            }}
        >
            <h3 className="text-base font-bold">Match the columns</h3>
            <p className="mb-3 text-sm text-muted-foreground">
                Each column of the sheet, and the app field it fills.
                Suggestions come from the column names; check each one. Columns
                set to &ldquo;Don&rsquo;t import&rdquo; are left out.
            </p>
            <div className="overflow-x-auto">
                <table className="w-full min-w-[560px] text-sm">
                    <thead>
                        <tr className="text-left text-xs font-bold tracking-wide text-muted-foreground uppercase">
                            <th
                                scope="col"
                                className="border-b border-border py-2 pr-3"
                            >
                                Column in the sheet
                            </th>
                            <th
                                scope="col"
                                className="border-b border-border py-2"
                            >
                                App field
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {imp.headers.map((header, i) => (
                            <tr key={i}>
                                <th
                                    scope="row"
                                    className="border-b border-border py-2 pr-3 text-left font-semibold"
                                >
                                    <label htmlFor={`col-${i}`}>
                                        {header || `Column ${i + 1} (no name)`}
                                    </label>
                                </th>
                                <td className="border-b border-border py-2">
                                    <select
                                        id={`col-${i}`}
                                        className={`${selectClass} max-w-sm`}
                                        value={form.data.mapping[i] ?? ''}
                                        onChange={(e) => {
                                            const next = [...form.data.mapping];
                                            next[i] =
                                                e.target.value === ''
                                                    ? null
                                                    : e.target.value;
                                            form.setData('mapping', next);
                                        }}
                                    >
                                        <option value="">
                                            Don&rsquo;t import
                                        </option>
                                        {fields.map((field) => (
                                            <option
                                                key={field.value}
                                                value={field.value}
                                            >
                                                {field.label}
                                            </option>
                                        ))}
                                    </select>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {problems.length > 0 && (
                <ul className="mt-3 list-disc space-y-1 pl-5 text-sm text-red-700">
                    {problems.map((problem) => (
                        <li key={problem}>{problem}</li>
                    ))}
                </ul>
            )}
            <Button type="submit" className="mt-4" disabled={form.processing}>
                Check the rows
            </Button>
        </form>
    );
}

function Summary(props: Props) {
    const imp = props.import;
    const { routes } = props;
    const schedule = imp.kind === 'schedule';
    const pageErrors = usePage().props.errors as Record<string, string>;
    const payerNames = Object.keys(imp.findings.unknownPayers);
    const employeeNames = Object.keys(imp.findings.unknownEmployees);
    const ready = imp.counts.valid + imp.counts.duplicates;

    return (
        <>
            <section
                className="mb-6 grid grid-cols-2 gap-4 md:grid-cols-4"
                aria-label="What the check found"
            >
                {[
                    [
                        schedule ? 'Appointments ready' : 'Ready to import',
                        imp.counts.valid,
                    ],
                    ['Possible duplicate patients', imp.counts.duplicates],
                    ['Rows with errors (skipped)', imp.counts.errors],
                    ['Left out by decision', imp.counts.skipped],
                ].map(([label, value]) => (
                    <div
                        key={label}
                        className="rounded-2xl border border-border bg-card p-4"
                    >
                        <p className="text-sm text-muted-foreground">{label}</p>
                        <p className="text-2xl font-extrabold">
                            {count(value as number)}
                        </p>
                    </div>
                ))}
            </section>

            {payerNames.length > 0 && (
                <UnknownPayers {...props} names={payerNames} />
            )}

            {employeeNames.length > 0 && (
                <section className="mb-6 rounded-2xl border border-border bg-card p-5">
                    <h3 className="text-base font-bold">Employees not found</h3>
                    <p className="mb-2 text-sm text-muted-foreground">
                        These names don&rsquo;t match a staff account, so their
                        rows will be imported with no employee. To credit them,
                        add the staff account (Employees page) and check the
                        rows again.
                    </p>
                    <ul className="text-sm">
                        {employeeNames.map((name) => (
                            <li key={name}>
                                {name} ({imp.findings.unknownEmployees[name]}{' '}
                                row
                                {imp.findings.unknownEmployees[name] === 1
                                    ? ''
                                    : 's'}
                                )
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {imp.unresolved > 0 && <Duplicates {...props} />}

            <section className="mb-6 flex flex-wrap items-center gap-3 rounded-2xl border border-border bg-card p-5">
                <Button
                    onClick={() =>
                        router.post(
                            routes.start(imp.id).url,
                            {},
                            { preserveScroll: true },
                        )
                    }
                    disabled={imp.unresolved > 0 || ready === 0}
                >
                    <Play className="size-4" aria-hidden="true" />
                    {schedule
                        ? `Create ${count(ready)} pending verification${ready === 1 ? '' : 's'}`
                        : `Import ${count(ready)} verification${ready === 1 ? '' : 's'}`}
                </Button>
                <Button
                    variant="outline"
                    onClick={() => router.post(routes.cancel(imp.id).url)}
                >
                    Cancel this import
                </Button>
                <InputError message={pageErrors.start} className="w-full" />
                <p className="text-sm text-muted-foreground">
                    {imp.unresolved > 0
                        ? `Decide the ${imp.unresolved} possible duplicate patient${imp.unresolved === 1 ? '' : 's'} first.`
                        : schedule
                          ? 'Rows with errors are skipped. Appointments that already have a verification for that date are left out. The new ones are unassigned on the worklist.'
                          : 'Rows with errors are skipped and stay in the error report.'}
                </p>
            </section>
        </>
    );
}

function UnknownPayers({
    import: imp,
    payers,
    names,
    routes,
}: Props & { names: string[] }) {
    const form = useForm<{
        payers: { name: string; insurance_company_id: string }[];
    }>({
        payers: names.map((name) => ({ name, insurance_company_id: '' })),
    });

    return (
        <form
            className="mb-6 rounded-2xl border border-amber-300 bg-amber-50 p-5"
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(routes.payers(imp.id), { preserveScroll: true });
            }}
        >
            <h3 className="text-base font-bold">
                Insurance companies not found
            </h3>
            <p className="mb-3 text-sm">
                Match each name to an insurance company. It&rsquo;s saved as
                another name for that company, so later imports recognise it
                too. Unmatched names stay errors.
            </p>
            <div className="space-y-2">
                {form.data.payers.map((payer, i) => (
                    <div
                        key={payer.name}
                        className="grid items-center gap-2 sm:grid-cols-[1fr_minmax(0,320px)]"
                    >
                        <label
                            htmlFor={`payer-${i}`}
                            className="text-sm font-semibold"
                        >
                            {payer.name}{' '}
                            <span className="font-normal text-muted-foreground">
                                ({imp.findings.unknownPayers[payer.name]} row
                                {imp.findings.unknownPayers[payer.name] === 1
                                    ? ''
                                    : 's'}
                                )
                            </span>
                        </label>
                        <select
                            id={`payer-${i}`}
                            className={selectClass}
                            value={payer.insurance_company_id}
                            onChange={(e) => {
                                const next = [...form.data.payers];
                                next[i] = {
                                    ...payer,
                                    insurance_company_id: e.target.value,
                                };
                                form.setData('payers', next);
                            }}
                        >
                            <option value="">Leave unmatched</option>
                            {payers.map((company) => (
                                <option key={company.id} value={company.id}>
                                    {company.name}
                                </option>
                            ))}
                        </select>
                    </div>
                ))}
            </div>
            <Button type="submit" className="mt-4" disabled={form.processing}>
                Save and check the rows again
            </Button>
        </form>
    );
}

function Duplicates({ import: imp, duplicates, routes }: Props) {
    const decide = (data: Record<string, string | null>) =>
        router.put(routes.duplicates(imp.id).url, data, {
            preserveScroll: true,
        });

    return (
        <section className="mb-6 rounded-2xl border border-border bg-card p-5">
            <h3 className="text-base font-bold">
                Possible duplicate patients ({imp.unresolved})
            </h3>
            <p className="mb-3 text-sm text-muted-foreground">
                These rows may be patients already in {imp.practice}. Nothing is
                merged without your decision: use the existing patient, keep the
                row&rsquo;s person as a new patient, or leave the rows out. One
                decision covers every row for that person.
            </p>
            <div className="mb-4 flex flex-wrap gap-2">
                <Button
                    variant="outline"
                    onClick={() => decide({ action: 'link_exact' })}
                >
                    Use the existing patient for every exact match
                </Button>
                <Button
                    variant="outline"
                    onClick={() => decide({ action: 'create_remaining' })}
                >
                    Keep every remaining one as a new patient
                </Button>
            </div>
            <p className="mb-4 text-xs text-muted-foreground">
                An exact match has the same first and last name, date of birth
                and patient ID.
            </p>
            <ul className="space-y-4">
                {duplicates.map((item) => (
                    <li
                        key={item.patientKey}
                        className="rounded-xl border border-border p-4"
                    >
                        <p className="text-sm text-muted-foreground">
                            Row {item.rowNumber}
                            {item.rows > 1
                                ? ` and ${item.rows - 1} more row${item.rows - 1 === 1 ? '' : 's'}`
                                : ''}{' '}
                            in the sheet
                        </p>
                        <p className="font-semibold">
                            {personName(item.person)} · born{' '}
                            {formatDate(item.person.dob) ?? 'not given'}
                            {item.person.practicePatientId
                                ? ` · ID ${item.person.practicePatientId}`
                                : ''}
                        </p>
                        <p className="mt-3 mb-1 text-sm font-semibold">
                            May be:
                        </p>
                        <ul className="space-y-2">
                            {item.candidates.map((candidate) => (
                                <li
                                    key={candidate.id}
                                    className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-secondary/60 px-3 py-2 text-sm"
                                >
                                    <span>
                                        <strong>{personName(candidate)}</strong>{' '}
                                        · born{' '}
                                        {formatDate(candidate.dob) ??
                                            'not given'}
                                        {candidate.practicePatientId
                                            ? ` · ID ${candidate.practicePatientId}`
                                            : ''}{' '}
                                        · {candidate.verifications} verification
                                        {candidate.verifications === 1
                                            ? ''
                                            : 's'}
                                        {candidate.lastVerification
                                            ? `, last ${formatDate(candidate.lastVerification)}`
                                            : ''}
                                        {candidate.exact && (
                                            <span className="ml-2 rounded bg-card px-1.5 py-0.5 text-xs font-semibold">
                                                Exact match
                                            </span>
                                        )}
                                    </span>
                                    <Button
                                        size="sm"
                                        onClick={() =>
                                            decide({
                                                action: 'one',
                                                patient_key: item.patientKey,
                                                resolution: 'link_existing',
                                                patient_id: candidate.id,
                                            })
                                        }
                                    >
                                        Use this patient
                                    </Button>
                                </li>
                            ))}
                        </ul>
                        <div className="mt-3 flex flex-wrap gap-2">
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    decide({
                                        action: 'one',
                                        patient_key: item.patientKey,
                                        resolution: 'create_new',
                                    })
                                }
                            >
                                Keep as a new patient
                            </Button>
                            <Button
                                size="sm"
                                variant="ghost"
                                onClick={() =>
                                    decide({
                                        action: 'one',
                                        patient_key: item.patientKey,
                                        resolution: 'skip',
                                    })
                                }
                            >
                                Leave these rows out
                            </Button>
                        </div>
                    </li>
                ))}
            </ul>
            {imp.unresolved > duplicates.length && (
                <p className="mt-3 text-sm text-muted-foreground">
                    Showing {duplicates.length} of {imp.unresolved}; the rest
                    appear as you decide.
                </p>
            )}
        </section>
    );
}

function Progress({ import: imp, routes }: Props) {
    const total =
        imp.counts.imported + imp.counts.valid + imp.counts.duplicates;
    const done = imp.counts.imported;
    const percent = total === 0 ? 100 : Math.round((done / total) * 100);

    return (
        <section
            className="mb-6 rounded-2xl border border-border bg-card p-5"
            role="status"
        >
            <h3 className="text-base font-bold">
                {imp.status === 'completed' ? 'Import finished' : 'Importing'}
            </h3>
            <div
                className="mt-3 h-3 w-full rounded-full bg-secondary"
                aria-hidden="true"
            >
                <div
                    className="h-3 rounded-full bg-[#14625F]"
                    style={{ width: `${percent}%` }}
                />
            </div>
            <p className="mt-2 text-sm">
                {count(done)} of {count(total)} imported ({percent}%).{' '}
                {count(imp.counts.errors)} rows with errors and{' '}
                {count(imp.counts.skipped)} left out.
                {imp.kind === 'schedule' &&
                    ` ${count(imp.counts.alreadyRequested)} already had a verification for that date.`}
                {imp.finishedAt &&
                    ` Finished ${formatDateTime(imp.finishedAt)}.`}
            </p>
            {imp.status === 'importing' && imp.stalled && (
                <div className="mt-3">
                    <p className="text-sm">
                        This import hasn&rsquo;t moved for a few minutes.
                        Resuming carries on where it stopped; rows already
                        imported aren&rsquo;t imported again.
                    </p>
                    <Button
                        className="mt-2"
                        variant="outline"
                        onClick={() =>
                            router.post(
                                routes.resume(imp.id).url,
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        <RotateCw className="size-4" aria-hidden="true" />
                        Resume the import
                    </Button>
                </div>
            )}
        </section>
    );
}

function Errors({ import: imp, errors, routes }: Props) {
    return (
        <section className="mb-6 rounded-2xl border border-border bg-card p-5">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h3 className="text-base font-bold">
                    Rows with errors ({count(imp.counts.errors)})
                </h3>
                <a
                    href={routes.errors(imp.id).url}
                    className="inline-flex items-center gap-1.5 text-sm font-semibold text-[#14625F] underline-offset-2 hover:underline"
                >
                    <Download className="size-4" aria-hidden="true" />
                    Download the error report (CSV)
                </a>
            </div>
            <ul className="space-y-1 text-sm">
                {errors.map((error) => (
                    <li key={error.row}>
                        <strong>Row {error.row}:</strong>{' '}
                        {error.messages.join(' ')}
                    </li>
                ))}
            </ul>
            {imp.counts.errors > errors.length && (
                <p className="mt-2 text-sm text-muted-foreground">
                    The first {errors.length} are shown; the report lists every
                    one.
                </p>
            )}
        </section>
    );
}
