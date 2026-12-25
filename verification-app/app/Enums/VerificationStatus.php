<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * How the verification went. Separate from what the payer said about coverage (EligibilityStatus).
 */
enum VerificationStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case Pending = 'pending';
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Pending => 'Pending',
            self::Completed => 'Completed',
            self::Failed => 'Failed',
        };
    }
}
