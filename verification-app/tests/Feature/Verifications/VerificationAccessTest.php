<?php

namespace Tests\Feature\Verifications;

use App\Models\Client;
use App\Models\Patient;
use App\Models\User;
use App\Models\VerificationRecord;
use App\Services\Verifications\DocumentStorage;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * An employee assigned only to practice A gets nothing, or "not found", for
 * practice B's verifications, on every route.
 */
class VerificationAccessTest extends VerificationTestCase
{
    public function test_another_practices_record_is_not_found_on_every_route(): void
    {
        Storage::fake(DocumentStorage::DISK);
        $other = Client::factory()->create();
        $admin = User::factory()->admin()->create();
        $foreign = $this->createThroughForm($this->shortPayload([
            'client_id' => $other->id,
            'status' => 'pending',
            'eligibility_status' => null,
        ]), $admin);
        $this->actingAs($admin)->post(route('verifications.documents.store', $foreign), [
            'file' => UploadedFile::fake()->create('card.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $document = $foreign->documents()->withoutGlobalScope('client_access')->sole();

        $this->actingAs($this->employee);
        $this->get(route('verifications.show', $foreign))->assertNotFound();
        $this->get(route('verifications.edit', $foreign))->assertNotFound();
        $this->get(route('verifications.create', ['from' => $foreign->id]))->assertNotFound();
        $this->put(route('verifications.update', $foreign), $this->shortPayload(['lock_version' => 1]))->assertNotFound();
        $this->post(route('verifications.documents.store', $foreign), [
            'file' => UploadedFile::fake()->create('card.pdf', 20, 'application/pdf'),
        ])->assertNotFound();
        $this->get(route('verifications.documents.show', [$foreign, $document]))->assertNotFound();
        $this->delete(route('verifications.documents.destroy', [$foreign, $document]))->assertNotFound();
    }

    public function test_a_document_is_found_only_through_its_own_verification(): void
    {
        Storage::fake(DocumentStorage::DISK);
        $mine = $this->createThroughForm($this->shortPayload(['status' => 'pending', 'eligibility_status' => null]));
        $another = $this->createThroughForm($this->shortPayload(['status' => 'pending', 'eligibility_status' => null, 'patient_id' => $mine->patient_id]));
        $this->actingAs($this->employee)->post(route('verifications.documents.store', $mine), [
            'file' => UploadedFile::fake()->create('card.pdf', 20, 'application/pdf'),
        ]);
        $document = $mine->documents()->sole();

        $this->get(route('verifications.documents.show', [$another, $document]))->assertNotFound();
        $this->get(route('verifications.documents.show', [$mine, $document]))->assertOk();
    }

    public function test_the_list_shows_only_assigned_practices(): void
    {
        $other = Client::factory()->create();
        $mine = VerificationRecord::factory()->create(['client_id' => $this->practice->id]);
        VerificationRecord::factory()->create(['client_id' => $other->id]);

        $this->actingAs($this->employee)->get(route('verifications.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verifications/index')
                ->has('records.data', 1)
                ->where('records.data.0.id', $mine->id)
                ->has('practices', 1));

        // Filtering by another practice finds nothing rather than revealing it.
        $this->actingAs($this->employee)->get(route('verifications.index', ['practice' => $other->id]))
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 0));

        $this->actingAs(User::factory()->admin()->create())->get(route('verifications.index'))
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 2));
    }

    public function test_the_list_filters_by_status_form_and_search(): void
    {
        $patient = Patient::factory()->create(['client_id' => $this->practice->id, 'first_name' => 'Harper', 'last_name' => 'Searchable']);
        $match = VerificationRecord::factory()->completed()->create(['client_id' => $this->practice->id, 'patient_id' => $patient->id, 'record_number' => 'VER-2026-000777']);
        VerificationRecord::factory()->create(['client_id' => $this->practice->id]);

        $this->actingAs($this->employee);
        $this->get(route('verifications.index', ['status' => 'completed']))
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.id', $match->id));
        $this->get(route('verifications.index', ['q' => 'Search']))
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.id', $match->id));
        $this->get(route('verifications.index', ['q' => 'ver-2026-0007']))
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 1));
        $this->get(route('verifications.index', ['form' => 'full']))
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 0));
    }

    public function test_a_verification_cant_be_saved_to_another_or_an_inactive_practice(): void
    {
        $other = Client::factory()->create();
        $inactive = Client::factory()->inactive()->create();
        $this->employee->clients()->attach($inactive->id);

        $this->saveNew($this->shortPayload(['client_id' => $other->id]))->assertSessionHasErrors(['client_id' => 'Choose one of your practices.']);
        $this->saveNew($this->shortPayload(['client_id' => $inactive->id]))->assertSessionHasErrors('client_id');
        $this->assertSame(0, VerificationRecord::query()->withoutGlobalScope('client_access')->count());
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $record = VerificationRecord::factory()->create(['client_id' => $this->practice->id]);

        $this->get(route('verifications.index'))->assertRedirect(route('login'));
        $this->get(route('verifications.show', $record))->assertRedirect(route('login'));
        $this->post(route('verifications.store'), $this->shortPayload())->assertRedirect(route('login'));
    }

    public function test_the_database_refuses_a_verification_pointing_at_another_practices_patient(): void
    {
        $other = Client::factory()->create();
        $foreignPatient = Patient::factory()->create(['client_id' => $other->id]);

        $this->expectException(QueryException::class);

        VerificationRecord::factory()->create(['client_id' => $this->practice->id, 'patient_id' => $foreignPatient->id]);
    }
}
