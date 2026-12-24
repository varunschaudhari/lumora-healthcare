<?php

namespace Database\Factories;

use App\Models\InsuranceCompany;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InsuranceCompany>
 */
class InsuranceCompanyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company().' Dental Plans',
            'default_payer_id' => 'DEMO'.fake()->unique()->numberBetween(10, 99),
            'phone' => null,
            'is_active' => true,
        ];
    }
}
