<?php

namespace Tests\Feature\Reports;

use App\Services\Reports\ReportPeriod;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Report periods: whole days in US Central time, weeks from Monday to
 * Sunday, and the previous period of the same kind.
 */
class ReportPeriodTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // 11:30 pm Thursday 24 December in Chicago is already the 25th in UTC.
        $this->travelTo(CarbonImmutable::parse('2026-12-24 23:30', 'America/Chicago'));
    }

    public function test_today_follows_us_central_time(): void
    {
        $this->assertSame('2026-12-24', ReportPeriod::today()->format('Y-m-d'));
        $this->assertSame('December 2026', ReportPeriod::fromInput([])->label());
    }

    public function test_each_kind_covers_whole_days(): void
    {
        $anchor = CarbonImmutable::create(2026, 12, 24);

        $week = ReportPeriod::of('week', $anchor);
        $this->assertSame(['2026-12-21', '2026-12-27'], [$week->start->format('Y-m-d'), $week->end->format('Y-m-d')]);
        $this->assertSame('Week of Dec 21, 2026', $week->label());

        $month = ReportPeriod::of('month', $anchor);
        $this->assertSame(['2026-12-01', '2026-12-31', 31], [$month->start->format('Y-m-d'), $month->end->format('Y-m-d'), $month->days()]);
        $this->assertSame('2026-12-24', $month->elapsedEnd()->format('Y-m-d'));

        $this->assertSame('Thu, Dec 24, 2026', ReportPeriod::of('day', $anchor)->label());
        $this->assertSame(['2026-01-01', '2026-12-31'], [ReportPeriod::of('year', $anchor)->start->format('Y-m-d'), ReportPeriod::of('year', $anchor)->end->format('Y-m-d')]);
    }

    public function test_the_previous_and_next_periods(): void
    {
        $march = ReportPeriod::of('month', CarbonImmutable::create(2026, 3, 31));
        $this->assertSame('February 2026', $march->previous()->label());
        $this->assertSame('April 2026', $march->next()->label());

        $custom = ReportPeriod::custom('2026-12-10', '2026-12-16');
        $this->assertSame(['2026-12-03', '2026-12-09'], [$custom->previous()->start->format('Y-m-d'), $custom->previous()->end->format('Y-m-d')]);
        $this->assertSame('Dec 10 to Dec 16, 2026', $custom->label());

        // Next month hasn't started, so there is no "next" to go to.
        $this->assertNull(ReportPeriod::of('month', CarbonImmutable::create(2026, 12, 1))->toArray()['next']);
    }

    public function test_how_the_trend_groups_days(): void
    {
        $this->assertNull(ReportPeriod::of('day', CarbonImmutable::create(2026, 12, 1))->granularity());
        $this->assertSame('day', ReportPeriod::of('month', CarbonImmutable::create(2026, 12, 1))->granularity());
        $this->assertSame('month', ReportPeriod::of('year', CarbonImmutable::create(2026, 12, 1))->granularity());
        $this->assertSame('week', ReportPeriod::custom('2026-01-01', '2026-06-30')->granularity());
        $this->assertSame('month', ReportPeriod::custom('2024-01-01', '2026-06-30')->granularity());
    }

    public function test_timestamps_span_the_central_time_day(): void
    {
        [$from, $to] = ReportPeriod::of('day', CarbonImmutable::create(2026, 12, 24))->instants();

        $this->assertSame('2026-12-24 06:00:00', $from->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-25 05:59:59', $to->format('Y-m-d H:i:s'));
    }

    public function test_bad_ranges_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ReportPeriod::custom('2020-01-01', '2026-12-31');
    }
}
