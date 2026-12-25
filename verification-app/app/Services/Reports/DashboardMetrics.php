<?php

namespace App\Services\Reports;

use App\Enums\EligibilityStatus;
use App\Enums\FailureReason;
use App\Models\Client;
use App\Models\InsuranceCompany;
use App\Models\User;
use App\Models\VerificationRecord;
use App\Models\VerificationStatusHistory;
use App\Services\Settings\AppSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Every figure on the dashboard and in the reports, from one set of
 * queries and one set of formulas (Summary). Nothing is hard-coded: each
 * number is counted from saved records in the practices the user can see.
 *
 * Rules (docs/05-dashboard-and-reports.md):
 * - A verification belongs to the period of its verification date, in US Central time.
 * - Drafts are never counted. Records count by their current status.
 * - Success rate = Completed ÷ (Completed + Failed); Pending is left out.
 * - "Failed attempts" counts every change into Failed (status history), by
 *   the time it happened, so retries stay visible.
 * - "Employee" is who recorded the outcome (verified_by).
 */
final class DashboardMetrics
{
    public function __construct(private readonly AppSettings $settings) {}

    public function summary(ReportFilters $filters): Summary
    {
        return Summary::fromRows($this->counts($filters));
    }

    /**
     * This period and the one before it, for the comparison table and the cards' change figures.
     *
     * @return array{current: Summary, previous: Summary}
     */
    public function comparison(ReportFilters $filters): array
    {
        return [
            'current' => $this->summary($filters),
            'previous' => $this->summary($filters->withPeriod($filters->period->previous())),
        ];
    }

    /**
     * Completed and Failed per day, week or month, up to today. Empty for a
     * single day, which has no trend.
     *
     * @return list<array{key: string, label: string, completed: int, failed: int}>
     */
    public function trend(ReportFilters $filters): array
    {
        $period = $filters->period;
        $granularity = $period->granularity();

        if ($granularity === null || $period->startsAfterToday()) {
            return [];
        }

        $buckets = [];
        $cursor = match ($granularity) {
            'week' => $period->start->startOfWeek(CarbonImmutable::MONDAY),
            'month' => $period->start->startOfMonth(),
            default => $period->start,
        };
        while ($cursor->lessThanOrEqualTo($period->elapsedEnd())) {
            $key = $cursor->format('Y-m-d');
            $buckets[$key] = [
                'key' => $key,
                'label' => match ($granularity) {
                    'week' => 'Week of '.$cursor->format('M j'),
                    'month' => $cursor->format('M Y'),
                    default => $cursor->format('M j'),
                },
                'completed' => 0,
                'failed' => 0,
            ];
            $cursor = match ($granularity) {
                'week' => $cursor->addWeek(),
                'month' => $cursor->addMonthNoOverflow(),
                default => $cursor->addDay(),
            };
        }

        foreach ($this->counts($filters, ['verification_date']) as $row) {
            if (! in_array($row->status, ['completed', 'failed'], true)) {
                continue;
            }
            $date = CarbonImmutable::parse((string) $row->verification_date);
            $key = match ($granularity) {
                'week' => $date->startOfWeek(CarbonImmutable::MONDAY)->format('Y-m-d'),
                'month' => $date->startOfMonth()->format('Y-m-d'),
                default => $date->format('Y-m-d'),
            };
            if (isset($buckets[$key])) {
                $buckets[$key][$row->status] += (int) $row->n;
            }
        }

        return array_values($buckets);
    }

    /**
     * Failed verifications by failure reason, most common first, with each reason's share of all failed.
     *
     * @return list<array{value: string, label: string, count: int, share: float}>
     */
    public function failureReasons(ReportFilters $filters): array
    {
        $rows = $this->base($filters)->where('verification_records.status', 'failed')->toBase()
            ->select('failure_reason')->selectRaw('COUNT(*) as n')->groupBy('failure_reason')->get();

        return self::breakdown($rows, 'failure_reason', fn (string $value): string => FailureReason::tryFrom($value)?->label() ?? $value);
    }

