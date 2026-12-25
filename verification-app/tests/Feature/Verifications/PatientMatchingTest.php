<?php

namespace Tests\Feature\Verifications;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Patient;
use App\Models\Subscriber;
use App\Models\VerificationRecord;

/**
 * Possible matches are shown so staff can choose. Patients are never merged
 * automatically, and a similar name alone is not a match.
 */
class PatientMatchingTest extends VerificationTestCase
{
    private function existingPatient(array $attributes = []): Patient
    {
        return Patient::factory()->create([
            'client_id' => $this->practice->id,
            'first_name' => 'Avery',
            'last_name' => 'Testpatient',
            'practice_patient_id' => null,
            'dob' => '1985-04-12',
            ...$attributes,
        ]);
    }

    public function test_a_possible_match_must_be_chosen_or_confirmed_as_a_different_person(): void
    {
        $existing = $this->existingPatient();

        $this->saveNew($this->shortPayload(['practice_patient_id' => null]))
            ->assertSessionHasErrors(['patient_id' => 'This may be a patient who is already in this practice. Choose them from the list, or confirm this is a different person.']);

        $this->assertSame(1, Patient::query()->count());
        $this->assertSame(0, VerificationRecord::query()->count());

        // Staff confirm it's a different person: a second patient is created, never merged.
        $record = $this->createThroughForm($this->shortPayload(['practice_patient_id' => null, 'create_new_patient' => true]));

        $this->assertSame(2, Patient::query()->count());
        $this->assertNotSame($existing->id, $record->patient_id);
    }

    public function test_choosing_the_existing_patient_links_the_verification_to_them(): void
    {
        $existing = $this->existingPatient();

        $record = $this->createThroughForm($this->shortPayload(['patient_id' => $existing->id, 'practice_patient_id' => null]));

        $this->assertSame($existing->id, $record->patient_id);
        $this->assertSame(1, Patient::query()->count());
    }

    public function test_corrections_to_a_chosen_patient_are_saved_and_audited(): void
    {
        $existing = $this->existingPatient(['first_name' => 'Avry']);

        $this->createThroughForm($this->shortPayload(['patient_id' => $existing->id]));

        $existing = $existing->fresh();
        $this->assertNotNull($existing);
        $this->assertSame('Avery', $existing->first_name);
        $this->assertSame('CH-1001', $existing->practice_patient_id);

        $log = AuditLog::query()->where('action', 'patient.updated')->sole();
        $this->assertSame(['old' => 'Avry', 'new' => 'Avery'], $log->changes['first_name'] ?? null);
        $this->assertArrayNotHasKey('dob', $log->changes ?? [], 'An unchanged date of birth is not logged as a change.');
    }

    public function test_a_patient_from_another_practice_cant_be_chosen(): void
    {
        $other = Client::factory()->create();
        $foreign = Patient::factory()->create(['client_id' => $other->id]);

        $this->saveNew($this->shortPayload(['patient_id' => $foreign->id]))
            ->assertSessionHasErrors(['patient_id' => 'Choose a patient from this practice.']);
    }

    public function test_the_same_name_in_another_practice_is_not_a_match(): void
    {
        $other = Client::factory()->create();
        Patient::factory()->create(['client_id' => $other->id, 'first_name' => 'Avery', 'last_name' => 'Testpatient', 'dob' => '1985-04-12']);

        $this->createThroughForm($this->shortPayload());

        $this->assertSame(2, Patient::query()->withoutGlobalScope('client_access')->count());
    }

    public function test_a_patient_id_belonging_to_another_patient_is_refused(): void
    {
        $this->existingPatient(['first_name' => 'Morgan', 'dob' => '1990-01-01', 'practice_patient_id' => 'CH-1001']);

        $this->saveNew($this->shortPayload(['create_new_patient' => true]))
            ->assertSessionHasErrors('practice_patient_id');
    }

    public function test_the_lookup_shows_possible_matches_from_the_same_practice_only(): void
    {
        $sameDobAndLastName = $this->existingPatient(['first_name' => 'Avril']);
        $sameChartNumber = $this->existingPatient(['first_name' => 'Casey', 'last_name' => 'Otherfamily', 'dob' => '1970-07-07', 'practice_patient_id' => 'CH-1001']);
        $sameFullName = $this->existingPatient(['dob' => '1999-09-09']);
        // Not matches: a similar name only, and another practice.
        $this->existingPatient(['first_name' => 'Avery', 'last_name' => 'Testpatience', 'dob' => '1960-01-01']);
        Patient::factory()->create(['client_id' => Client::factory()->create()->id, 'first_name' => 'Avery', 'last_name' => 'Testpatient', 'dob' => '1985-04-12']);

        $response = $this->actingAs($this->employee)->postJson(route('verifications.patient-matches'), [
            'client_id' => $this->practice->id,
            'first_name' => 'Avery',
            'last_name' => 'Testpatient',
            'dob' => '1985-04-12',
            'practice_patient_id' => 'CH-1001',
        ])->assertOk();

        $ids = collect($response->json('matches'))->pluck('id')->sort()->values()->all();
        $expected = collect([$sameDobAndLastName->id, $sameChartNumber->id, $sameFullName->id])->sort()->values()->all();
        $this->assertSame($expected, $ids);
    }

    public function test_the_lookup_needs_more_than_a_first_name(): void
    {
        $this->existingPatient();

        $this->actingAs($this->employee)->postJson(route('verifications.patient-matches'), [
            'client_id' => $this->practice->id,
            'first_name' => 'Avery',
        ])->assertOk()->assertJson(['matches' => []]);
    }

    public function test_the_lookup_refuses_a_practice_the_user_cant_see(): void
    {
        $other = Client::factory()->create();

        $this->actingAs($this->employee)->postJson(route('verifications.patient-matches'), [
            'client_id' => $other->id,
            'last_name' => 'Testpatient',
            'first_name' => 'Avery',
        ])->assertUnprocessable()->assertJsonValidationErrors('client_id');
    }

    public function test_the_lookup_is_not_written_to_the_audit_log(): void
    {
        $this->existingPatient();

        $this->actingAs($this->employee)->postJson(route('verifications.patient-matches'), [
            'client_id' => $this->practice->id,
            'first_name' => 'Avery',
            'last_name' => 'Testpatient',
        ])->assertOk();

        $this->assertSame(0, AuditLog::query()->count());
    }

    public function test_a_subscriber_is_reused_only_on_an_exact_name_and_birth_date(): void
    {
        $first = $this->createThroughForm($this->shortPayload(['relationship_to_subscriber' => 'child']));
        $sibling = $this->createThroughForm($this->shortPayload([
            'patient_first_name' => 'Riley',
            'practice_patient_id' => 'CH-1002',
            'patient_dob' => '2012-03-03',
            'relationship_to_subscriber' => 'child',
        ]));
        $differentBirthDate = $this->createThroughForm($this->shortPayload([
            'patient_first_name' => 'Quinn',
            'practice_patient_id' => 'CH-1003',
            'patient_dob' => '2014-05-05',
            'relationship_to_subscriber' => 'child',
            'subscriber_dob' => '1983-09-29',
        ]));

        $this->assertSame($first->subscriber_id, $sibling->subscriber_id);
        $this->assertNotSame($first->subscriber_id, $differentBirthDate->subscriber_id);
        $this->assertSame(2, Subscriber::query()->count());
    }
}
