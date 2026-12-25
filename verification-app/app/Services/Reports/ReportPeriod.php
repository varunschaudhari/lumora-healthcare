<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * The dates a report covers: a day, a week (Monday to Sunday), a calendar
 * month, a year, or a custom range, always whole days in the reporting
 * timezone (US Central). A verification belongs to the period of its
 * verification date.
 */
final class ReportPeriod
{
    public const KINDS = ['day', 'week', 'month', 'year', 'custom'];

    /** The longest custom range, so one request can't ask for decades. */
    public const MAX_CUSTOM_DAYS = 1100;

    private function __construct(
        public readonly string $kind,
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
    ) {}

    /**
     * The day, week, month or year that contains the anchor date.
     */
    public static function of(string $kind, CarbonInterface $anchor): self
    {
        $day = self::date($anchor->format('Y-m-d'));

        return match ($kind) {
            'day' => new self('day', $day, $day),
            'week' => new self('week', $day->startOfWeek(CarbonInterface::MONDAY), $day->endOfWeek(CarbonInterface::SUNDAY)->startOfDay()),
            'month' => new self('month', $day->startOfMonth(), $day->endOfMonth()->startOfDay()),
            'year' => new self('year', $day->startOfYear(), $day->endOfYear()->startOfDay()),
            default => throw new InvalidArgumentException("Unknown period kind {$kind}."),
        };
    }

    public static function custom(string $from, string $to): self
    {
        $start = self::date($from);
        $end = self::date($to);

        if ($end->lessThan($start) || $start->diffInDays($end) + 1 > self::MAX_CUSTOM_DAYS) {
            throw new InvalidArgumentException('The custom range is not valid.');
        }

        return new self('custom', $start, $end);
    }

    /**
     * From validated request input: period, date (the anchor, default today)
     * and from/to for a custom range. Defaults to this month.
     *
     * @param  array<string, mixed>  $input
     */
    public static function fromInput(array $input): self
    {
        $kind = in_array($input['period'] ?? null, self::KINDS, true) ? (string) $input['period'] : 'month';

        if ($kind === 'custom' && ! empty($input['from']) && ! empty($input['to'])) {
            return self::custom((string) $input['from'], (string) $input['to']);
        }

        $anchor = ! empty($input['date']) ? self::date((string) $input['date']) : self::today();

        return self::of($kind === 'custom' ? 'month' : $kind, $anchor);
    }

    /**
     * Today in the reporting timezone.
     */
    public static function today(): CarbonImmutable
    {
        return self::date(now((string) config('lumora.report_timezone'))->format('Y-m-d'));
    }

    /**
     * The period just before this one, of the same kind: the previous day,
     * week, month or year, or for a custom range the same number of days
     * immediately before it.
     */
    public function previous(): self
    {
        return match ($this->kind) {
            'day' => self::of('day', $this->start->subDay()),
            'week' => self::of('week', $this->start->subWeek()),
            'month' => self::of('month', $this->start->subMonthNoOverflow()),
            'year' => self::of('year', $this->start->subYear()),
            default => new self('custom', $this->start->subDays($this->days()), $this->start->subDay()),
        };
    }

    /**
     * The period just after this one, of the same kind.
     */
    public function next(): self
    {
        return match ($this->kind) {
            'day' => self::of('day', $this->start->addDay()),
            'week' => self::of('week', $this->start->addWeek()),
            'month' => self::of('month', $this->start->addMonthNoOverflow()),
            'year' => self::of('year', $this->start->addYear()),
            default => new self('custom', $this->end->addDay(), $this->end->addDays($this->days())),
        };
    }

    public function days(): int
    {
        return (int) $this->start->diffInDays($this->end) + 1;
    }

    /**
     * The last day that has happened: the period's end, or today if the period runs into the future.
     */
    public function elapsedEnd(): CarbonImmutable
    {
        $today = self::today();

        return $this->end->greaterThan($today) ? $today : $this->end;
    }

    public function startsAfterToday(): bool
    {
        return $this->start->greaterThan(self::today());
    }

    /**
     * How the trend chart groups days: by day for a week or month, by month
     * for a year, and for a custom range by day, week or month depending on
     * its length. A single day has no trend.
     */
    public function granularity(): ?string
    {
        return match (true) {
            $this->kind === 'day' => null,
            $this->kind === 'year' => 'month',
            $this->kind !== 'custom', $this->days() <= 31 => 'day',
            $this->days() <= 366 => 'week',
            default => 'month',
        };
    }

    /**
     * The period's bounds as timestamps (start of the first day to the end of
     * the last, in the reporting timezone), for columns that hold a time.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function instants(): array
    {
        $tz = (string) config('lumora.report_timezone');

        return [
            CarbonImmutable::parse($this->start->format('Y-m-d'), $tz)->startOfDay()->utc(),
            CarbonImmutable::parse($this->end->format('Y-m-d'), $tz)->endOfDay()->utc(),
        ];
    }

    public function label(): string
    {
        return match ($this->kind) {
            'day' => $this->start->format('D, M j, Y'),
            'week' => 'Week of '.$this->start->format('M j, Y'),
            'month' => $this->start->format('F Y'),
            'year' => $this->start->format('Y'),
            default => $this->start->format('Y') === $this->end->format('Y')
                ? $this->start->format('M j').' to '.$this->end->format('M j, Y')
                : $this->start->format('M j, Y').' to '.$this->end->format('M j, Y'),
        };
    }

    /**
     * The query string that selects this period.
     *
     * @return array<string, string>
     */
    public function query(): array
    {
        return $this->kind === 'custom'
            ? ['period' => 'custom', 'from' => $this->start->format('Y-m-d'), 'to' => $this->end->format('Y-m-d')]
            : ['period' => $this->kind, 'date' => $this->start->format('Y-m-d')];
    }

    /**
     * For the page: kind, label, dates, and the previous and next periods.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind,
            'label' => $this->label(),
            'start' => $this->start->format('Y-m-d'),
            'end' => $this->end->format('Y-m-d'),
            'previous' => ['label' => $this->previous()->label(), 'query' => $this->previous()->query()],
            'next' => $this->next()->startsAfterToday() ? null : ['label' => $this->next()->label(), 'query' => $this->next()->query()],
        ];
    }

    private static function date(string $ymd): CarbonImmutable
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $ymd, 'UTC');

        if (! $date instanceof CarbonImmutable || $date->format('Y-m-d') !== $ymd) {
            throw new InvalidArgumentException("Not a date: {$ymd}.");
        }

        return $date;
    }
}
