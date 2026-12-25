<?php

namespace Tests\Feature\Reports;

use App\Models\User;
use App\Services\Reports\DashboardMetrics;
use App\Services\Reports\ReportFilters;
use App\Services\Reports\ReportPeriod;
use Carbon\CarbonImmutable;

/**
 * Each metric equals a hand-counted result on the fixed data set in
 * ReportTestCase. The expected numbers are written out here.
 */
class DashboardMetricsTest extends ReportTestCase
{
    private function metrics(User $as): DashboardMetrics
    {
        $this->actingAs($as);

        return app(DashboardMetrics::class);
    }

    private function december(?string $practice = null, ?string $employee = null, ?string $form = null): ReportFilters
    {
        return new ReportFilters(ReportPeriod::of('month', CarbonImmutable::create(2026, 12, 24)), $practice, $employee, $form);
    }

    public function test_the_summary_matches_the_hand_count(): void
    {
        // The employee's practices (A and B): records 1-7. The draft (8) and practice C (9) are left out.
        $this->assertSame([
            'total' => 7, 'short' => 5, 'full' => 2,
            'completed' => 3, 'failed' => 3, 'pending' => 1,
            'successRate' => 50.0, 'failureRate' => 50.0,
        ], $this->metrics($this->employee)->summary($this->december())->toArray());

        // An admin also sees practice C (record 9): 4 completed of 7 finished.
        $this->assertSame([
            'total' => 8, 'short' => 6, 'full' => 2,
            'completed' => 4, 'failed' => 3, 'pending' => 1,
            'successRate' => 57.1, 'failureRate' => 42.9,
        ], $this->metrics($this->admin)->summary($this->december())->toArray());
    }

    public function test_drafts_are_left_out_and_the_success_rate_ignores_pending(): void
    {
        $summary = $this->metrics($this->employee)->summary($this->december(practice: $this->practiceB->id));

        // Practice B: 2 failed and 1 pending. The pending one isn't in the rate: 0 of 2 finished succeeded.
        $this->assertSame(3, $summary->total());
        $this->assertSame(0.0, $summary->successRate());
        $this->assertSame(100.0, $summary->failureRate());

        // Only the draft on Dec 5: nothing counted, and no rate rather than 0%.
        $draftDay = new ReportFilters(ReportPeriod::of('day', CarbonImmutable::create(2026, 12, 5)));
        $empty = $this->metrics($this->employee)->summary($draftDay);
        $this->assertSame(0, $empty->total());
        $this->assertNull($empty->successRate());
    }

    public function test_the_previous_period_and_the_change(): void
    {
        $comparison = $this->metrics($this->employee)->comparison($this->december());

        // November: records 10 (completed) and 11 (failed).
        $this->assertSame(['total' => 2, 'short' => 2, 'full' => 0, 'completed' => 1, 'failed' => 1, 'pending' => 0, 'successRate' => 50.0, 'failureRate' => 50.0], $comparison['previous']->toArray());

        $change = $comparison['current']->changeFrom($comparison['previous']);
        $this->assertSame(250.0, $change['total']);       // 2 → 7
        $this->assertSame(200.0, $change['completed']);   // 1 → 3
        $this->assertNull($change['full']);                // 0 → 2: no percentage from zero
        $this->assertSame(0.0, $change['successRate']);    // 50% → 50%, in percentage points
    }

    public function test_failure_reasons_and_eligibility_results(): void
    {
        $metrics = $this->metrics($this->employee);

        $this->assertSame([
            ['value' => 'payer_unavailable', 'label' => 'Insurance company unavailable', 'count' => 2, 'share' => 66.7],
            ['value' => 'patient_not_found', 'label' => 'Unable to locate patient', 'count' => 1, 'share' => 33.3],
        ], $metrics->failureReasons($this->december()));

        $this->assertSame([
            ['value' => 'active', 'label' => 'Active', 'count' => 2, 'share' => 66.7],
            ['value' => 'terminated', 'label' => 'Terminated', 'count' => 1, 'share' => 33.3],
        ], $metrics->eligibility($this->december()));
    }