    /**
     * Completed verifications by what the payer said about eligibility.
     * Shown apart from the success rate: an ineligible patient is still a
     * successful verification.
     *
     * @return list<array{value: string, label: string, count: int, share: float}>
     */
    public function eligibility(ReportFilters $filters): array
    {
        $rows = $this->base($filters)->where('verification_records.status', 'completed')->toBase()
            ->select('eligibility_status')->selectRaw('COUNT(*) as n')->groupBy('eligibility_status')->get();

        return self::breakdown($rows, 'eligibility_status', fn (string $value): string => EligibilityStatus::tryFrom($value)?->label() ?? $value);
    }

    /**
     * @return list<array{id: string, name: string, summary: Summary}>
     */
    public function byPractice(ReportFilters $filters): array
    {
        $summaries = $this->summariesBy($filters, 'client_id');
        $names = Client::query()->whereIn('id', array_keys($summaries))->pluck('name', 'id');

        return self::rows($summaries, $names);
    }

    /**
     * @return list<array{id: string, name: string, summary: Summary}>
     */
    public function byEmployee(ReportFilters $filters): array
    {
        $summaries = $this->summariesBy($filters, 'verified_by');
        $names = User::query()->whereIn('id', array_keys($summaries))->pluck('name', 'id');

        return self::rows($summaries, $names);
    }

    /**
     * Each insurance company's figures and its most common failure reason.
     *
     * @return list<array{id: string, name: string, summary: Summary, topFailureReason: string|null}>
     */
    public function byInsuranceCompany(ReportFilters $filters): array
    {
        $summaries = $this->summariesBy($filters, 'insurance_company_id');
        $names = InsuranceCompany::query()->whereIn('id', array_keys($summaries))->pluck('name', 'id');

        // Most common failure reason per company; ties go to the reason listed first.
        $reasons = $this->base($filters)->where('verification_records.status', 'failed')->toBase()
            ->select('insurance_company_id', 'failure_reason')->selectRaw('COUNT(*) as n')
            ->groupBy('insurance_company_id', 'failure_reason')->get();
        $order = array_flip(array_column(FailureReason::cases(), 'value'));
        $top = [];
        foreach ($reasons as $row) {
            $company = (string) $row->insurance_company_id;
            $current = $top[$company] ?? null;
            if ($current === null || (int) $row->n > $current['n']
                || ((int) $row->n === $current['n'] && ($order[$row->failure_reason] ?? 99) < ($order[$current['reason']] ?? 99))) {
                $top[$company] = ['reason' => (string) $row->failure_reason, 'n' => (int) $row->n];
            }
        }

        return array_map(fn (array $row): array => [
            ...$row,
            'topFailureReason' => isset($top[$row['id']]) ? (FailureReason::tryFrom($top[$row['id']]['reason'])?->label() ?? $top[$row['id']]['reason']) : null,
        ], self::rows($summaries, $names));
    }

