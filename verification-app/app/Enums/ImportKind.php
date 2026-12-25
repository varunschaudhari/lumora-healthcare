<?php

namespace App\Enums;

/**
 * What a spreadsheet import creates:
 *
 * - history: past verifications from the old Google Sheets (admins only),
 *   with their outcomes;
 * - schedule: a practice's upcoming appointments, each a Pending
 *   verification for the worklist (admins, and staff for their practices).
 */
enum ImportKind: string
{
    case History = 'history';
    case Schedule = 'schedule';

    public function label(): string
    {
        return match ($this) {
            self::History => 'Verification history',
            self::Schedule => 'Appointment schedule',
        };
    }
}
