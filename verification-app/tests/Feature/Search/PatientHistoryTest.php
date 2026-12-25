<?php

namespace Tests\Feature\Search;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Verifications\VerificationTestCase;

/**
 * A patient's history lists every verification recorded for them, newest
 * first, and only theirs. Patients of practices the user can't see are
 * "not found".
 */
class PatientHistoryTest extends VerificationTestCase
{
    public function test_the_history_lists_every_verification_of_that_patient_newest_first(): void
    {
        $first = $this->createThroughForm($this->shortPayload(['verification_date' => '2026-03-02']));
        $latest = $this->createThroughForm($this->shortPayload(['patient_id' => $first->patient_id, 'verification_date' => '2026-12-24']));
        $middle = $this->createThroughForm($this->fullPayload(['patient_id' => $first->patient_id, 'verification_date' => '2026-07-15', 'status' => 'pending', 'eligibility_status' => null]));
        // Another patient in the same practice.
        $this->createThroughForm($this->shortPayload([
            'patient_first_name' => 'Riley',
            'patient_last_name' => 'Othername',
            'practice_patient_id' => 'ZZ-9',
            'patient_dob' => '1990-01-01',
        ]));

        $this->actingAs($this->employee)->get(route('patients.show', $first->patient_id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('patients/show')
                ->where('patient.name', 'Avery Testpatient')
                ->where('patient.dob', '1985-04-12')
                ->where('patient.practicePatientId', 'CH-1001')
                ->where('patient.practice', $this->practice->name)
                ->where('records.total', 3)
                ->where('records.data.0.id', $latest->id)
                ->where('records.data.1.id', $middle->id)
                ->where('records.data.2.id', $first->id)
                ->where('latest.id', $middle->id));

        $log = AuditLog::query()->where('action', 'patient.viewed')->sole();
        $this->assertSame(['verifications' => 3], $log->meta);
        $this->assertSame($first->patient_id, $log->subject_id);
    }

    public function test_another_practices_patient_is_not_found(): void
    {
        $other = Client::factory()->create();
        $foreign = $this->createThroughForm($this->shortPayload(['client_id' => $other->id]), User::factory()->admin()->create());

        $this->actingAs($this->employee)->get(route('patients.show', $foreign->patient_id))->assertNotFound();
        $this->assertSame(0, AuditLog::query()->where('action', 'patient.viewed')->count());
    }

    public function test_the_record_page_links_to_the_full_history(): void
    {
        $record = $this->createThroughForm($this->shortPayload());

        $this->actingAs($this->employee)->get(route('verifications.show', $record))
            ->assertInertia(fn (Assert $page) => $page->where('verification.patient_id', $record->patient_id));
    }
}