    public function test_figures_by_practice_employee_and_insurance_company(): void
    {
        $metrics = $this->metrics($this->employee);
        $rows = fn (array $rows): array => array_map(fn (array $row): array => [$row['name'], $row['summary']->total(), $row['summary']->completed, $row['summary']->failed, $row['summary']->pending, $row['summary']->successRate()], $rows);

        $this->assertSame([
            ['Practice A (Demo)', 4, 3, 1, 0, 75.0],
            ['Practice B (Demo)', 3, 0, 2, 1, 0.0],
        ], $rows($metrics->byPractice($this->december())));

        $this->assertSame([
            ['Employee One', 4, 2, 1, 1, 66.7],
            ['Employee Two', 3, 1, 2, 0, 33.3],
        ], $rows($metrics->byEmployee($this->december())));

        $payers = $metrics->byInsuranceCompany($this->december());
        $this->assertSame([
            ['Payer One (Demo)', 4, 2, 2, 0, 50.0],
            ['Payer Two (Demo)', 3, 1, 1, 1, 50.0],
        ], $rows($payers));
        $this->assertSame(['Insurance company unavailable', 'Unable to locate patient'], array_column($payers, 'topFailureReason'));
    }

    public function test_the_filters_narrow_every_figure(): void
    {
        $this->assertSame(3, $this->metrics($this->employee)->summary($this->december(practice: $this->practiceB->id))->total());
        $this->assertSame(2, $this->metrics($this->employee)->summary($this->december(form: 'full'))->total());
        // Records 3, 5, 6 and 9 were verified by Employee Two.
        $this->assertSame(4, $this->metrics($this->admin)->summary($this->december(employee: $this->colleague->id))->total());
    }

    public function test_the_trend_counts_each_day_up_to_today(): void
    {
        $trend = $this->metrics($this->employee)->trend($this->december());

        $this->assertCount(24, $trend);
        $this->assertSame(['key' => '2026-12-01', 'label' => 'Dec 1', 'completed' => 1, 'failed' => 0], $trend[0]);
        $this->assertSame(['key' => '2026-12-10', 'label' => 'Dec 10', 'completed' => 1, 'failed' => 1], $trend[9]);
        $this->assertSame(3, array_sum(array_column($trend, 'completed')));
        $this->assertSame(3, array_sum(array_column($trend, 'failed')));

        $year = $this->metrics($this->employee)->trend(new ReportFilters(ReportPeriod::of('year', CarbonImmutable::create(2026, 6, 1))));
        $this->assertCount(12, $year);
        $this->assertSame(['key' => '2026-11-01', 'label' => 'Nov 2026', 'completed' => 1, 'failed' => 1], $year[10]);
    }

    public function test_productivity_counts_failed_attempts_and_working_days(): void
    {
        // Dec 1-24, Monday to Saturday: 24 days less 3 Sundays.
        $everyone = $this->metrics($this->admin)->productivity($this->december());
        $this->assertSame(21, $everyone['workingDays']);

        $rows = array_map(fn (array $row): array => [
            $row['name'], $row['summary']->total(), $row['summary']->short, $row['summary']->full,
            $row['summary']->completed, $row['failedAttempts'], $row['summary']->pending, $row['perWorkingDay'],
        ], $everyone['rows']);
        $this->assertSame([
            // Employee One: records 1, 2, 4, 7; failed attempts on records 1 and 4.
            ['Employee One', 4, 4, 0, 2, 2, 1, 0.2],
            // Employee Two: records 3, 5, 6, 9; failed attempts on records 5, 6 and 9.
            ['Employee Two', 4, 2, 2, 2, 3, 0, 0.2],
        ], $rows);

        // Only one employee: their own row, and their records per working day.
        $mine = $this->metrics($this->employee)->productivity($this->december(), $this->employee->id);
        $this->assertSame(['Employee One'], array_column($mine['rows'], 'name'));
        $this->assertCount(21, $mine['daily']);
        $this->assertSame(4, array_sum(array_column($mine['daily'], 'count')));
        $this->assertSame(['date' => '2026-12-01', 'label' => 'Tue Dec 1', 'workingDay' => true, 'count' => 1], $mine['daily'][0]);
    }

    public function test_the_monthly_summary(): void
    {
        $months = $this->metrics($this->employee)->monthly(new ReportFilters(ReportPeriod::of('month', CarbonImmutable::create(2026, 12, 1))), 2026);

        $this->assertCount(12, $months);
        $totals = array_map(fn (array $month): int => $month['summary']->total(), $months);
        $this->assertSame([1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 2, 7], $totals);
        $this->assertSame('January 2026', $months[0]['label']);
        $this->assertSame(['total' => 7, 'short' => 5, 'full' => 2, 'completed' => 3, 'failed' => 3, 'pending' => 1, 'successRate' => 50.0, 'failureRate' => 50.0], $months[11]['summary']->toArray());
    }
}
