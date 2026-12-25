<?php

namespace Tests\Feature\Verifications;

use App\Enums\EligibilityStatus;
use App\Enums\VerificationStatus;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Patient;
use App\Models\User;
use App\Models\VerificationRecord;
use App\Services\Verifications\VerificationData;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Both forms save every field exactly and show it again exactly. Blank
 * amounts stay blank. What's required depends on the status being saved.
 */
class VerificationFormTest extends VerificationTestCase
{
    public function test_the_new_verification_page_lists_only_the_users_active_practices(): void
    {
        $this->employee->clients()->attach(Client::factory()->inactive()->create()->id);

        $this->actingAs($this->employee)->get(route('verifications.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verifications/form')
                ->has('practices', 1)
                ->where('practices.0.id', $this->practice->id)
                ->where('verification.status', 'draft')
                ->where('verification.verification_date', '2026-12-24')
                ->has('verification.frequency_limits', 7)
                ->has('verification.benefits', 8)
                ->has('options.failureReasons', 6));
    }

    public function test_every_short_form_field_saves_and_reloads_exactly(): void
    {
        $payload = $this->shortPayload();
        $record = $this->createThroughForm($payload);

        $this->assertMatchesRecord($payload, $record);
        $this->assertSame('short', $record->form_type->value);
        $this->assertNull($record->fullDetails);
        $this->assertSame(0, $record->benefits()->count());
        $this->assertSame($this->employee->id, $record->verified_by);
        $this->assertNotNull($record->completed_at);

        $this->assertPagesShow($payload, $record);
    }

    public function test_every_full_form_field_saves_and_reloads_exactly(): void
    {
        $payload = $this->fullPayload();
        $record = $this->createThroughForm($payload);

        $this->assertMatchesRecord($payload, $record);
        $this->assertSame(8, $record->benefits()->count());
        $this->assertSame(8, $record->frequencyLimits()->count());
        $this->assertSame(2, $record->customFields()->count());

        $this->assertPagesShow($payload, $record);
    }

    public function test_a_full_form_at_its_largest_allowed_size_saves_and_is_audited(): void
    {
        $text = fn (int $length, string $seed): string => substr(str_repeat($seed.' payer wording to fill the field. ', 200), 0, $length);
        $payload = $this->fullPayload(['remarks' => $text(5000, 'Remarks')]);

        foreach (['missing_tooth_notes', 'replacement_limitations', 'downgrade_provisions', 'alternate_benefits', 'age_limitations',
            'exclusions', 'coordination_of_benefits', 'out_of_network_benefits', 'claim_submission_address', 'payer_contact_details'] as $field) {
            $payload[$field] = $text(5000, $field);
        }
        foreach (array_keys($payload['benefits']) as $category) {
            $payload['benefits'][$category]['restrictions'] = $text(1000, 'Restriction');
            $payload['benefits'][$category]['notes'] = $text(1000, 'Note');
        }
        $payload['frequency_limits'] = [];
        $payload['custom_fields'] = [];
        for ($i = 1; $i <= 30; $i++) {
            $payload['frequency_limits'][] = ['procedure_key' => 'other', 'procedure_label' => "Procedure {$i}", 'limit_text' => $text(190, 'Limit'), 'last_service_date' => null, 'notes' => $text(1000, 'Notes')];
            $payload['custom_fields'][] = ['label' => "Field {$i}", 'value' => $text(2000, 'Value')];
        }

        $record = $this->createThroughForm($payload);

        $this->assertSame(30, $record->customFields()->count());
        $this->assertSame(30, $record->frequencyLimits()->count());
        $created = AuditLog::query()->where('action', 'verification.created')->sole();
        $this->assertSame($payload['custom_fields'][29]['value'], $created->changes['custom_fields.29.value']['new'] ?? null);
    }

    public function test_editing_a_full_form_saves_the_changed_rows_exactly(): void
    {
        $record = $this->createThroughForm($this->fullPayload(['status' => 'pending', 'eligibility_status' => null]));
        $payload = $this->fullPayload([
            'status' => 'pending',
            'eligibility_status' => null,
            'lock_version' => 1,
            'frequency_limits' => [
                ['procedure_key' => 'prophylaxis', 'procedure_label' => null, 'limit_text' => '3 per year', 'last_service_date' => null, 'notes' => null],
            ],
            'custom_fields' => [],
        ]);
        $payload['benefits']['major']['coverage_percent'] = '45.50';

        $this->saveEdit($record, $payload)->assertSessionHasNoErrors()->assertRedirect(route('verifications.show', $record));

        $record = $record->fresh();
        $this->assertNotNull($record);
        unset($payload['lock_version']);
        $this->assertMatchesRecord($payload, $record);
        $this->assertSame(2, $record->lock_version);
    }

