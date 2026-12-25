import { Head, Link, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowRight,
    FilePlus2,
    ListTodo,
    ShieldAlert,
} from 'lucide-react';
import { BarList } from '@/components/charts/bar-list';
import type { BarItem } from '@/components/charts/bar-list';
import {
    ChartCard,
    DataTable,
    LegendItem,
} from '@/components/charts/chart-card';
import { StatTile } from '@/components/charts/stat-tile';
import { TREND_SERIES, TrendChart } from '@/components/charts/trend-chart';
import type { TrendPoint } from '@/components/charts/trend-chart';
import { PageHeader } from '@/components/page-header';
import {
    periodQuery,
    ReportFilters,
} from '@/components/reports/report-filters';
import type { ReportFilterState } from '@/components/reports/report-filters';
import {
    FigureTable,
    formatRate,
    SUMMARY_COLUMNS,
} from '@/components/reports/summary-table';
import type { SummaryRow } from '@/components/reports/summary-table';
import { Button } from '@/components/ui/button';
import { weekday } from '@/components/worklist/due-label';
import { dashboard, worklist } from '@/routes';
import { index as employeesIndex } from '@/routes/employees';
import {
    failureReasons as failureReasonsReport,
    insuranceCompanies,
    productivity,
} from '@/routes/reports';
import { create } from '@/routes/verifications';
import type { Option, PracticeOption } from '@/types/verification';
import type { WorklistSummary } from '@/types/worklist';

type Props = {
    filters: ReportFilterState;
    practices: PracticeOption[];
    employees: Option[];
    summary: SummaryRow;
    previous: SummaryRow;
    change: Record<keyof SummaryRow, number | null>;
    previousLabel: string;
    trend: TrendPoint[];
    granularity: 'day' | 'week' | 'month' | null;
    failureReasons: BarItem[];
    eligibility: BarItem[];
    byPractice: (SummaryRow & { id: string; name: string })[];
    byEmployee: (SummaryRow & { id: string; name: string })[];
    byInsuranceCompany: (SummaryRow & { id: string; name: string })[];
    worklist: WorklistSummary;
    admin: {
        activeEmployees: number;
        pendingInvitations: number;
        securityNotices: {
            lockouts: { email: string | null; at: string }[];
            failedSignIns: number;
        };
    } | null;
};

const count = (value: number) => value.toLocaleString('en-US');

/**
 * Live figures for the chosen period, counted from saved verifications.
 * Drafts are left out; the success rate leaves out Pending.
 */
