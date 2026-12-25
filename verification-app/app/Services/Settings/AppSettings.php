<?php

namespace App\Services\Settings;

use App\Models\Setting;
use App\Models\User;
use App\Services\Audit\AuditLogger;

/**
 * App-wide settings stored in the settings table, with a default from
 * config/lumora.php until an admin changes them. Every change is audited.
 */
final class AppSettings
{
    public const WORKING_DAYS = 'reports.working_days';

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * The ISO weekday numbers (1 = Monday … 7 = Sunday) that count as working days.
     *
     * @return list<int>
     */
    public function workingDays(): array
    {
        $stored = Setting::query()->find(self::WORKING_DAYS)?->value;
        $days = is_array($stored) ? $stored : (array) config('lumora.reports.working_days');

        return self::normaliseDays($days);
    }

    /**
     * @param  array<int|string>  $days
     */
    public function setWorkingDays(array $days, User $actor): void
    {
        $before = $this->workingDays();
        $after = self::normaliseDays($days);

        if ($before === $after) {
            return;
        }

        Setting::query()->updateOrCreate(['key' => self::WORKING_DAYS], ['value' => $after, 'updated_by' => $actor->getKey()]);

        $this->audit->record('setting.changed', null, null, [
            self::WORKING_DAYS => ['old' => $before, 'new' => $after],
        ], ['key' => self::WORKING_DAYS], $actor);
    }

    /**
     * @param  array<mixed>  $days
     * @return list<int>
     */
    private static function normaliseDays(array $days): array
    {
        $days = array_values(array_unique(array_filter(array_map('intval', $days), fn (int $day): bool => $day >= 1 && $day <= 7)));
        sort($days);

        return $days;
    }
}