    public function test_blank_amounts_stay_blank_not_zero(): void
    {
        $record = $this->createThroughForm($this->fullPayload([
            'individual_deductible' => '',
            'remaining_individual_deductible' => null,
            'annual_maximum' => '',
            'remaining_annual_maximum' => '0',
            'family_deductible' => '',
            'remaining_family_deductible' => '',
        ]));

        $this->assertNull($record->individual_deductible);
        $this->assertNull($record->remaining_individual_deductible);
        $this->assertNull($record->annual_maximum);
        $this->assertSame('0.00', $record->remaining_annual_maximum);
        $this->assertNull($record->fullDetails?->family_deductible);
        $this->assertNull($record->fullDetails?->remaining_family_deductible);

        $props = $this->actingAs($this->employee)->get(route('verifications.show', $record))->inertiaProps('verification');
        $this->assertNull($props['annual_maximum']);
        $this->assertSame('0.00', $props['remaining_annual_maximum']);
    }

    public function test_a_draft_needs_only_the_practice_and_patient_name(): void
    {
        $record = $this->createThroughForm([
            'client_id' => $this->practice->id,
            'form_type' => 'short',
            'status' => 'draft',
            'patient_first_name' => 'Drew',
            'patient_last_name' => 'Draftpatient',
        ]);

        $this->assertSame(VerificationStatus::Draft, $record->status);
        $this->assertNull($record->insurance_company_id);
        $this->assertNull($record->member_id);
        $this->assertNull($record->subscriber_id);
        $this->assertSame('Drew', $record->patient->first_name);
    }

    public function test_pending_completed_and_failed_need_the_core_details(): void
    {
        $this->saveNew([
            'client_id' => $this->practice->id,
            'form_type' => 'short',
            'status' => 'pending',
            'patient_first_name' => 'Drew',
            'patient_last_name' => 'Draftpatient',
        ])->assertSessionHasErrors([
            'patient_dob', 'relationship_to_subscriber', 'subscriber_first_name', 'subscriber_last_name',
            'insurance_company_id', 'member_id', 'verification_date',
        ]);

        $this->assertSame(0, VerificationRecord::query()->count());
        $this->assertSame(0, Patient::query()->count());
    }

    public function test_the_subscriber_name_is_not_needed_when_the_patient_is_the_subscriber(): void
    {
        $record = $this->createThroughForm($this->shortPayload([
            'relationship_to_subscriber' => 'self',
            'subscriber_first_name' => null,
            'subscriber_last_name' => null,
            'subscriber_dob' => null,
        ]));

        $this->assertNotNull($record->subscriber);
        $this->assertSame('Avery', $record->subscriber->first_name);
        $this->assertSame('1985-04-12', $record->subscriber->dob);
    }

    public function test_completed_needs_an_eligibility_status(): void
    {
        $this->saveNew($this->shortPayload(['eligibility_status' => null]))
            ->assertSessionHasErrors(['eligibility_status' => 'Choose the eligibility status to mark this verification Completed.']);
    }

    public function test_the_failure_reason_is_required_only_for_failed(): void
    {
        $this->saveNew($this->shortPayload(['status' => 'failed', 'failure_reason' => null]))
            ->assertSessionHasErrors('failure_reason');

        $this->saveNew($this->shortPayload(['status' => 'failed', 'failure_reason' => 'other', 'failure_comment' => null]))
            ->assertSessionHasErrors('failure_comment');

        // Not Failed: a failure reason sent anyway is not stored.
        $completed = $this->createThroughForm($this->shortPayload([
            'failure_reason' => 'payer_unavailable',
            'failure_comment' => 'Should be dropped',
        ]));
        $this->assertNull($completed->failure_reason);
        $this->assertNull($completed->failure_comment);

        $failed = $this->createThroughForm($this->shortPayload([
            'patient_id' => $completed->patient_id,
            'status' => 'failed',
            'eligibility_status' => null,
            'failure_reason' => 'payer_unavailable',
            'failure_comment' => 'Phone line down',
        ]));
        $this->assertSame('payer_unavailable', $failed->failure_reason?->value);
        $this->assertSame('Phone line down', $failed->failure_comment);
        $this->assertNull($failed->completed_at);
    }

