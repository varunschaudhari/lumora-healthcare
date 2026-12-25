<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Coverage categories on the full form.
 */
enum BenefitCategory: string
{
    use HasOptions;

    case Preventive = 'preventive';
    case Basic = 'basic';
    case Major = 'major';
    case Endodontics = 'endodontics';
    case Periodontics = 'periodontics';
    case OralSurgery = 'oral_surgery';
    case Prosthodontics = 'prosthodontics';
    case Orthodontics = 'orthodontics';

    public function label(): string
    {
        return match ($this) {
            self::Preventive => 'Preventive',
            self::Basic => 'Basic',
            self::Major => 'Major',
            self::Endodontics => 'Endodontics',
            self::Periodontics => 'Periodontics',
            self::OralSurgery => 'Oral surgery',
            self::Prosthodontics => 'Prosthodontics',
            self::Orthodontics => 'Orthodontics',
        };
    }
}
