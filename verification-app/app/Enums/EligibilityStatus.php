<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * What the payer said about the patient's coverage. A confirmed terminated policy is a Completed verification with eligibility Terminated.
 */
enum EligibilityStatus: string
{
    use HasOptions;

    case Active = 'active';
    case Inactive = 'inactive';
    case Terminated = 'terminated';
    case NotYetEffective = 'not_yet_effective';
    case Unknown = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Inactive => 'Inactive',
            self::Terminated => 'Terminated',
            self::NotYetEffective => 'Not yet effective',
            self::Unknown => 'Unknown',
        };
    }
}
