<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * The patient's relationship to the subscriber (policy holder).
 */
enum Relationship: string
{
    use HasOptions;

    case Self = 'self';
    case Spouse = 'spouse';
    case Child = 'child';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Self => 'Self',
            self::Spouse => 'Spouse',
            self::Child => 'Child',
            self::Other => 'Other dependent',
        };
    }
}
