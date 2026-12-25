<?php

namespace App\Services\Worklist;

use App\Services\Settings\AppSettings;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * When work is due, counted in working days (Settings) in US Central time.
 *
 * - A verification with a date of service is due a set number of working days
 *   before it (Settings, 2 to start). Due dates are never moved later: an
 *   appointment that's already close is simply due now, or overdue.
 * - Without a date of service, it's due the next working day after it was
 *   created.
 * - A failed verification is suggested for retry on the next working day.
 */
final class DueDates
{
    /** @var list<int>|null */
    private ?array $workingDays = null;

    private ?int $leadDays = null;

    public function __construct(private readonly AppSettings $settings) {}

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone())->startOfDay();
    }

    /**
     * The due date (Y-m-d) of an open verification.
     */
    public function dueOn(DateTimeInterface|string|null $dateOfService, DateTimeInterface $createdAt): string
    {
        if ($dateOfService !== null) {
            $day = self::day($dateOfService);
            for ($i = 0; $i < $this->leadDays(); $i++) {
                $day = $this->previousWorkingDay($day);
            }

            return $day->toDateString();
        }

        return $this->nextWorkingDay(CarbonImmutable::instance($createdAt)->setTimezone(self::timezone()))->toDateString();
    }

    /**
     * The first working day after the given day.
     */
    public function nextWorkingDay(DateTimeInterface|string|null $from = null): CarbonImmutable
    {
        $day = $from === null ? $this->today() : self::day($from);

        do {
            $day = $day->addDay();
        } while (! $this->isWorkingDay($day));

        return $day;
    }

    /**
     * The last working day before the given day.
     */
    public function previousWorkingDay(DateTimeInterface|string $from): CarbonImmutable
    {
        $day = self::day($from);

        do {
            $day = $day->subDay();
        } while (! $this->isWorkingDay($day));

        return $day;
    }

    public function isWorkingDay(DateTimeInterface $day): bool
    {
        $days = $this->workingDays();

        // Settings always keep at least one working day; treat an empty list as every day.
        return $days === [] || in_array((int) CarbonImmutable::instance($day)->isoWeekday(), $days, true);
    }

    /**
     * Forgets the settings read so far (after they change).
     */
    public function refresh(): void
    {
        $this->workingDays = null;
        $this->leadDays = null;
    }

    /**
     * @return list<int>
     */
    private function workingDays(): array
    {
        return $this->workingDays ??= $this->settings->workingDays();
    }

    private function leadDays(): int
    {
        return $this->leadDays ??= $this->settings->dueLeadDays();
    }

    /**
     * A calendar day, at midnight in Central time. Dates (Y-m-d) are taken as
     * they are; moments are converted to Central first.
     */
    private static function day(DateTimeInterface|string $value): CarbonImmutable
    {
        if (is_string($value)) {
            return CarbonImmutable::parse(substr($value, 0, 10), self::timezone())->startOfDay();
        }

        return CarbonImmutable::parse(CarbonImmutable::instance($value)->format('Y-m-d'), self::timezone())->startOfDay();
    }

    private static function timezone(): string
    {
        return (string) config('lumora.report_timezone');
    }
}
