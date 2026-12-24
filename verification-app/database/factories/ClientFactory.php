<?php

namespace Database\Factories;

use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Fake dental practices. Names always end in "(Demo)" so they can't be
 * mistaken for a real client.
 *
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->lastName().' Dental (Demo)';

        return [
            'name' => $name,
            'code' => Str::upper(fake()->unique()->lexify('??')).fake()->unique()->numberBetween(10, 999),
            'legal_name' => null,
            'phone' => null,
            'email' => null,
            'city' => fake()->city(),
            'state' => 'TX',
            'zip' => '00000',
            'timezone' => 'America/Chicago',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
