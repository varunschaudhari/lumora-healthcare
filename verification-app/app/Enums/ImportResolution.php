<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * An admin's decision for a possible duplicate patient: use the existing
 * patient, create a new one, or leave the rows out. Never made by the app.
 */
enum ImportResolution: string
{
    use HasOptions;

    case LinkExisting = 'link_existing';
    case CreateNew = 'create_new';
    case Skip = 'skip';

    public function label(): string
    {
        return match ($this) {
            self::LinkExisting => 'Use the existing patient',
            self::CreateNew => 'Keep as a new patient',
            self::Skip => 'Leave these rows out',
        };
    }
}
