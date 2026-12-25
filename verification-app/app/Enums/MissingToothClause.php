<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Whether the plan's missing tooth clause applies.
 */
enum MissingToothClause: string
{
    use HasOptions;

    case Applies = 'applies';
    case DoesNotApply = 'does_not_apply';
    case NotStated = 'not_stated';

    public function label(): string
    {
        return match ($this) {
            self::Applies => 'Applies',
            self::DoesNotApply => 'Does not apply',
            self::NotStated => 'Not stated by payer',
        };
    }
}