    /**
     * Employee productivity: what each employee verified, their failed
     * attempts, and their average per working day (working days so far in
     * the period, from Settings). With $onlyEmployeeId, just that employee.
     *
     * @return array{
     *     rows: list<array{id: string, name: string, summary: Summary, failedAttempts: int, perWorkingDay: float|null}>,
     *     workingDays: int,
     *     daily: list<array{date: string, label: string, count: int, workingDay: bool}>
     * }
     */
    public function productivity(ReportFilters $filters, ?string $onlyEmployeeId = null): array
    {
        if ($onlyEmployeeId !== null) {
            $filters = $filters->withEmployee($onlyEmployeeId);
        }

        $summaries = $this->summariesBy($filters, 'verified_by');
        $attempts = $this->failedAttempts($filters);
        $ids = array_values(array_unique([...array_keys($summaries), ...array_keys($attempts)]));
        $names = User::query()->whereIn('id', $ids)->pluck('name', 'id');
        $workingDays = count(array_filter($this->days($filters->period), fn (array $day): bool => $day['workingDay']));

        $rows = [];
        foreach ($ids as $id) {
            $summary = $summaries[$id] ?? new Summary;
            $rows[] = [
                'id' => (string) $id,
                'name' => (string) ($names[$id] ?? 'Unknown'),
                'summary' => $summary,
                'failedAttempts' => $attempts[$id] ?? 0,
                'perWorkingDay' => $workingDays === 0 ? null : round($summary->total() / $workingDays, 1),
            ];
        }
        usort($rows, fn (array $a, array $b): int => [$b['summary']->total(), $a['name']] <=> [$a['summary']->total(), $b['name']]);

        // Records verified per day: every working day so far, plus any other day with work on it.
        $perDay = [];
        foreach ($this->counts($filters, ['verification_date']) as $row) {
            $date = (string) $row->verification_date;
            $perDay[$date] = ($perDay[$date] ?? 0) + (int) $row->n;
        }
        $daily = [];
        foreach ($this->days($filters->period) as $day) {
            $count = $perDay[$day['date']] ?? 0;
            if ($day['workingDay'] || $count > 0) {
                $daily[] = [...$day, 'count' => $count];
            }
        }

        return ['rows' => $rows, 'workingDays' => $workingDays, 'daily' => $daily];
    }

    /**
     * One row per month of the year (up to this month in the current year), with all the headline figures.
     *
     * @return list<array{month: string, label: string, summary: Summary}>
     */
    public function monthly(ReportFilters $filters, int $year): array
    {
        $period = ReportPeriod::of('year', CarbonImmutable::create($year, 1, 1));
        $rowsByMonth = [];
        foreach ($this->counts($filters->withPeriod($period), ['verification_date']) as $row) {
            $rowsByMonth[substr((string) $row->verification_date, 0, 7)][] = $row;
        }

        $months = [];
        $last = $period->elapsedEnd();
        for ($month = $period->start; $month->lessThanOrEqualTo($last); $month = $month->addMonthNoOverflow()) {
            $key = $month->format('Y-m');
            $months[] = ['month' => $key, 'label' => $month->format('F Y'), 'summary' => Summary::fromRows($rowsByMonth[$key] ?? [])];
        }

        return $months;
    }

    /**
     * The failed verifications behind the failure-reasons figures, for the
     * drill-down list; with a reason, only those.
     *
     * @return Builder<VerificationRecord>
     */
    public function failedRecords(ReportFilters $filters, ?string $reason = null): Builder
    {
        return $this->base($filters)
            ->where('verification_records.status', 'failed')
            ->when($reason, fn (Builder $q, string $value) => $q->where('verification_records.failure_reason', $value));
    }

    /**
     * Each day of the period up to today, and whether it is a working day.
     *
     * @return list<array{date: string, label: string, workingDay: bool}>
     */
    public function days(ReportPeriod $period): array
    {
        if ($period->startsAfterToday()) {
            return [];
        }

        $working = $this->settings->workingDays();
        $days = [];
        for ($day = $period->start; $day->lessThanOrEqualTo($period->elapsedEnd()); $day = $day->addDay()) {
            $days[] = ['date' => $day->format('Y-m-d'), 'label' => $day->format('D M j'), 'workingDay' => in_array($day->isoWeekday(), $working, true)];
        }

        return $days;
    }

    /**
     * Records in the period, drafts left out, with the filters applied. The
     * record's practice scope limits it to practices the user can see.
     *
     * @return Builder<VerificationRecord>
     */
    private function base(ReportFilters $filters): Builder
    {
        return VerificationRecord::query()
            ->where('verification_records.status', '!=', 'draft')
            ->whereBetween('verification_records.verification_date', [
                $filters->period->start->format('Y-m-d'),
                $filters->period->end->format('Y-m-d'),
            ])
            ->when($filters->practiceId, fn (Builder $q, string $id) => $q->where('verification_records.client_id', $id))
            ->when($filters->employeeId, fn (Builder $q, string $id) => $q->where('verification_records.verified_by', $id))
            ->when($filters->formType, fn (Builder $q, string $form) => $q->where('verification_records.form_type', $form));
    }

