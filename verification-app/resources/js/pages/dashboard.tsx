import { Head, Link, router, usePage } from '@inertiajs/react';
import { Building2, ClipboardCheck, ShieldAlert, Users } from 'lucide-react';
import { PageHeader } from '@/components/page-header';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { dashboard } from '@/routes';
import { index as employeesIndex } from '@/routes/employees';
import { index as verificationsIndex } from '@/routes/verifications';

type Practice = { id: string; name: string; code: string };

type Props = {
    period: 'day' | 'week' | 'month' | 'year';
    practices: Practice[];
    selectedPractice: Practice | null;
    counts: {
        practices: number;
        activeEmployees: number | null;
        pendingInvitations: number | null;
    };
    securityNotices: {
        lockouts: { email: string | null; at: string }[];
        failedSignIns: number;
    } | null;
};

const periods = [
    ['day', 'Day'],
    ['week', 'Week'],
    ['month', 'Month'],
    ['year', 'Year'],
] as const;

function Stat({
    icon: Icon,
    label,
    value,
    note,
}: {
    icon: typeof Users;
    label: string;
    value: number;
    note?: string;
}) {
    return (
        <div className="rounded-2xl border border-border bg-card p-5">
            <div className="flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                <Icon className="size-4 text-[#14625F]" aria-hidden="true" />
                {label}
            </div>
            <p className="mt-2 text-3xl font-extrabold tracking-tight tabular-nums">
                {value.toLocaleString('en-US')}
            </p>
            {note && (
                <p className="mt-1 text-xs text-muted-foreground">{note}</p>
            )}
        </div>
    );
}

export default function Dashboard({
    period,
    practices,
    selectedPractice,
    counts,
    securityNotices,
}: Props) {
    const { auth } = usePage().props;

    const visit = (changes: Record<string, string | undefined>) =>
        router.get(
            dashboard().url,
            {
                period,
                practice: selectedPractice?.id,
                ...changes,
            },
            { preserveState: true, preserveScroll: true },
        );

    return (
        <>
            <Head title="Dashboard" />

            <PageHeader
                eyebrow={selectedPractice?.name ?? 'All your practices'}
                title="Dashboard"
                description={`Welcome, ${auth.user.name}. Every figure here is counted from saved records.`}
                actions={
                    <>
                        <div
                            role="group"
                            aria-label="Period"
                            className="flex gap-1 rounded-xl border border-border bg-card p-1"
                        >
                            {periods.map(([value, label]) => (
                                <button
                                    key={value}
                                    type="button"
                                    aria-pressed={period === value}
                                    onClick={() => visit({ period: value })}
                                    className={
                                        period === value
                                            ? 'min-h-9 rounded-lg bg-primary px-3.5 text-sm font-semibold text-primary-foreground'
                                            : 'min-h-9 rounded-lg px-3.5 text-sm font-semibold text-foreground hover:bg-secondary'
                                    }
                                >
                                    {label}
                                </button>
                            ))}
                        </div>
                        <Select
                            value={selectedPractice?.id ?? 'all'}
                            onValueChange={(value) =>
                                visit({
                                    practice:
                                        value === 'all' ? undefined : value,
                                })
                            }
                        >
                            <SelectTrigger
                                aria-label="Practice"
                                className="h-11 min-w-56 bg-card"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    All your practices
                                </SelectItem>
                                {practices.map((practice) => (
                                    <SelectItem
                                        key={practice.id}
                                        value={practice.id}
                                    >
                                        {practice.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </>
                }
            />

            <div className="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-4">
                <Stat
                    icon={Building2}
                    label={
                        auth.user.isAdmin
                            ? 'Active practices'
                            : 'Your practices'
                    }
                    value={counts.practices}
                />
                {counts.activeEmployees !== null && (
                    <Stat
                        icon={Users}
                        label="Active staff accounts"
                        value={counts.activeEmployees}
                        note={
                            counts.pendingInvitations
                                ? `${counts.pendingInvitations} invitation${counts.pendingInvitations === 1 ? '' : 's'} not yet accepted`
                                : undefined
                        }
                    />
                )}
            </div>

            <section className="mt-6 rounded-2xl border border-dashed border-input bg-card p-6">
                <div className="flex items-start gap-3">
                    <ClipboardCheck
                        className="mt-0.5 size-6 shrink-0 text-[#14625F]"
                        aria-hidden="true"
                    />
                    <div>
                        <h2 className="text-lg font-bold">
                            Verification figures arrive with Phase 5
                        </h2>
                        <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                            Verifications can now be saved. Totals, short and
                            full forms, completed, failed and pending
                            verifications, trends and failure reasons arrive
                            with the reports in Phase 5. They will always be
                            counted from saved records, never sample numbers.
                        </p>
                        <Link
                            href={verificationsIndex()}
                            className="mt-3 inline-flex text-sm font-semibold text-[#14625F] underline-offset-2 hover:underline"
                        >
                            See all verifications
                        </Link>
                    </div>
                </div>
            </section>

            {practices.length > 0 && (
                <section className="mt-6 rounded-2xl border border-border bg-card">
                    <h2 className="border-b border-border px-5 py-4 text-lg font-bold">
                        {auth.user.isAdmin
                            ? 'Active practices'
                            : 'Practices you can access'}
                    </h2>
                    <ul className="divide-y divide-border">
                        {practices.map((practice) => (
                            <li
                                key={practice.id}
                                className="flex items-center justify-between gap-3 px-5 py-3 text-sm"
                            >
                                <span className="font-semibold">
                                    {practice.name}
                                </span>
                                <span className="rounded-md bg-secondary px-2 py-0.5 text-xs font-bold text-secondary-foreground">
                                    {practice.code}
                                </span>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {practices.length === 0 && !auth.user.isAdmin && (
                <p className="mt-6 rounded-2xl border border-border bg-card p-5 text-sm text-muted-foreground">
                    You haven&rsquo;t been given access to any practice yet. Ask
                    a Lumora admin to assign you.
                </p>
            )}

            {securityNotices && (
                <section className="mt-6 rounded-2xl border border-border bg-card p-5">
                    <h2 className="flex items-center gap-2 text-lg font-bold">
                        <ShieldAlert
                            className="size-5 text-[#A52A1E]"
                            aria-hidden="true"
                        />
                        Sign-in security, last 24 hours
                    </h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {securityNotices.failedSignIns} failed sign-in
                        {securityNotices.failedSignIns === 1
                            ? ''
                            : 's'} and{' '}
                        {securityNotices.lockouts.length} lockout
                        {securityNotices.lockouts.length === 1 ? '' : 's'}.
                    </p>
                    {securityNotices.lockouts.length > 0 && (
                        <ul className="mt-3 space-y-1 text-sm">
                            {securityNotices.lockouts.map((lockout) => (
                                <li key={`${lockout.email}-${lockout.at}`}>
                                    <strong>
                                        {lockout.email ?? 'Unknown'}
                                    </strong>{' '}
                                    locked out at{' '}
                                    {new Date(lockout.at).toLocaleString(
                                        'en-US',
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    <Link
                        href={employeesIndex()}
                        className="mt-3 inline-block text-sm font-semibold text-[#14625F] underline underline-offset-4"
                    >
                        Manage staff accounts
                    </Link>
                </section>
            )}
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
};
