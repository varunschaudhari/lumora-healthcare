<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Why a new PDF version was made.
 */
enum PdfReason: string
{
    use HasOptions;

    /** The verification's first PDF. */
    case First = 'first';

    /** What the PDF shows changed since the previous version (an edit, or a renamed practice or payer). */
    case Changed = 'changed';

    public function label(): string
    {
        return match ($this) {
            self::First => 'First PDF',
            self::Changed => 'Record changed',
        };
    }
}