    public function test_eligibility_and_verification_status_are_stored_separately(): void
    {
        // A policy the payer confirms has ended is a completed verification.
        $record = $this->createThroughForm($this->shortPayload(['eligibility_status' => 'terminated']));

        $this->assertSame(VerificationStatus::Completed, $record->status);
        $this->assertSame(EligibilityStatus::Terminated, $record->eligibility_status);
        $this->assertNull($record->failure_reason);
    }

    public function test_validation_rejects_bad_values(): void
    {
        $this->saveNew($this->shortPayload([
            'patient_dob' => '2030-01-01',
            'verification_date' => '2026-12-26',
            'effective_date' => '2026-06-01',
            'termination_date' => '2026-05-31',
            'annual_maximum' => '-5',
            'individual_deductible' => '12.345',
            'member_id' => 'ABC<script>',
            'status' => 'archived',
        ]))->assertSessionHasErrors([
            'patient_dob', 'verification_date', 'termination_date', 'annual_maximum', 'individual_deductible', 'member_id', 'status',
        ]);

        $payload = $this->fullPayload();
        $payload['benefits']['basic']['coverage_percent'] = '101';
        $payload['frequency_limits'][7]['procedure_label'] = null;
        $payload['custom_fields'][0]['label'] = null;
        $this->saveNew($payload)->assertSessionHasErrors([
            'benefits.basic.coverage_percent', 'frequency_limits.7.procedure_label', 'custom_fields.0.label',
        ]);
    }

    public function test_empty_extra_rows_are_dropped(): void
    {
        $payload = $this->fullPayload();
        $payload['frequency_limits'][] = ['procedure_key' => 'other', 'procedure_label' => '', 'limit_text' => '', 'last_service_date' => '', 'notes' => ''];
        $payload['custom_fields'][] = ['label' => '', 'value' => ''];

        $record = $this->createThroughForm($payload);

        $this->assertSame(8, $record->frequencyLimits()->count());
        $this->assertSame(2, $record->customFields()->count());
    }

    public function test_an_inactive_insurance_company_cant_be_chosen_for_a_new_verification(): void
    {
        $this->payer->update(['is_active' => false]);

        $this->saveNew($this->shortPayload())->assertSessionHasErrors('insurance_company_id');
    }

    public function test_the_practice_and_form_type_cant_be_changed_by_an_edit(): void
    {
        $other = Client::factory()->create();
        $this->employee->clients()->attach($other->id);
        $record = $this->createThroughForm($this->shortPayload(['status' => 'pending']));

        $this->saveEdit($record, $this->fullPayload([
            'status' => 'pending',
            'client_id' => $other->id,
            'lock_version' => 1,
        ]))->assertSessionHasNoErrors();

        $record = $record->fresh();
        $this->assertNotNull($record);
        $this->assertSame($this->practice->id, $record->client_id);
        $this->assertSame('short', $record->form_type->value);
        $this->assertNull($record->fullDetails);
    }

    /**
     * The record page and the edit page (opened by an admin, as the record
     * is completed) show exactly what was saved.
     *
     * @param  array<string, mixed>  $payload
     */
    private function assertPagesShow(array $payload, VerificationRecord $record): void
    {
        $shown = $this->actingAs($this->employee)->get(route('verifications.show', $record))->assertOk()->inertiaProps('verification');
        $admin = User::factory()->admin()->create();
        $editing = $this->actingAs($admin)->get(route('verifications.edit', $record))->assertOk()->inertiaProps('verification');

        foreach ($payload as $field => $value) {
            $this->assertSame($value, $shown[$field], "Record page field {$field}");
            $this->assertSame($value, $editing[$field], "Edit page field {$field}");
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function assertMatchesRecord(array $payload, VerificationRecord $record): void
    {
        $saved = VerificationData::form($record->fresh() ?? $record);

        foreach ($payload as $field => $value) {
            $this->assertArrayHasKey($field, $saved);
            $this->assertSame($value, $saved[$field], "Field {$field}");
        }
    }
}
