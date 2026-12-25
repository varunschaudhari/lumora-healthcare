import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { AlertCircle, ArrowLeft, Link2Off, Plus, Trash2 } from 'lucide-react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { InsuranceCompanyPicker } from '@/components/verification/insurance-company-picker';
import { PatientMatches } from '@/components/verification/patient-matches';
import { SegmentedChoice } from '@/components/verification/segmented-choice';
import { cn } from '@/lib/utils';
import { formatDate } from '@/lib/verification';
import { index, show, store, update } from '@/routes/verifications';
import type {
    FrequencyLimitRow,
    InsuranceCompanyOption,
    Option,
    PatientMatch,
    PracticeOption,
    VerificationFields,
    VerificationOptions,
} from '@/types/verification';

type Props = {
    verification: VerificationFields;
    practices: PracticeOption[];
    insuranceCompanies: InsuranceCompanyOption[];
    options: VerificationOptions;
    today: string;
    /** Suggested for "Retry on" when the insurance company was unavailable. */
    nextWorkingDay: string;
    record: {
        id: string;
        recordNumber: string;
        status: string;
        requiresReason: boolean;
    } | null;
    previous: {
        id: string;
        recordNumber: string;
        verificationDate: string | null;
        /** Started from a failed verification: a retry of the same request. */
        isRetry?: boolean;
        attempt?: number;
    } | null;
};

type FormData = VerificationFields & {
    edit_reason: string | null;
    create_new_patient: boolean;
};

type TextKey = {
    [K in keyof FormData]: FormData[K] extends string | null ? K : never;
}[keyof FormData];

const fullTextFields: [TextKey, string][] = [
    ['replacement_limitations', 'Replacement limitations'],
    ['downgrade_provisions', 'Downgrade provisions'],
    ['alternate_benefits', 'Alternate benefits'],
    ['age_limitations', 'Age limitations'],
    ['exclusions', 'Exclusions'],
    ['coordination_of_benefits', 'Coordination of benefits'],
    ['out_of_network_benefits', 'Out-of-network benefits'],
    ['claim_submission_address', 'Claim submission address'],
    ['payer_contact_details', 'Payer contact details'],
];

const benefitColumns = [
    ['coverage_percent', 'Coverage %', 'w-24'],
    ['coverage_text', 'Or as stated', 'w-36'],
    ['waiting_period', 'Waiting period', 'w-36'],
    ['frequency_limits', 'Frequency', 'w-40'],
    ['remaining_benefits', 'Remaining', 'w-32'],
    ['restrictions', 'Restrictions', 'w-48'],
    ['notes', 'Notes', 'w-48'],
] as const;

function Section({
    title,
    description,
    children,
    id,
}: {
    title: string;
    description?: ReactNode;
    children: ReactNode;
    id?: string;
}) {
    return (
        <section
            id={id}
            aria-labelledby={id ? `${id}-title` : undefined}
            className="rounded-2xl border border-border bg-card p-5 md:p-6"
        >
            <h2
                id={id ? `${id}-title` : undefined}
                className="text-lg font-bold"
            >
                {title}
            </h2>
            {description && (
                <p className="mt-1 text-sm text-muted-foreground">
                    {description}
                </p>
            )}
            <div className="mt-5">{children}</div>
        </section>
    );
}

const grid = 'grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-5';

