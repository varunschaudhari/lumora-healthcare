<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;

/**
 * The downloadable reports as plain tables (a title, column names and rows),
 * built from DashboardMetrics: the same numbers the report pages show.
 * Rates are percentages to one decimal place, or null where nothing finished.
 */
final class ReportTables
{
    public const REPORTS = [
        'productivity' => 'Employee productivity',
        'monthly' => 'Monthly summary',
        'insurance-companies' => 'Insurance companies',
    ];

    public function __construct(private readonly DashboardMetrics $metrics) {}

    /**
     * @return array{title: string, period: string, columns: list<string>, rows: list<list<string|int|float|null>>}
     */
    public function build(string $report, ReportFilters $filters, int $year): array
    {
        return match ($report) {
            'productivity' => $this->productivity($filters),
            'monthly' => $this->monthly($filters, $year),
            default => $this->insuranceCompanies($filters),
        };
    }

    /**
     * @return array{title: string, period: string, columns: list<string>, rows: list<list<string|int|float|null>>}
     */
    private function productivity(ReportFilters $filters): array
    {
        $data = $this->metrics->productivity($filters, $filters->employeeId);
        $rows = [];
        foreach ($data['rows'] as $row) {
            $s = $row['summary'];
            $rows[] = [$row['name'], $s->total(), $s->short, $s->full, $s->completed, $row['failedAttempts'], $s->pending, $row['perWorkingDay'], $s->successRate()];
        }

        return [
            'title' => self::REPORTS['productivity'],
            'period' => $filters->period->label().' ('.$data['workingDays'].' working days so far)',
            'columns' => ['Employee', 'Total', 'Short', 'Full', 'Completed', 'Failed attempts', 'Pending', 'Per working day', 'Success rate (%)'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{title: string, period: string, columns: list<string>, rows: list<list<string|int|float|null>>}
     */
    private function monthly(ReportFilters $filters, int $year): array
    {
        $rows = [];
        foreach ($this->metrics->monthly($filters, $year) as $month) {
            $rows[] = [$month['label'], ...self::summaryCells($month['summary'])];
        }
        $yearTotal = $this->metrics->summary($filters->withPeriod(ReportPeriod::of('year', CarbonImmutable::create($year, 1, 1))));
        $rows[] = ['Total '.$year, ...self::summaryCells($yearTotal)];

        return [
            'title' => self::REPORTS['monthly'],
            'period' => (string) $year,
            'columns' => ['Month', 'Total', 'Short', 'Full', 'Completed', 'Failed', 'Pending', 'Success rate (%)', 'Failure rate (%)'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{title: string, period: string, columns: list<string>, rows: list<list<string|int|float|null>>}
     */
    private function insuranceCompanies(ReportFilters $filters): array
    {
        $rows = [];
        foreach ($this->metrics->byInsuranceCompany($filters) as $row) {
            $s = $row['summary'];
            $rows[] = [$row['name'], $s->total(), $s->completed, $s->failed, $s->pending, $s->failureRate(), $row['topFailureReason']];
        }

        return [
            'title' => self::REPORTS['insurance-companies'],
            'period' => $filters->period->label(),
            'columns' => ['Insurance company', 'Total', 'Completed', 'Failed', 'Pending', 'Failure rate (%)', 'Most common failure reason'],
            'rows' => $rows,
        ];
    }

    /**
     * @return list<int|float|null>
     */
    private static function summaryCells(Summary $s): array
    {
        return [$s->total(), $s->short, $s->full, $s->completed, $s->failed, $s->pending, $s->successRate(), $s->failureRate()];
    }
}
