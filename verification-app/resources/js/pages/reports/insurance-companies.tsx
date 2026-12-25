import { Head } from '@inertiajs/react';
import {
    periodQuery,
    ReportFilters,
} from '@/components/reports/report-filters';
import type { ReportFilterState } from '@/components/reports/report-filters';
import { ReportDownloads } from '@/components/reports/report-downloads';
import { FigureTable, formatRate } from '@/components/reports/summary-table';
import type { SummaryRow } from '@/components/reports/summary-table';
import { insuranceCompanies, index as reportsIndex } from '@/routes/reports';
import type { Option, PracticeOption } from '@/types/verification';

type Row = SummaryRow & {
    id: string;
    name: string;
    topFailureReason: string | null;
};

type Props = {
    filters: ReportFilterState;
    practices: PracticeOption[];
    employees: Option[];
    canDownload: boolean;
    rows: Row[];
};

const count = (value: number) => value.toLocaleString('en-US');

/**
 * Volume, failures, failure rate and the most common failure reason per insurance company.
 */
export default function InsuranceCompaniesReport(props: Props) {
    const { filters } = props;
    const query = {
        ...periodQuery(filters.period),
        ...(filters.practice ? { practice: filters.practice } : {}),
        ...(filters.employee ? { employee: filters.employee } : {}),
        ...(filters.form ? { form: filters.form } : {}),
    };

    return (
        <>
            <Head title="Insurance companies" />
            <ReportFilters
                url={insuranceCompanies().url}
                filters={filters}
                practices={props.practices}
                employees={props.employees}
            />
            <section
                className="min-w-0 rounded-2xl border border-border bg-card p-5"
                aria-labelledby="payers-title"
            >
                <div className="mb-3 flex flex-wrap items-start justify-between gap-3">
                    <h2 id="payers-title" className="text-base font-bold">
                        Insurance companies, {filters.period.label}
                    </h2>
                    {props.canDownload && (
                        <ReportDownloads
                            report="insurance-companies"
                            query={query}
                        />
                    )}
                </div>
                <FigureTable
                    caption="Figures by insurance company, busiest first"
                    nameLabel="Insurance company"
                    rows={props.rows}
                    name={(r) => r.name}
                    columns={[
                        {
                            label: 'Total',
                            value: (r) => count(r.total),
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
                            label: 'Failure rate',
                            value: (r) => formatRate(r.failureRate),
                            numeric: true,
                        },
                        {
                            label: 'Most common failure reason',
                            value: (r) => r.topFailureReason ?? '—',
                        },
                    ]}
                />
            </section>
        </>
    );
}

InsuranceCompaniesReport.layout = {
    breadcrumbs: [{ title: 'Reports', href: reportsIndex() }],
};
