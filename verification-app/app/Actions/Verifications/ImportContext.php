<?php

namespace App\Actions\Verifications;

use Carbon\CarbonImmutable;

/**
 * How SaveVerification records a verification that comes from a spreadsheet
 * import: marked with its import, credited to the employee named in the
 * sheet (or nobody), and with its status history dated to the verification
 * day rather than the day of the import, so reports count it when it
 * happened. A linked existing patient is used as it is, never changed.
 */
final class ImportContext
{
    public function __construct(
        public readonly string $importId,
        public readonly ?string $verifiedBy,
        public readonly CarbonImmutable $happenedAt,
    ) {}
}
