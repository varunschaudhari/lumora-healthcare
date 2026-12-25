<?php

namespace Tests\Feature\Verifications;

use App\Enums\BenefitCategory;
use App\Models\Client;
use App\Models\InsuranceCompany;
use App\Models\User;
use App\Models\VerificationRecord;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Shared set-up for the verification tests: one practice, an employee
 * assigned to it, an insurance company, and complete form payloads made of
 * obviously fake data. The clock is fixed so "today" is predictable.
 */
abstract class VerificationTestCase extends TestCase
{
    use RefreshDatabase;

    protected Client $practice;

    protected User $employee;

    protected InsuranceCompany $payer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-24 15:00:00', 'America/Chicago'));

        $this->practice = Client::factory()->create();
        $this->employee = User::factory()->create();
        $this->employee->clients()->attach($this->practice->id);
        $this->payer = InsuranceCompany::factory()->create();
    }

    /**
     * A complete short form, saved as Completed.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function shortPayload(array $overrides = []): array
    {
        return array_replace([
            'client_id' => $this->practice->id,
            'form_type' => 'short',
            'status' => 'completed',
            'patient_first_name' => 'Avery',
            'patient_last_name' => 'Testpatient',
            'practice_patient_id' => 'CH-1001',
            'patient_dob' => '1985-04-12',
            'date_of_service' => '2027-01-15',
            'relationship_to_subscriber' => 'spouse',
            'subscriber_first_name' => 'Jordan',
            'subscriber_last_name' => 'Testpatient',
            'subscriber_dob' => '1983-09-30',
            'insurance_company_id' => $this->payer->id,
            'plan_name' => 'PPO Plus (Demo)',
            'member_id' => 'XZT 123-456',
            'group_name' => 'Sample Employer Group',
            'group_number' => 'GRP-0042',
            'payer_id' => '12345',
            'verification_date' => '2026-12-24',
            'eligibility_status' => 'active',
            'effective_date' => '2026-01-01',
            'termination_date' => '2026-12-31',
            'individual_deductible' => '50.00',
            'remaining_individual_deductible' => '0.00',
            'annual_maximum' => '1500.00',
            'remaining_annual_maximum' => '1234.56',
            'reference_number' => 'REF-778',
            'rep_name' => 'Rep Sample',
            'call_reference_number' => 'CALL-991',
            'remarks' => "Line one\nLine two",
        ], $overrides);
    }

    /**
     * A complete full form, saved as Completed, with every section filled.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function fullPayload(array $overrides = []): array
    {
        $benefits = [];
        foreach (BenefitCategory::cases() as $i => $category) {
            $benefits[$category->value] = [
                'coverage_percent' => number_format(100 - $i * 10, 2, '.', ''),
                'coverage_text' => $i === 7 ? 'Not covered' : null,
                'waiting_period' => $i > 1 ? '6 months' : 'None',
                'frequency_limits' => '2 per calendar year',
                'remaining_benefits' => '$'.(1000 - $i * 100),
                'restrictions' => 'Restriction '.$category->value,
                'notes' => 'Note '.$category->value,
            ];
        }

        return $this->shortPayload(array_replace([
            'form_type' => 'full',
            'family_deductible' => '150.00',
            'remaining_family_deductible' => '75.50',
            'missing_tooth_clause' => 'applies',
            'missing_tooth_notes' => 'Teeth missing before coverage are excluded.',
            'replacement_limitations' => 'Once every 5 years.',
            'downgrade_provisions' => 'Posterior composites downgraded to amalgam.',
            'alternate_benefits' => 'Least costly alternative applies.',
            'age_limitations' => 'Sealants under age 14.',
            'exclusions' => 'Cosmetic procedures.',
            'coordination_of_benefits' => 'Standard COB.',
            'out_of_network_benefits' => 'Paid at 80% of allowed amount.',
            'claim_submission_address' => "PO Box 0000\nSampletown, TX 00000",
            'payer_contact_details' => '1-800-555-0100',
            'benefits' => $benefits,
            'frequency_limits' => [
                ['procedure_key' => 'prophylaxis', 'procedure_label' => null, 'limit_text' => '2 per year', 'last_service_date' => '2026-06-01', 'notes' => 'Any 6 months'],
                ['procedure_key' => 'bitewings', 'procedure_label' => null, 'limit_text' => '1 per year', 'last_service_date' => null, 'notes' => null],
                ['procedure_key' => 'full_mouth_xrays', 'procedure_label' => null, 'limit_text' => '1 per 5 years', 'last_service_date' => null, 'notes' => null],
                ['procedure_key' => 'periodic_exam', 'procedure_label' => null, 'limit_text' => '2 per year', 'last_service_date' => null, 'notes' => null],
                ['procedure_key' => 'comprehensive_exam', 'procedure_label' => null, 'limit_text' => '1 per 3 years', 'last_service_date' => null, 'notes' => null],
                ['procedure_key' => 'perio_maintenance', 'procedure_label' => null, 'limit_text' => '4 per year', 'last_service_date' => null, 'notes' => null],
                ['procedure_key' => 'scaling_root_planing', 'procedure_label' => null, 'limit_text' => '1 per quadrant per 2 years', 'last_service_date' => null, 'notes' => null],
                ['procedure_key' => 'other', 'procedure_label' => 'Fluoride varnish', 'limit_text' => '2 per year', 'last_service_date' => null, 'notes' => 'Under 19 only'],
            ],
            'custom_fields' => [
                ['label' => 'Portal used', 'value' => 'Payer website'],
                ['label' => 'Pre-authorization', 'value' => 'Required over $500'],
            ],
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function saveNew(array $payload, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->employee)->post(route('verifications.store'), $payload);
    }

    /**
     * @param  array<string, mixed>  $payload  Without patient_id, the record's own patient is sent.
     */
    protected function saveEdit(VerificationRecord $record, array $payload, ?User $as = null): TestResponse
    {
        // The edit form always sends the record's patient, as chosen when it was created.
        $payload += ['patient_id' => $record->patient_id];

        return $this->actingAs($as ?? $this->employee)->put(route('verifications.update', $record), $payload);
    }

    /**
     * Creates a verification through the form and returns it.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function createThroughForm(array $payload, ?User $as = null): VerificationRecord
    {
        $this->saveNew($payload, $as)->assertSessionHasNoErrors()->assertRedirect();

        return VerificationRecord::query()->latest('created_at')->latest('id')->firstOrFail();
    }
}