export default function Dashboard(props: Props) {
    const { auth } = usePage().props;
    const { filters, summary, change, previousLabel } = props;
    const query = {
        ...periodQuery(filters.period),
        ...(filters.practice ? { practice: filters.practice } : {}),
        ...(filters.form ? { form: filters.form } : {}),
    };

    const comparisonRows: [string, string, string, string][] = [
        [
            'Total',
            count(summary.total),
            count(props.previous.total),
            change.total === null
                ? '—'
                : `${change.total > 0 ? '+' : ''}${change.total.toFixed(1)}%`,
        ],
        [
            'Completed',
            count(summary.completed),
            count(props.previous.completed),
            change.completed === null
                ? '—'
                : `${change.completed > 0 ? '+' : ''}${change.completed.toFixed(1)}%`,
        ],
        [
            'Failed',
            count(summary.failed),
            count(props.previous.failed),
            change.failed === null
                ? '—'
                : `${change.failed > 0 ? '+' : ''}${change.failed.toFixed(1)}%`,
        ],
        [
            'Pending',
            count(summary.pending),
            count(props.previous.pending),
            change.pending === null
                ? '—'
                : `${change.pending > 0 ? '+' : ''}${change.pending.toFixed(1)}%`,
        ],
        [
            'Success rate',
            formatRate(summary.successRate),
            formatRate(props.previous.successRate),
            change.successRate === null
                ? '—'
                : `${change.successRate > 0 ? '+' : ''}${change.successRate.toFixed(1)} pts`,
        ],
        [
            'Failure rate',
            formatRate(summary.failureRate),
            formatRate(props.previous.failureRate),
            change.failureRate === null
                ? '—'
                : `${change.failureRate > 0 ? '+' : ''}${change.failureRate.toFixed(1)} pts`,
        ],
    ];

    return (
        <>
            <Head title="Dashboard" />
            <PageHeader
                title="Dashboard"
                description={`Welcome, ${auth.user.name}. ${filters.period.label}: every figure is counted from saved verifications, by verification date. Drafts aren't counted.`}
                actions={
                    <Button asChild>
                        <Link href={create()}>
                            <FilePlus2 className="size-4" aria-hidden="true" />
                            New verification
                        </Link>
                    </Button>
                }
            />

            <WorklistStrip summary={props.worklist} />

            <ReportFilters
                url={dashboard().url}
                filters={filters}
                practices={props.practices}
                employees={props.employees}
            />

            {props.practices.length === 0 && !auth.user.isAdmin && (
                <p className="mb-6 rounded-2xl border border-border bg-card p-5 text-sm text-muted-foreground">
                    You haven&rsquo;t been given access to any practice yet. Ask
                    a Lumora admin to assign you.
                </p>
            )}

            <div className="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">
                <StatTile
                    label="Total verifications"
                    value={count(summary.total)}
                    change={change.total}
                    previousLabel={previousLabel}
                    upIsGood={null}
                />
                <StatTile
                    label="Short forms"
                    value={count(summary.short)}
                    change={change.short}
                    previousLabel={previousLabel}
                    upIsGood={null}
                />
                <StatTile
                    label="Full forms"
                    value={count(summary.full)}
                    change={change.full}
                    previousLabel={previousLabel}
                    upIsGood={null}
                />
                <StatTile
                    label="Completed"
                    value={count(summary.completed)}
                    detail={`Success rate ${formatRate(summary.successRate)}`}
                    change={change.successRate}
                    changeUnit="pts"
                    previousLabel={previousLabel}
                />
                <StatTile
                    label="Failed"
                    value={count(summary.failed)}
                    detail={`Failure rate ${formatRate(summary.failureRate)}`}
                    change={change.failureRate}
                    changeUnit="pts"
                    upIsGood={false}
                    previousLabel={previousLabel}
                />
                <StatTile
                    label="Pending"
                    value={count(summary.pending)}
                    change={change.pending}
                    previousLabel={previousLabel}
                    upIsGood={null}
                />
            </div>

            <div className="mt-6 grid gap-6 xl:grid-cols-3">
                <ChartCard
                    className="xl:col-span-2"
                    title="Completed and failed"
                    subtitle={
                        props.granularity === 'month'
                            ? 'Per month'
                            : props.granularity === 'week'
                              ? 'Per week'
                              : 'Per day, up to today'
                    }
                    legend={
                        props.trend.length > 0 && (
                            <div className="mb-2 flex flex-wrap gap-4">
                                {TREND_SERIES.map((series) => (
                                    <LegendItem
                                        key={series.key}
                                        color={series.color}
                                        label={series.label}
                                    />
                                ))}
                            </div>
                        )
                    }
                    table={
                        <DataTable
                            caption="Completed and failed per period"
                            columns={['Period', 'Completed', 'Failed']}
                            rows={props.trend.map((point) => [
                                point.label,
                                point.completed,
                                point.failed,
                            ])}
                        />
                    }
                >
                    {props.trend.length === 0 ? (
                        <p className="py-16 text-center text-sm text-muted-foreground">
                            {props.granularity === null
                                ? 'A single day has no trend. Choose Week, Month or Year to see one.'
                                : 'This period hasn’t started yet.'}
                        </p>
                    ) : (
                        <TrendChart data={props.trend} />
                    )}
                </ChartCard>

                <ChartCard
                    title="Failure reasons"
                    subtitle={`${count(summary.failed)} failed`}
                    actions={
                        auth.user.isAdmin && (
                            <Link
                                href={failureReasonsReport({ query })}
                                className="text-sm font-semibold text-[#14625F] underline-offset-2 hover:underline"
                            >
                                Details
                            </Link>
                        )
                    }
                    table={
                        <DataTable
                            caption="Failure reasons"
                            columns={['Reason', 'Failed', 'Share']}
                            rows={props.failureReasons.map((item) => [
                                item.label,
                                item.count,
                                `${item.share.toFixed(1)}%`,
                            ])}
                        />
                    }
                >
                    {props.failureReasons.length === 0 ? (
                        <p className="py-10 text-center text-sm text-muted-foreground">
                            No failed verifications in this period.
                        </p>
                    ) : (
                        <BarList
                            items={props.failureReasons}
                            color="var(--chart-2)"
                            shareOf="of failed"
                        />
                    )}
                </ChartCard>

                <ChartCard
                    title="Eligibility results"
                    subtitle="What the payer said, for completed verifications"
                    table={
                        <DataTable
                            caption="Eligibility results"
                            columns={['Eligibility', 'Completed', 'Share']}
                            rows={props.eligibility.map((item) => [
                                item.label,
                                item.count,
                                `${item.share.toFixed(1)}%`,
                            ])}
                        />
                    }
                >
                    {props.eligibility.length === 0 ? (
                        <p className="py-10 text-center text-sm text-muted-foreground">
                            No completed verifications in this period.
                        </p>
                    ) : (
                        <BarList
                            items={props.eligibility}
                            shareOf="of completed"
                        />
                    )}
                </ChartCard>

                <section
                    className="min-w-0 rounded-2xl border border-border bg-card p-5 xl:col-span-2"
                    aria-labelledby="comparison-title"
                >
                    <h2
                        id="comparison-title"
                        className="mb-3 text-base font-bold"
                    >
                        Compared with {previousLabel}
                    </h2>
                    <DataTable
                        caption={`${filters.period.label} compared with ${previousLabel}`}
                        columns={[
                            '',
                            filters.period.label,
                            previousLabel,
                            'Change',
                        ]}
                        rows={comparisonRows}
                    />
                    <p className="mt-2 text-xs text-muted-foreground">
                        Counts change as a percentage; rates change in
                        percentage points.
                    </p>
                </section>
            </div>

            <div className="mt-6 grid gap-6 xl:grid-cols-2">
                <section
                    className="min-w-0 rounded-2xl border border-border bg-card p-5"
                    aria-labelledby="by-practice"
                >
                    <h2 id="by-practice" className="mb-3 text-base font-bold">
                        By practice
                    </h2>
                    <FigureTable
                        caption="Figures by practice"
                        nameLabel="Practice"
                        rows={props.byPractice}
                        name={(r) => r.name}
                        columns={SUMMARY_COLUMNS}
                    />
                </section>
                <section
                    className="min-w-0 rounded-2xl border border-border bg-card p-5"
                    aria-labelledby="by-employee"
                >
                    <div className="mb-3 flex items-center justify-between gap-2">
                        <h2 id="by-employee" className="text-base font-bold">
                            {auth.user.isAdmin
                                ? 'By employee'
                                : 'Your verifications'}
                        </h2>
                        <Link
                            href={productivity({ query })}
                            className="text-sm font-semibold text-[#14625F] underline-offset-2 hover:underline"
                        >
                            Productivity report
                        </Link>
                    </div>
                    <FigureTable
                        caption="Figures by employee"
                        nameLabel="Employee"
                        rows={props.byEmployee}
                        name={(r) => r.name}
                        columns={SUMMARY_COLUMNS}
                    />
                </section>
            </div>

            <section
                className="mt-6 min-w-0 rounded-2xl border border-border bg-card p-5"
                aria-labelledby="by-payer"
            >
                <div className="mb-3 flex items-center justify-between gap-2">
                    <h2 id="by-payer" className="text-base font-bold">
                        By insurance company
                    </h2>
                    {auth.user.isAdmin && (
                        <Link
                            href={insuranceCompanies({ query })}
                            className="text-sm font-semibold text-[#14625F] underline-offset-2 hover:underline"
                        >
                            Insurance company report
                        </Link>
                    )}
                </div>
                <FigureTable
                    caption="Figures by insurance company, busiest first"
                    nameLabel="Insurance company"
                    rows={props.byInsuranceCompany}
                    name={(r) => r.name}
                    columns={[
                        ...SUMMARY_COLUMNS.slice(0, 4),
                        {
                            label: 'Failure rate',
                            value: (r) => formatRate(r.failureRate),
                            numeric: true,
                        },
                    ]}
                />
            </section>

            {props.admin && (
                <div className="mt-6 grid gap-6 md:grid-cols-2">
                    <section className="rounded-2xl border border-border bg-card p-5">
                        <h2 className="text-base font-bold">Staff accounts</h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {count(props.admin.activeEmployees)} active
                            {props.admin.pendingInvitations > 0 &&
                                `, ${props.admin.pendingInvitations} invitation${props.admin.pendingInvitations === 1 ? '' : 's'} not yet accepted`}
                            .
                        </p>
                        <Link
                            href={employeesIndex()}
                            className="mt-3 inline-block text-sm font-semibold text-[#14625F] underline underline-offset-4"
                        >
                            Manage staff accounts
                        </Link>
                    </section>
                    <section className="rounded-2xl border border-border bg-card p-5">
                        <h2 className="flex items-center gap-2 text-base font-bold">
                            <ShieldAlert
                                className="size-5 text-[#A52A1E]"
                                aria-hidden="true"
                            />
                            Sign-in security, last 24 hours
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {props.admin.securityNotices.failedSignIns} failed
                            sign-in
                            {props.admin.securityNotices.failedSignIns === 1
                                ? ''
                                : 's'}{' '}
                            and {props.admin.securityNotices.lockouts.length}{' '}
                            lockout
                            {props.admin.securityNotices.lockouts.length === 1
                                ? ''
                                : 's'}
                            .
                        </p>
                        {props.admin.securityNotices.lockouts.length > 0 && (
                            <ul className="mt-3 space-y-1 text-sm">
                                {props.admin.securityNotices.lockouts.map(
                                    (lockout) => (
                                        <li
                                            key={`${lockout.email}-${lockout.at}`}
                                        >
                                            <strong>
                                                {lockout.email ?? 'Unknown'}
                                            </strong>{' '}
                                            locked out at{' '}
                                            {new Date(
                                                lockout.at,
                                            ).toLocaleString('en-US')}
                                        </li>
                                    ),
                                )}
                            </ul>
                        )}
                    </section>
                </div>
            )}
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
};

/**
 * The signed-in person's own work, at a glance, linking to the worklist.
 */
function WorklistStrip({ summary }: { summary: WorklistSummary }) {
    return (
        <Link
            href={worklist()}
            className="mb-6 flex flex-wrap items-center gap-x-6 gap-y-2 rounded-2xl border border-border bg-card px-5 py-4 text-sm transition-colors hover:bg-secondary/40"
        >
            <span className="flex items-center gap-2 text-base font-bold">
                <ListTodo className="size-5" aria-hidden="true" />
                Your worklist
            </span>
            <span
                className={
                    summary.overdue > 0
                        ? 'flex items-center gap-1.5 font-semibold text-[#B42318]'
                        : 'text-muted-foreground'
                }
            >
                {summary.overdue > 0 && (
                    <AlertTriangle className="size-4" aria-hidden="true" />
                )}
                {count(summary.overdue)} overdue
            </span>
            <span>{count(summary.today)} due today</span>
            <span>
                {count(summary.next)} due {weekday(summary.nextDay)}
            </span>
            <span className="text-muted-foreground">
                {count(summary.unassigned)} unassigned
            </span>
            <span className="ml-auto flex items-center gap-1 font-semibold text-[#14625F]">
                Open worklist
                <ArrowRight className="size-4" aria-hidden="true" />
            </span>
        </Link>
    );
}