export default function VerificationForm({
    verification,
    practices,
    insuranceCompanies,
    options,
    today,
    nextWorkingDay,
    record,
    previous,
}: Props) {
    const { auth } = usePage().props;
    const editing = record !== null;

    const form = useForm<FormData>({
        ...verification,
        edit_reason: null,
        create_new_patient: false,
    });
    const data = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const isFull = data.form_type === 'full';
    const isSelf = data.relationship_to_subscriber === 'self';

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.submit(record ? update(record.id) : store(), {
            preserveScroll: (page) => Object.keys(page.props.errors).length > 0,
            onError: () => window.scrollTo({ top: 0, behavior: 'smooth' }),
        });
    };

    const set = <K extends keyof FormData>(key: K, value: FormData[K]) =>
        form.setData((current) => ({ ...current, [key]: value }));

    const text = (
        name: TextKey,
        label: string,
        props: React.InputHTMLAttributes<HTMLInputElement> = {},
        hint?: string,
    ) => (
        <div className="grid content-start gap-1.5">
            <Label htmlFor={name}>{label}</Label>
            <Input
                id={name}
                value={(data[name] as string | null) ?? ''}
                onChange={(e) => set(name, e.target.value)}
                aria-invalid={errors[name] ? true : undefined}
                className="h-11"
                {...props}
            />
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            <InputError message={errors[name]} />
        </div>
    );

    const date = (
        name: TextKey,
        label: string,
        max: string | undefined = today,
    ) => text(name, label, { type: 'date', max });

    const money = (name: TextKey, label: string) => (
        <div className="grid content-start gap-1.5">
            <Label htmlFor={name}>{label}</Label>
            <div className="relative">
                <span
                    className="pointer-events-none absolute top-2.5 left-3 text-muted-foreground"
                    aria-hidden="true"
                >
                    $
                </span>
                <Input
                    id={name}
                    inputMode="decimal"
                    value={(data[name] as string | null) ?? ''}
                    onChange={(e) => set(name, e.target.value)}
                    aria-invalid={errors[name] ? true : undefined}
                    className="h-11 pl-7 tabular-nums"
                    placeholder="Not stated"
                />
            </div>
            <InputError message={errors[name]} />
        </div>
    );

    const select = (
        name: TextKey,
        label: string,
        choices: Option[],
        placeholder = 'Choose…',
        onPick?: (value: string) => void,
    ) => (
        <div className="grid content-start gap-1.5">
            <Label htmlFor={name}>{label}</Label>
            <Select
                value={(data[name] as string | null) ?? ''}
                onValueChange={(value) =>
                    onPick ? onPick(value) : set(name, value)
                }
            >
                <SelectTrigger
                    id={name}
                    className="h-11 w-full"
                    aria-invalid={errors[name] ? true : undefined}
                >
                    <SelectValue placeholder={placeholder} />
                </SelectTrigger>
                <SelectContent>
                    {choices.map((choice) => (
                        <SelectItem key={choice.value} value={choice.value}>
                            {choice.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <InputError message={errors[name]} />
        </div>
    );

    const area = (name: TextKey, label: string, rows = 3) => (
        <div className="grid content-start gap-1.5">
            <Label htmlFor={name}>{label}</Label>
            <Textarea
                id={name}
                rows={rows}
                value={(data[name] as string | null) ?? ''}
                onChange={(e) => set(name, e.target.value)}
                aria-invalid={errors[name] ? true : undefined}
            />
            <InputError message={errors[name]} />
        </div>
    );

    const choosePatient = (match: PatientMatch) =>
        form.setData((current) => ({
            ...current,
            patient_id: match.id,
            create_new_patient: false,
            patient_first_name: match.firstName,
            patient_last_name: match.lastName,
            practice_patient_id: match.practicePatientId,
            patient_dob: match.dob,
        }));

    const chooseCompany = (company: InsuranceCompanyOption | null) =>
        form.setData((current) => ({
            ...current,
            insurance_company_id: company?.id ?? null,
            payer_id:
                company && !current.payer_id
                    ? company.defaultPayerId
                    : current.payer_id,
        }));

    const setBenefit = (category: string, field: string, value: string) =>
        form.setData((current) => ({
            ...current,
            benefits: {
                ...current.benefits,
                [category]: { ...current.benefits[category], [field]: value },
            },
        }));

    const setLimit = (
        row: number,
        field: keyof FrequencyLimitRow,
        value: string,
    ) =>
        form.setData((current) => ({
            ...current,
            frequency_limits: current.frequency_limits.map((limit, i) =>
                i === row ? { ...limit, [field]: value } : limit,
            ),
        }));

    const procedureLabel = (key: string) =>
        options.frequencyProcedures.find((option) => option.value === key)
            ?.label ?? key;

    const linkedPatient = data.patient_id !== null;
    // A saved Pending, Completed or Failed record can't go back to Draft.
    const disabledStatuses =
        record && record.status !== 'draft' ? ['draft'] : [];

    return (
        <>
            <Head
                title={
                    record ? `Edit ${record.recordNumber}` : 'New verification'
                }
            />
            <Link
                href={record ? show(record.id) : index()}
                className="mb-4 inline-flex items-center gap-1 text-sm font-semibold text-[#14625F]"
            >
                <ArrowLeft className="size-4" aria-hidden="true" />
                {record
                    ? `Back to ${record.recordNumber}`
                    : 'All verifications'}
            </Link>

            <PageHeader
                eyebrow={record ? 'Edit verification' : 'New verification'}
                title={
                    record
                        ? record.recordNumber
                        : isFull
                          ? 'Full verification'
                          : 'Short verification'
                }
                description={
                    previous?.isRetry
                        ? `Retry of ${previous.recordNumber} (attempt ${previous.attempt ?? 2}). The patient, insurance and date of service are copied; eligibility and benefits start blank. ${previous.recordNumber} stays as it is, with its failure.`
                        : previous
                          ? `Re-verifying ${previous.recordNumber}. The patient and insurance details are copied; eligibility and benefits start blank so they are confirmed again. ${previous.recordNumber} is not changed.`
                          : 'Enter what the insurance company stated. Leave an amount blank when it was not stated: blank is not $0.'
                }
            />

            <form onSubmit={submit} className="max-w-6xl space-y-6 pb-28">
                {(errors.lock_version || Object.keys(errors).length > 0) && (
                    <Alert variant="destructive">
                        <AlertCircle aria-hidden="true" />
                        <AlertTitle>
                            {errors.lock_version
                                ? 'Not saved: this verification changed'
                                : 'Not saved yet: check the highlighted fields'}
                        </AlertTitle>
                        <AlertDescription>
                            {errors.lock_version ??
                                `${Object.keys(errors).length} field${Object.keys(errors).length === 1 ? ' needs' : 's need'} attention.`}
                        </AlertDescription>
                    </Alert>
                )}

                <Section title="Practice and form" id="practice">
                    <div className={grid}>
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="client_id">Practice</Label>
                            <Select
                                value={data.client_id ?? ''}
                                onValueChange={(value) =>
                                    form.setData((current) => ({
                                        ...current,
                                        client_id: value,
                                        patient_id: null,
                                        create_new_patient: false,
                                    }))
                                }
                                disabled={editing || previous !== null}
                            >
                                <SelectTrigger
                                    id="client_id"
                                    className="h-11 w-full"
                                    aria-invalid={
                                        errors.client_id ? true : undefined
                                    }
                                >
                                    <SelectValue placeholder="Choose a practice" />
                                </SelectTrigger>
                                <SelectContent>
                                    {practices.map((practice) => (
                                        <SelectItem
                                            key={practice.id}
                                            value={practice.id}
                                        >
                                            {practice.name} ({practice.code})
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.client_id} />
                        </div>
                        <div className="grid content-start gap-1.5">
                            <span className="text-sm leading-none font-medium">
                                Form
                            </span>
                            <SegmentedChoice
                                label="Form"
                                options={options.formTypes}
                                value={data.form_type}
                                onChange={(value) =>
                                    set('form_type', value as 'short' | 'full')
                                }
                                disabled={editing}
                            />
                            {editing && (
                                <p className="text-xs text-muted-foreground">
                                    The form can’t be changed after saving. Use
                                    Re-verify to start a new verification with
                                    the other form.
                                </p>
                            )}
                            <InputError message={errors.form_type} />
                        </div>
                    </div>
                </Section>

                <Section
                    title="Patient"
                    id="patient"
                    description={
                        linkedPatient
                            ? 'Corrections to the name, date of birth or patient ID update this patient’s details on all their verifications.'
                            : undefined
                    }
                >
                    {linkedPatient && !editing && (
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-border bg-secondary/60 px-4 py-3 text-sm">
                            <p>
                                <span className="font-semibold">
                                    Existing patient:
                                </span>{' '}
                                {data.patient_first_name}{' '}
                                {data.patient_last_name}, born{' '}
                                {formatDate(data.patient_dob) ?? 'not recorded'}
                            </p>
                            {previous === null && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() =>
                                        form.setData((current) => ({
                                            ...current,
                                            patient_id: null,
                                        }))
                                    }
                                >
                                    <Link2Off
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    Not this patient
                                </Button>
                            )}
                        </div>
                    )}
                    <div className={grid}>
                        {text('patient_first_name', 'First name', {
                            required: true,
                            maxLength: 80,
                            autoComplete: 'off',
                        })}
                        {text('patient_last_name', 'Last name', {
                            required: true,
                            maxLength: 80,
                            autoComplete: 'off',
                        })}
                        {text(
                            'practice_patient_id',
                            'Patient ID (optional)',
                            { maxLength: 50, autoComplete: 'off' },
                            'The practice’s own patient or chart number.',
                        )}
                        {date('patient_dob', 'Date of birth')}
                        {date(
                            'date_of_service',
                            'Date of service (optional)',
                            undefined,
                        )}
                    </div>
                    {!linkedPatient && (
                        <div className="mt-5">
                            <PatientMatches
                                search={{
                                    client_id: data.client_id,
                                    first_name: data.patient_first_name,
                                    last_name: data.patient_last_name,
                                    dob: data.patient_dob,
                                    practice_patient_id:
                                        data.practice_patient_id,
                                    except_patient_id: null,
                                }}
                                confirmedNew={data.create_new_patient}
                                onConfirmNew={(value) =>
                                    set('create_new_patient', value)
                                }
                                onChoose={choosePatient}
                                error={errors.patient_id}
                            />
                        </div>
                    )}
                    {linkedPatient && (
                        <InputError message={errors.patient_id} />
                    )}
                </Section>

                <Section title="Subscriber (policy holder)" id="subscriber">
                    <div className={grid}>
                        {select(
                            'relationship_to_subscriber',
                            'Patient’s relationship to subscriber',
                            options.relationships,
                        )}
                        {isSelf ? (
                            <p className="self-center rounded-lg bg-secondary/60 px-4 py-3 text-sm text-muted-foreground">
                                The patient is the subscriber: their name and
                                date of birth are used.
                            </p>
                        ) : (
                            <>
                                {text(
                                    'subscriber_first_name',
                                    'Subscriber first name',
                                    { maxLength: 80, autoComplete: 'off' },
                                )}
                                {text(
                                    'subscriber_last_name',
                                    'Subscriber last name',
                                    { maxLength: 80, autoComplete: 'off' },
                                )}
                                {date(
                                    'subscriber_dob',
                                    'Subscriber date of birth (optional)',
                                )}
                            </>
                        )}
                    </div>
                </Section>

                <Section title="Insurance" id="insurance">
                    <div className={grid}>
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="insurance_company_id">
                                Insurance company
                            </Label>
                            <InsuranceCompanyPicker
                                id="insurance_company_id"
                                companies={insuranceCompanies}
                                value={data.insurance_company_id}
                                onChange={chooseCompany}
                                invalid={Boolean(errors.insurance_company_id)}
                            />
                            <InputError message={errors.insurance_company_id} />
                        </div>
                        {text('plan_name', 'Plan name', { maxLength: 150 })}
                        {text('member_id', 'Member ID', {
                            maxLength: 50,
                            autoComplete: 'off',
                            className: 'h-11 uppercase',
                        })}
                        {text('group_name', 'Group name', { maxLength: 150 })}
                        {text('group_number', 'Group number', {
                            maxLength: 50,
                        })}
                        {text(
                            'payer_id',
                            'Payer ID',
                            { maxLength: 30 },
                            'Filled from the insurance company when blank.',
                        )}
                    </div>
                </Section>

                <Section
                    title={
                        isFull ? 'Eligibility and deductibles' : 'Eligibility'
                    }
                    id="eligibility"
                >
                    <div className={grid}>
                        {date('verification_date', 'Verification date')}
                        {select(
                            'eligibility_status',
                            'Eligibility status',
                            options.eligibilityStatuses,
                        )}
                        {date('effective_date', 'Effective date', undefined)}
                        {date(
                            'termination_date',
                            'Termination date',
                            undefined,
                        )}
                    </div>
                    <div className={cn(grid, 'mt-5')}>
                        {money(
                            'individual_deductible',
                            'Individual deductible',
                        )}
                        {money(
                            'remaining_individual_deductible',
                            isFull
                                ? 'Remaining individual deductible'
                                : 'Remaining deductible',
                        )}
                        {isFull &&
                            money('family_deductible', 'Family deductible')}
                        {isFull &&
                            money(
                                'remaining_family_deductible',
                                'Remaining family deductible',
                            )}
                        {money('annual_maximum', 'Annual maximum')}
                        {money(
                            'remaining_annual_maximum',
                            'Remaining annual maximum',
                        )}
                    </div>
                </Section>

                {isFull && (
                    <Section
                        title="Coverage details"
                        id="coverage"
                        description="As stated by the payer. Use “Or as stated” for answers such as “Not covered”."
                    >
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[1100px] text-sm">
                                <thead>
                                    <tr className="text-left text-xs font-bold tracking-wide text-muted-foreground uppercase">
                                        <th scope="col" className="py-2 pr-3">
                                            Category
                                        </th>
                                        {benefitColumns.map(([, label]) => (
                                            <th
                                                key={label}
                                                scope="col"
                                                className="px-1 py-2"
                                            >
                                                {label}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {options.benefitCategories.map(
                                        (category) => (
                                            <tr
                                                key={category.value}
                                                className="border-t border-border align-top"
                                            >
                                                <th
                                                    scope="row"
                                                    className="py-2 pr-3 text-left font-semibold whitespace-nowrap"
                                                >
                                                    {category.label}
                                                </th>
                                                {benefitColumns.map(
                                                    ([field, label, width]) => {
                                                        const key = `benefits.${category.value}.${field}`;

                                                        return (
                                                            <td
                                                                key={field}
                                                                className={cn(
                                                                    'px-1 py-2',
                                                                    width,
                                                                )}
                                                            >
                                                                <Input
                                                                    aria-label={`${category.label}: ${label}`}
                                                                    value={
                                                                        data
                                                                            .benefits[
                                                                            category
                                                                                .value
                                                                        ]?.[
                                                                            field
                                                                        ] ?? ''
                                                                    }
                                                                    inputMode={
                                                                        field ===
                                                                        'coverage_percent'
                                                                            ? 'decimal'
                                                                            : undefined
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        setBenefit(
                                                                            category.value,
                                                                            field,
                                                                            e
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    aria-invalid={
                                                                        errors[
                                                                            key
                                                                        ]
                                                                            ? true
                                                                            : undefined
                                                                    }
                                                                    className="h-10"
                                                                />
                                                                <InputError
                                                                    message={
                                                                        errors[
                                                                            key
                                                                        ]
                                                                    }
                                                                    className="text-xs"
                                                                />
                                                            </td>
                                                        );
                                                    },
                                                )}
                                            </tr>
                                        ),
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </Section>
                )}

                {isFull && (
                    <Section title="Additional benefits" id="additional">
                        <div className={grid}>
                            {select(
                                'missing_tooth_clause',
                                'Missing tooth clause',
                                options.missingToothClauses,
                            )}
                            {area(
                                'missing_tooth_notes',
                                'Missing tooth clause details',
                                2,
                            )}
                        </div>
                        <div className="mt-5 grid gap-5 md:grid-cols-2">
                            {fullTextFields.map(([name, label]) => (
                                <div key={name}>{area(name, label, 2)}</div>
                            ))}
                        </div>
                    </Section>
                )}

                {isFull && (
                    <Section title="Frequency limitations" id="frequency">
                        <div className="space-y-3">
                            {data.frequency_limits.map((row, i) => {
                                const isOther = row.procedure_key === 'other';
                                const prefix = `frequency_limits.${i}`;

                                return (
                                    <div
                                        key={i}
                                        className="grid items-start gap-3 rounded-xl border border-border p-3 md:grid-cols-[minmax(180px,1.2fr)_1.3fr_170px_1.3fr_auto]"
                                    >
                                        <div className="grid gap-1">
                                            {isOther ? (
                                                <Input
                                                    aria-label="Procedure"
                                                    placeholder="Procedure name"
                                                    value={
                                                        row.procedure_label ??
                                                        ''
                                                    }
                                                    onChange={(e) =>
                                                        setLimit(
                                                            i,
                                                            'procedure_label',
                                                            e.target.value,
                                                        )
                                                    }
                                                    className="h-10"
                                                />
                                            ) : (
                                                <span className="flex min-h-10 items-center text-sm font-semibold">
                                                    {procedureLabel(
                                                        row.procedure_key,
                                                    )}
                                                </span>
                                            )}
                                            <InputError
                                                message={
                                                    errors[
                                                        `${prefix}.procedure_label`
                                                    ]
                                                }
                                                className="text-xs"
                                            />
                                        </div>
                                        <Input
                                            aria-label={`${isOther ? 'Other procedure' : procedureLabel(row.procedure_key)}: limit`}
                                            placeholder="Limit, e.g. 2 per calendar year"
                                            value={row.limit_text ?? ''}
                                            onChange={(e) =>
                                                setLimit(
                                                    i,
                                                    'limit_text',
                                                    e.target.value,
                                                )
                                            }
                                            className="h-10"
                                        />
                                        <div className="grid gap-1">
                                            <Input
                                                type="date"
                                                max={today}
                                                aria-label={`${isOther ? 'Other procedure' : procedureLabel(row.procedure_key)}: last service date`}
                                                title="Last service date"
                                                value={
                                                    row.last_service_date ?? ''
                                                }
                                                onChange={(e) =>
                                                    setLimit(
                                                        i,
                                                        'last_service_date',
                                                        e.target.value,
                                                    )
                                                }
                                                className="h-10"
                                            />
                                            <InputError
                                                message={
                                                    errors[
                                                        `${prefix}.last_service_date`
                                                    ]
                                                }
                                                className="text-xs"
                                            />
                                        </div>
                                        <Input
                                            aria-label={`${isOther ? 'Other procedure' : procedureLabel(row.procedure_key)}: notes`}
                                            placeholder="Notes"
                                            value={row.notes ?? ''}
                                            onChange={(e) =>
                                                setLimit(
                                                    i,
                                                    'notes',
                                                    e.target.value,
                                                )
                                            }
                                            className="h-10"
                                        />
                                        {isOther ? (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label="Remove this procedure"
                                                onClick={() =>
                                                    set(
                                                        'frequency_limits',
                                                        data.frequency_limits.filter(
                                                            (_, j) => j !== i,
                                                        ),
                                                    )
                                                }
                                            >
                                                <Trash2
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                            </Button>
                                        ) : (
                                            <span className="hidden w-9 md:block" />
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                        <p className="mt-2 text-xs text-muted-foreground">
                            Columns: procedure, limit, last service date, notes.
                        </p>
                        <Button
                            type="button"
                            variant="outline"
                            className="mt-3"
                            onClick={() =>
                                set('frequency_limits', [
                                    ...data.frequency_limits,
                                    {
                                        procedure_key: 'other',
                                        procedure_label: null,
                                        limit_text: null,
                                        last_service_date: null,
                                        notes: null,
                                    },
                                ])
                            }
                        >
                            <Plus className="size-4" aria-hidden="true" />
                            Add another procedure
                        </Button>
                    </Section>
                )}

                {isFull && (
                    <Section
                        title="Additional fields"
                        id="custom"
                        description="Anything else this payer or practice needs recorded."
                    >
                        {data.custom_fields.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                No additional fields.
                            </p>
                        )}
                        <div className="space-y-3">
                            {data.custom_fields.map((row, i) => (
                                <div
                                    key={i}
                                    className="grid items-start gap-3 md:grid-cols-[minmax(180px,1fr)_2fr_auto]"
                                >
                                    <div className="grid gap-1">
                                        <Input
                                            aria-label={`Additional field ${i + 1}: label`}
                                            placeholder="Label"
                                            value={row.label ?? ''}
                                            onChange={(e) =>
                                                set(
                                                    'custom_fields',
                                                    data.custom_fields.map(
                                                        (field, j) =>
                                                            j === i
                                                                ? {
                                                                      ...field,
                                                                      label: e
                                                                          .target
                                                                          .value,
                                                                  }
                                                                : field,
                                                    ),
                                                )
                                            }
                                            className="h-10"
                                        />
                                        <InputError
                                            message={
                                                errors[
                                                    `custom_fields.${i}.label`
                                                ]
                                            }
                                            className="text-xs"
                                        />
                                    </div>
                                    <Input
                                        aria-label={`Additional field ${i + 1}: value`}
                                        placeholder="Value"
                                        value={row.value ?? ''}
                                        onChange={(e) =>
                                            set(
                                                'custom_fields',
                                                data.custom_fields.map(
                                                    (field, j) =>
                                                        j === i
                                                            ? {
                                                                  ...field,
                                                                  value: e
                                                                      .target
                                                                      .value,
                                                              }
                                                            : field,
                                                ),
                                            )
                                        }
                                        className="h-10"
                                    />
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Remove additional field ${i + 1}`}
                                        onClick={() =>
                                            set(
                                                'custom_fields',
                                                data.custom_fields.filter(
                                                    (_, j) => j !== i,
                                                ),
                                            )
                                        }
                                    >
                                        <Trash2
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    </Button>
                                </div>
                            ))}
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            className="mt-3"
                            onClick={() =>
                                set('custom_fields', [
                                    ...data.custom_fields,
                                    { label: null, value: null },
                                ])
                            }
                        >
                            <Plus className="size-4" aria-hidden="true" />
                            Add a field
                        </Button>
                    </Section>
                )}

                <Section title="Verification notes" id="notes">
                    <div className={grid}>
                        {text(
                            'reference_number',
                            'Verification reference number',
                            {
                                maxLength: 80,
                            },
                        )}
                        {text('rep_name', 'Insurance representative name', {
                            maxLength: 120,
                        })}
                        {text(
                            'call_reference_number',
                            'Call reference number',
                            {
                                maxLength: 80,
                            },
                        )}
                        <div className="grid content-start gap-1.5">
                            <span className="text-sm leading-none font-medium">
                                Employee
                            </span>
                            <p className="flex min-h-11 items-center rounded-md border border-dashed border-input px-3 text-sm">
                                {editing
                                    ? 'Recorded from the sign-in of whoever sets the outcome'
                                    : `${auth.user.name} (from your sign-in)`}
                            </p>
                        </div>
                    </div>
                    <div className="mt-5">
                        {area('remarks', 'Additional remarks', 4)}
                    </div>
                </Section>

                <Section
                    title="Outcome"
                    id="outcome"
                    description="Status is how the verification went. Eligibility, above, is what the payer said. A policy the payer confirms has ended is Completed with eligibility Terminated."
                >
                    <div className="grid gap-1.5">
                        <span className="text-sm leading-none font-medium">
                            Status
                        </span>
                        <SegmentedChoice
                            label="Status"
                            options={options.statuses}
                            value={data.status}
                            onChange={(value) =>
                                set('status', value as FormData['status'])
                            }
                            disabledValues={disabledStatuses}
                        />
                        <InputError message={errors.status} />
                    </div>
                    {data.status === 'failed' && (
                        <div className={cn(grid, 'mt-5')}>
                            {select(
                                'failure_reason',
                                'Failure reason',
                                options.failureReasons,
                                'Choose…',
                                (reason) =>
                                    form.setData((current) => {
                                        const wasSuggested =
                                            current.retry_on === nextWorkingDay;
                                        // An unavailable insurance company is worth trying again next working day.
                                        const retry =
                                            reason === 'payer_unavailable'
                                                ? (current.retry_on ??
                                                  nextWorkingDay)
                                                : wasSuggested &&
                                                    current.failure_reason ===
                                                        'payer_unavailable'
                                                  ? null
                                                  : current.retry_on;

                                        return {
                                            ...current,
                                            failure_reason: reason,
                                            retry_on: retry,
                                        };
                                    }),
                            )}
                            {area(
                                'failure_comment',
                                data.failure_reason === 'other'
                                    ? 'What happened'
                                    : 'Comments (optional)',
                                2,
                            )}
                            {text(
                                'retry_on',
                                'Retry on (optional)',
                                { type: 'date' },
                                'It comes back to the worklist that day. Leave empty to wait for the practice’s corrected details.',
                            )}
                        </div>
                    )}
                    {record?.requiresReason && (
                        <div className="mt-5 rounded-xl border border-[#F0C36D] bg-[#FFF8EA] p-4">
                            {area(
                                'edit_reason',
                                'Reason for changing this completed verification',
                                2,
                            )}
                            <p className="mt-1 text-xs text-[#5C3A06]">
                                Kept with the change history.
                            </p>
                        </div>
                    )}
                </Section>

                <div className="fixed inset-x-0 bottom-0 z-20 border-t border-border bg-card/95 backdrop-blur md:left-[var(--sidebar-width)]">
                    <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3 md:px-6">
                        <p className="text-sm text-muted-foreground">
                            Saving as{' '}
                            <span className="font-semibold text-foreground">
                                {options.statuses.find(
                                    (s) => s.value === data.status,
                                )?.label ?? data.status}
                            </span>
                            {data.status === 'draft' &&
                                ': only the practice and patient name are needed.'}
                        </p>
                        <div className="flex gap-2">
                            <Button asChild variant="outline">
                                <Link href={record ? show(record.id) : index()}>
                                    Cancel
                                </Link>
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {record ? 'Save changes' : 'Save verification'}
                            </Button>
                        </div>
                    </div>
                </div>
            </form>
        </>
    );
}
