<?php

namespace Database\Factories;

use App\Enums\VolunteerStatus;
use App\Models\State;
use App\Models\VolunteerApplication;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VolunteerApplication>
 */
class VolunteerApplicationFactory extends Factory
{
    protected $model = VolunteerApplication::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => null,
            'full_name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->numerify('080########'),
            'state_id' => State::factory(),
            'lga_id' => null,
            'ward_id' => null,
            'polling_unit_id' => null,
            'motivation' => fake()->sentence(12),
            'status' => VolunteerStatus::Pending,
            'consent_at' => now(),
            'ip_hash' => hash('sha256', fake()->ipv4()),
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => VolunteerStatus::Approved,
        ]);
    }
}
