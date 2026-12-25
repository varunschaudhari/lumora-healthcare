import { Head } from '@inertiajs/react';
import { ChartCard, DataTable } from '@/components/charts/chart-card';
import { ColumnChart } from '@/components/charts/column-chart';
import {
    periodQuery,
    ReportFilters,
} from '@/components/reports/report-filters';
import type { ReportFilterState } from '@/components/reports/report-filters';
import { ReportDownloads } from '@/components/reports/report-downloads';
import { FigureTable, formatRate } from '@/components/reports/summary-table';
import type { SummaryRow } from '@/components/reports/summary-table';
import { productivity, index as reportsIndex } from '@/routes/reports';
import type { Option, PracticeOption } from '@/types/verification';

type Row = SummaryRow & {
    id: string;
    name: string;
    failedAttempts: number;
    perWorkingDay: number | null;
};

type Props = {
    filters: ReportFilterState;
    practices: PracticeOption[];
    employees: Option[];
    isAdmin: boolean;
    canDownload: boolean;
    rows: Row[];
    workingDays: number;
    workingDayNames: string[];
    daily: {
        date: string;
        label: string;
        count: number;
        workingDay: boolean;
    }[];
    chartFor: string | null;
};

const count = (value: number) => value.toLocaleString('en-US');

/**
 * What each employee verified in the period, their failed attempts (every
 * change into Failed, so retries show), and their average per working day.
 */
export default function ProductivityReport(props: Props) {
    const { filters } = props;
    const query = {
        ...periodQuery(filters.period),
        ...(filters.practice ? { practice: filters.practice } : {}),
        ...(filters.employee ? { employee: filters.employee } : {}),
        ...(filters.form ? { form: filters.form } : {}),
    };
    const total = props.daily.reduce((sum, day) => sum + day.count, 0);
    const average = props.workingDays > 0 ? total / props.workingDays : null;

    return (
        <>
            <Head title="Employee productivity" />
            <ReportFilters
                url={productivity().url}
                filters={filters}
                practices={props.practices}
                employees={props.employees}
            />

            <section
                className="mb-6 min-w-0 rounded-2xl border border-border bg-card p-5"
                aria-labelledby="productivity-title"
            >
                <div className="mb-3 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2
                            id="productivity-title"
                            className="text-base font-bold"
                        >
                            {props.isAdmin
                                ? 'Employee productivity'
                                : 'Your productivity'}
                            , {filters.period.label}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {props.workingDays} working day
                            {props.workingDays === 1 ? '' : 's'} so far (
                            {props.workingDayNames.join(', ')}). Failed attempts
                            count every change into Failed, even if the
                            verification was completed later.
                        </p>
                    </div>
                    {props.canDownload && (
                        <ReportDownloads report="productivity" query={query} />
                    )}
                </div>
                <FigureTable
                    caption="Employee productivity"
                    nameLabel="Employee"
                    rows={props.rows}
                    name={(r) => r.name}
                    columns={[
                        {
                            label: 'Total',
                            value: (r) => count(r.total),
                            numeric: true,
                        },
                        {
                            label: 'Short',
                            value: (r) => count(r.short),
                            numeric: true,
                        },
                        {
                            label: 'Full',
                            value: (r) => count(r.full),
                            numeric: true,
                        },
                        {
                            label: 'Completed',
                            value: (r) => count(r.completed),
                            numeric: true,
                        },
                        {
                            label: 'Failed attempts',
                            value: (r) => count(r.failedAttempts),
                            numeric: true,
                        },
                        {
                            label: 'Pending',
                            value: (r) => count(r.pending),
                            numeric: true,
                        },
                        {
                            label: 'Per working day',
                            value: (r) =>
                                r.perWorkingDay === null
                                    ? '—'
                                    : r.perWorkingDay.toFixed(1),
                            numeric: true,
                        },
                        {
                            label: 'Success rate',
                            value: (r) => formatRate(r.successRate),
                            numeric: true,
                        },
                    ]}
                    empty="No verifications recorded in this period."
                />
            </section>

            <ChartCard
                title="Daily productivity"
                subtitle={`Verifications recorded per working day: ${props.chartFor ?? 'everyone'}. The dashed line is the average per working day.`}
                table={
                    <DataTable
                        caption="Verifications recorded per day"
                        columns={['Day', 'Verifications', 'Working day']}
                        rows={props.daily.map((day) => [
                            day.label,
                            day.count,
                            day.workingDay ? 'Yes' : 'No',
                        ])}
                    />
                }
            >
                {props.daily.length === 0 ? (
                    <p className="py-12 text-center text-sm text-muted-foreground">
                        This period hasn&rsquo;t started yet.
                    </p>
                ) : (
                    <ColumnChart
                        data={props.daily.map((day) => ({
                            key: day.date,
                            label: day.label,
                            value: day.count,
                            note: day.workingDay
                                ? undefined
                                : 'not a working day',
                        }))}
                        average={average}
                        averageLabel="Average"
                        ariaLabel={`Verifications recorded per day, ${filters.period.label}. Use Show table for every value.`}
                    />
                )}
            </ChartCard>
        </>
    );
}

ProductivityReport.layout = {
    breadcrumbs: [{ title: 'Reports', href: reportsIndex() }],
};
