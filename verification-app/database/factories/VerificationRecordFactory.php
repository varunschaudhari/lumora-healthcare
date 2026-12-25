<?php

namespace Database\Factories;

use App\Enums\EligibilityStatus;
use App\Enums\FormType;
use App\Enums\Relationship;
use App\Enums\VerificationStatus;
use App\Models\Client;
use App\Models\InsuranceCompany;
use App\Models\Patient;
use App\Models\VerificationRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Made-up verifications for tests. These skip SaveVerification, so they get
 * record numbers from a test-only year and write no history or audit rows.
 * Tests of saving go through the forms instead.
 *
 * @extends Factory<VerificationRecord>
 */
class VerificationRecordFactory extends Factory
{
    private static int $sequence = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'record_number' => sprintf('VER-2099-%06d', ++self::$sequence),
            'client_id' => Client::factory(),
            'form_type' => FormType::Short,
            'patient_id' => fn (array $attributes) => Patient::factory()->create(['client_id' => $attributes['client_id']])->id,
            'relationship_to_subscriber' => Relationship::Self,
            'insurance_company_id' => InsuranceCompany::factory(),
            'member_id' => strtoupper(fake()->bothify('???#######')),
            'verification_date' => now()->toDateString(),
            'status' => VerificationStatus::Pending,
            'lock_version' => 1,
            'source' => 'manual',
        ];
    }

    public function completed(EligibilityStatus $eligibility = EligibilityStatus::Active): static
    {
        return $this->state(fn () => [
            'status' => VerificationStatus::Completed,
            'eligibility_status' => $eligibility,
            'completed_at' => now(),
        ]);
    }

    public function draft(): static
    {
        return $this->state(fn () => ['status' => VerificationStatus::Draft]);
    }
}
