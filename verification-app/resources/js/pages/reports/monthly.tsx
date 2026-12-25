import { Head, router } from '@inertiajs/react';
import { Label } from '@/components/ui/label';
import { ReportFilters } from '@/components/reports/report-filters';
import type { ReportFilterState } from '@/components/reports/report-filters';
import { ReportDownloads } from '@/components/reports/report-downloads';
import { FigureTable, formatRate } from '@/components/reports/summary-table';
import type { SummaryRow } from '@/components/reports/summary-table';
import { selectClass } from '@/components/verification/result-filters';
import { monthly, index as reportsIndex } from '@/routes/reports';
import type { Option, PracticeOption } from '@/types/verification';

type Month = SummaryRow & { month: string; label: string };

type Props = {
    filters: ReportFilterState;
    practices: PracticeOption[];
    employees: Option[];
    canDownload: boolean;
    year: number;
    years: number[];
    months: Month[];
    total: SummaryRow;
};

const count = (value: number) => value.toLocaleString('en-US');

/**
 * One row per month of the year, with all the dashboard figures.
 */
export default function MonthlyReport(props: Props) {
    const { filters } = props;
    const query: Record<string, string> = {
        year: String(props.year),
        ...(filters.practice ? { practice: filters.practice } : {}),
        ...(filters.employee ? { employee: filters.employee } : {}),
        ...(filters.form ? { form: filters.form } : {}),
    };

    return (
        <>
            <Head title="Monthly summary" />
            <div className="mb-2 flex flex-wrap items-end gap-3">
                <div className="grid gap-1.5">
                    <Label htmlFor="report-year">Year</Label>
                    <select
                        id="report-year"
                        className={`${selectClass} min-w-32`}
                        value={props.year}
                        onChange={(e) =>
                            router.get(
                                monthly().url,
                                { ...query, year: e.target.value },
                                { preserveScroll: true },
                            )
                        }
                    >
                        {props.years.map((year) => (
                            <option key={year} value={year}>
                                {year}
                            </option>
                        ))}
                    </select>
                </div>
            </div>
            <ReportFilters
                url={monthly().url}
                filters={filters}
                practices={props.practices}
                employees={props.employees}
                showPeriod={false}
                extra={{ year: String(props.year) }}
            />

            <section
                className="min-w-0 rounded-2xl border border-border bg-card p-5"
                aria-labelledby="monthly-title"
            >
                <div className="mb-3 flex flex-wrap items-start justify-between gap-3">
                    <h2 id="monthly-title" className="text-base font-bold">
                        Monthly summary, {props.year}
                    </h2>
                    {props.canDownload && (
                        <ReportDownloads report="monthly" query={query} />
                    )}
                </div>
                <FigureTable
                    caption={`Monthly summary for ${props.year}`}
                    nameLabel="Month"
                    rows={props.months}
                    name={(r) => r.label}
                    total={{
                        ...props.total,
                        label: `Total ${props.year}`,
                        month: '',
                    }}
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
                            label: 'Failed',
                            value: (r) => count(r.failed),
                            numeric: true,
                        },
                        {
                            label: 'Pending',
                            value: (r) => count(r.pending),
                            numeric: true,
                        },
                        {
                            label: 'Success rate',
                            value: (r) => formatRate(r.successRate),
                            numeric: true,
                        },
                        {
                            label: 'Failure rate',
                            value: (r) => formatRate(r.failureRate),
                            numeric: true,
                        },
                    ]}
                />
            </section>
        </>
    );
}

MonthlyReport.layout = {
    breadcrumbs: [{ title: 'Reports', href: reportsIndex() }],
};
