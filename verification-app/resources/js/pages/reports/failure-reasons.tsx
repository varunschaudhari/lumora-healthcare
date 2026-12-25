import { Head, Link } from '@inertiajs/react';
import { BarList } from '@/components/charts/bar-list';
import type { BarItem } from '@/components/charts/bar-list';
import { ChartCard, DataTable } from '@/components/charts/chart-card';
import {
    periodQuery,
    ReportFilters,
} from '@/components/reports/report-filters';
import type { ReportFilterState } from '@/components/reports/report-filters';
import { VerificationResults } from '@/components/verification/verification-results';
import { failureReasons, index as reportsIndex } from '@/routes/reports';
import type {
    Option,
    Paginated,
    PracticeOption,
    VerificationRow,
} from '@/types/verification';

type Props = {
    filters: ReportFilterState;
    practices: PracticeOption[];
    employees: Option[];
    reasons: BarItem[];
    reason: string | null;
    records: Paginated<VerificationRow>;
};

/**
 * Failed verifications by reason, and the records behind each reason.
 */
export default function FailureReasonsReport(props: Props) {
    const { filters } = props;
    const query: Record<string, string> = {
        ...periodQuery(filters.period),
        ...(filters.practice ? { practice: filters.practice } : {}),
        ...(filters.employee ? { employee: filters.employee } : {}),
        ...(filters.form ? { form: filters.form } : {}),
    };
    const total = props.reasons.reduce((sum, item) => sum + item.count, 0);
    const chosen = props.reasons.find((item) => item.value === props.reason);

    return (
        <>
            <Head title="Failure reasons" />
            <ReportFilters
                url={failureReasons().url}
                filters={filters}
                practices={props.practices}
                employees={props.employees}
                extra={props.reason ? { reason: props.reason } : {}}
            />
            <ChartCard
                className="mb-6"
                title={`Failure reasons, ${filters.period.label}`}
                subtitle={`${total.toLocaleString('en-US')} failed. Choose a reason to list its verifications.`}
                table={
                    <DataTable
                        caption="Failure reasons"
                        columns={['Reason', 'Failed', 'Share']}
                        rows={props.reasons.map((item) => [
                            item.label,
                            item.count,
                            `${item.share.toFixed(1)}%`,
                        ])}
                    />
                }
            >
                {props.reasons.length === 0 ? (
                    <p className="py-10 text-center text-sm text-muted-foreground">
                        No failed verifications in this period.
                    </p>
                ) : (
                    <BarList
                        items={props.reasons}
                        color="var(--chart-2)"
                        shareOf="of failed"
                        href={(item) =>
                            failureReasons({
                                query: { ...query, reason: item.value },
                            }).url
                        }
                    />
                )}
            </ChartCard>

            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-base font-bold">
                    {chosen
                        ? `Failed: ${chosen.label}`
                        : 'All failed verifications'}
                </h2>
                {props.reason && (
                    <Link
                        href={failureReasons({ query })}
                        className="text-sm font-semibold text-[#14625F] underline-offset-2 hover:underline"
                    >
                        Show every reason
                    </Link>
                )}
            </div>
            <VerificationResults
                records={props.records}
                emptyMessage="No failed verifications match."
            />
        </>
    );
}

FailureReasonsReport.layout = {
    breadcrumbs: [{ title: 'Reports', href: reportsIndex() }],
};
