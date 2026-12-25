<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Procedures with frequency limits on the full form. "Other" carries its own label.
 */
enum FrequencyProcedure: string
{
    use HasOptions;

    case Prophylaxis = 'prophylaxis';
    case Bitewings = 'bitewings';
    case FullMouthXrays = 'full_mouth_xrays';
    case PeriodicExam = 'periodic_exam';
    case ComprehensiveExam = 'comprehensive_exam';
    case PerioMaintenance = 'perio_maintenance';
    case ScalingRootPlaning = 'scaling_root_planing';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Prophylaxis => 'Prophylaxis',
            self::Bitewings => 'Bitewing X-rays',
            self::FullMouthXrays => 'Full-mouth X-rays',
            self::PeriodicExam => 'Periodic examination',
            self::ComprehensiveExam => 'Comprehensive examination',
            self::PerioMaintenance => 'Periodontal maintenance',
            self::ScalingRootPlaning => 'Scaling and root planing',
            self::Other => 'Other procedure',
        };
    }
}
