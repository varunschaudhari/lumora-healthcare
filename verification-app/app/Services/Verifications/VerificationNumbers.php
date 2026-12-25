<?php

namespace App\Services\Verifications;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Hands out record numbers such as VER-2026-001234: one sequence per year,
 * in the reporting timezone.
 *
 * The year's sequence row stays locked until the surrounding transaction
 * ends, so two saves at the same moment can never get the same number, and a
 * save that is rolled back gives its number back. Call it inside the
 * transaction that creates the record.
 */
final class VerificationNumbers
{
    public function next(?CarbonInterface $at = null): string
    {
        $at ??= now();
        $year = (int) $at->copy()->setTimezone((string) config('lumora.report_timezone'))->format('Y');

        return DB::transaction(function () use ($year): string {
            // One statement that creates the year's row or adds one to it, taking an
            // exclusive row lock straight away. (Reading the row first and then
            // locking it lets two saves deadlock.) LAST_INSERT_ID(expr) hands the new
            // value back on this connection only.
            DB::statement(
                'INSERT INTO verification_number_sequences (year, last_number) VALUES (?, LAST_INSERT_ID(1))'
                .' ON DUPLICATE KEY UPDATE last_number = LAST_INSERT_ID(last_number + 1)',
                [$year],
            );

            return self::format($year, (int) DB::scalar('SELECT LAST_INSERT_ID()'));
        });
    }

    public static function format(int $year, int $number): string
    {
        return sprintf('VER-%d-%06d', $year, $number);
    }
}
