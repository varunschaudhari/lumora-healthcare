<?php

namespace Tests\Feature\Verifications;

use App\Services\Verifications\VerificationNumbers;
use Carbon\CarbonImmutable;

/**
 * Record numbers look like VER-2026-001234, count up per year in the
 * reporting timezone, and are unique.
 */
class RecordNumberTest extends VerificationTestCase
{
    public function test_saved_verifications_get_consecutive_numbers_for_the_year(): void
    {
        $first = $this->createThroughForm($this->shortPayload());
        $second = $this->createThroughForm($this->shortPayload(['patient_id' => $first->patient_id]));

        $this->assertSame('VER-2026-000001', $first->record_number);
        $this->assertSame('VER-2026-000002', $second->record_number);
    }

    public function test_the_year_follows_the_reporting_timezone(): void
    {
        $numbers = app(VerificationNumbers::class);

        // 11:30 PM on Dec 31 in Chicago is already Jan 1 in UTC.
        $this->assertSame('VER-2030-000001', $numbers->next(CarbonImmutable::parse('2030-12-31 23:30', 'America/Chicago')));
        $this->assertSame('VER-2031-000001', $numbers->next(CarbonImmutable::parse('2031-01-01 00:30', 'America/Chicago')));
        $this->assertSame('VER-2030-000002', $numbers->next(CarbonImmutable::parse('2031-01-01 05:00', 'UTC')));
    }

    public function test_numbers_past_999999_stay_unique(): void
    {
        $this->assertSame('VER-2026-1000000', VerificationNumbers::format(2026, 1_000_000));
    }
}
