<?php

namespace Tests\Feature\Verifications;

use App\Models\Client;
use App\Models\Patient;
use App\Models\VerificationRecord;
use App\Services\Verifications\VerificationData;

/**
 * Re-verify starts a new record for the same patient. The earlier record is
 * never changed.
 */
class ReverifyTest extends VerificationTestCase
{
    public function test_re_verify_copies_the_patient_and_insurance_but_not_the_eligibility(): void
    {
        $earlier = $this->createThroughForm($this->fullPayload());

        $this->actingAs($this->employee)->get(route('verifications.create', ['from' => $earlier->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('previous.recordNumber', $earlier->record_number)
                ->where('verification.previous_verification_id', $earlier->id)
                ->where('verification.patient_id', $earlier->patient_id)
                ->where('verification.member_id', 'XZT 123-456')
                ->where('verification.insurance_company_id', $this->payer->id)
                ->where('verification.form_type', 'full')
                ->where('verification.status', 'draft')
                ->where('verification.eligibility_status', null)
                ->where('verification.annual_maximum', null)
                ->where('verification.benefits.preventive.coverage_percent', null)
                ->where('verification.reference_number', null)
                ->where('verification.verification_date', '2026-12-24'));
    }

    public function test_a_new_verification_for_the_same_patient_never_changes_the_earlier_one(): void
    {
        $earlier = $this->createThroughForm($this->fullPayload());
        $before = VerificationData::snapshot($earlier);
        $earlierUpdatedAt = $earlier->updated_at?->toIso8601String();

        $this->travel(5)->minutes();
        $later = $this->createThroughForm($this->fullPayload([
            'previous_verification_id' => $earlier->id,
            'patient_id' => $earlier->patient_id,
            'eligibility_status' => 'terminated',
            'annual_maximum' => '999.00',
            'plan_name' => 'New plan name',
            'member_id' => 'NEW-555',
        ]));

        $this->assertNotSame($earlier->id, $later->id);
        $this->assertNotSame($earlier->record_number, $later->record_number);
        $this->assertSame($earlier->id, $later->previous_verification_id);
        $this->assertSame($earlier->patient_id, $later->patient_id);
        $this->assertSame(1, Patient::query()->count());

        $earlier = $earlier->fresh();
        $this->assertNotNull($earlier);
        $this->assertSame($before, VerificationData::snapshot($earlier));
        $this->assertSame($earlierUpdatedAt, $earlier->updated_at?->toIso8601String());
        $this->assertSame(1, $earlier->lock_version);
        $this->assertSame(2, VerificationRecord::query()->count());

        $this->actingAs($this->employee)->get(route('verifications.show', $later))
            ->assertInertia(fn ($page) => $page
                ->where('meta.previous.recordNumber', $earlier->record_number)
                ->has('otherVerifications', 1)
                ->where('otherVerifications.0.id', $earlier->id));
    }

    public function test_re_verify_cant_point_at_a_record_from_another_practice(): void
    {
        $other = Client::factory()->create();
        $foreign = VerificationRecord::factory()->create(['client_id' => $other->id]);

        $this->actingAs($this->employee)->get(route('verifications.create', ['from' => $foreign->id]))->assertNotFound();

        $this->saveNew($this->shortPayload(['previous_verification_id' => $foreign->id]))
            ->assertSessionHasErrors('previous_verification_id');
        // Counted without the practice filter: only the other practice's record exists.
        $this->assertSame(1, VerificationRecord::query()->withoutGlobalScope('client_access')->count());
    }
}
