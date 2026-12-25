<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Short or full verification form.
 */
enum FormType: string
{
    use HasOptions;

    case Short = 'short';
    case Full = 'full';

    public function label(): string
    {
        return match ($this) {
            self::Short => 'Short form',
            self::Full => 'Full form',
        };
    }
}