    /**
     * Counts grouped by status and form type, and by any extra columns.
     *
     * @param  list<string>  $groupBy
     * @return Collection<int, \stdClass> rows of the grouped columns, status, form_type and n
     */
    private function counts(ReportFilters $filters, array $groupBy = []): Collection
    {
        $columns = [...$groupBy, 'status', 'form_type'];

        /** @var Collection<int, \stdClass> $rows */
        $rows = $this->base($filters)->toBase()->select($columns)->selectRaw('COUNT(*) as n')->groupBy($columns)->get();

        return $rows;
    }

    /**
     * A Summary for each value of one column.
     *
     * @return array<string, Summary>
     */
    private function summariesBy(ReportFilters $filters, string $column): array
    {
        $grouped = [];
        foreach ($this->counts($filters, [$column]) as $row) {
            $grouped[(string) $row->{$column}][] = $row;
        }

        return array_map(fn (array $rows): Summary => Summary::fromRows($rows), $grouped);
    }

    /**
     * Changes into Failed in the period, per employee who made them. Each
     * retry counts, even if the record was later completed.
     *
     * @return array<string, int>
     */
    private function failedAttempts(ReportFilters $filters): array
    {
        [$from, $to] = $filters->period->instants();

        /** @var array<string, int> $counts */
        $counts = VerificationStatusHistory::query()
            ->where('to_status', 'failed')
            ->whereBetween('changed_at', [$from, $to])
            ->whereNotNull('changed_by')
            ->when($filters->practiceId, fn (Builder $q, string $id) => $q->where('client_id', $id))
            ->when($filters->employeeId, fn (Builder $q, string $id) => $q->where('changed_by', $id))
            ->when($filters->formType, fn (Builder $q, string $form) => $q->whereIn(
                'verification_id',
                VerificationRecord::query()->select('id')->where('form_type', $form),
            ))
            ->toBase()
            ->select('changed_by')->selectRaw('COUNT(*) as n')->groupBy('changed_by')
            ->pluck('n', 'changed_by')
            ->map(fn ($n): int => (int) $n)
            ->all();

        return $counts;
    }

    /**
     * @param  Collection<int, \stdClass>  $rows
     * @param  callable(string): string  $label
     * @return list<array{value: string, label: string, count: int, share: float}>
     */
    private static function breakdown(Collection $rows, string $column, callable $label): array
    {
        $total = (int) $rows->sum(fn ($row): int => (int) $row->n);
        $items = [];
        foreach ($rows as $row) {
            $value = (string) ($row->{$column} ?? 'not_stated');
            $items[] = [
                'value' => $value,
                'label' => $row->{$column} === null ? 'Not stated' : $label($value),
                'count' => (int) $row->n,
                'share' => $total === 0 ? 0.0 : round((int) $row->n / $total * 100, 1),
            ];
        }
        usort($items, fn (array $a, array $b): int => [$b['count'], $a['label']] <=> [$a['count'], $b['label']]);

        return $items;
    }

    /**
     * @param  array<string, Summary>  $summaries
     * @param  Collection<array-key, mixed>  $names
     * @return list<array{id: string, name: string, summary: Summary}>
     */
    private static function rows(array $summaries, Collection $names): array
    {
        $rows = [];
        foreach ($summaries as $id => $summary) {
            $rows[] = ['id' => (string) $id, 'name' => (string) ($names[$id] ?? ($id === '' ? 'Not chosen' : 'Unknown')), 'summary' => $summary];
        }
        usort($rows, fn (array $a, array $b): int => [$b['summary']->total(), $a['name']] <=> [$a['summary']->total(), $b['name']]);

        return $rows;
    }
}
