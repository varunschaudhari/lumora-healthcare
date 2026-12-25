<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Made-up patients for tests and demos. Never real people.
 *
 * @extends Factory<Patient>
 */
class PatientFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'practice_patient_id' => null,
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'dob' => fake()->dateTimeBetween('-80 years', '-2 years')->format('Y-m-d'),
        ];
    }
}
