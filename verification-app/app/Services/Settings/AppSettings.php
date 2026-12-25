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

    public const DUE_LEAD_DAYS = 'worklist.due_lead_days';

    /** The most working days before the date of service a verification can be due. */
    public const MAX_DUE_LEAD_DAYS = 10;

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
     * How many working days before its date of service a verification is due.
     */
    public function dueLeadDays(): int
    {
        $stored = Setting::query()->find(self::DUE_LEAD_DAYS)?->value;
        $days = is_numeric($stored) ? (int) $stored : (int) config('lumora.worklist.due_lead_days');

        return max(0, min(self::MAX_DUE_LEAD_DAYS, $days));
    }

    public function setDueLeadDays(int $days, User $actor): void
    {
        $before = $this->dueLeadDays();
        $after = max(0, min(self::MAX_DUE_LEAD_DAYS, $days));

        if ($before === $after) {
            return;
        }

        Setting::query()->updateOrCreate(['key' => self::DUE_LEAD_DAYS], ['value' => $after, 'updated_by' => $actor->getKey()]);

        $this->audit->record('setting.changed', null, null, [
            self::DUE_LEAD_DAYS => ['old' => $before, 'new' => $after],
        ], ['key' => self::DUE_LEAD_DAYS], $actor);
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
