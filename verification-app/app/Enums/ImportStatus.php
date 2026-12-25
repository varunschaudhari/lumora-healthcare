<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Where an import is: uploaded (columns to match), checking, checked
 * (duplicates to decide), importing, then completed, failed or cancelled.
 */
enum ImportStatus: string
{
    use HasOptions;

    case Uploaded = 'uploaded';
    case Checking = 'checking';
    case Checked = 'checked';
    case Importing = 'importing';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Uploaded => 'Match the columns',
            self::Checking => 'Checking rows',
            self::Checked => 'Ready to review',
            self::Importing => 'Importing',
            self::Completed => 'Completed',
            self::Failed => 'Failed',
            self::Cancelled => 'Cancelled',
        };
    }

    /**
     * Whether the mapping and the check can still change.
     */
    public function isOpen(): bool
    {
        return in_array($this, [self::Uploaded, self::Checked], true);
    }
}
