<?php

namespace Database\Factories;

use App\Enums\VerificationStatus;
use App\Models\Election;
use App\Models\Party;
use App\Models\PollingUnit;
use App\Models\PollingUnitResult;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PollingUnitResult>
 */
class PollingUnitResultFactory extends Factory
{
    protected $model = PollingUnitResult::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'election_id' => Election::factory(),
            'polling_unit_id' => PollingUnit::factory(),
            'party_id' => Party::factory(),
            'submission_id' => null,
            'votes' => fake()->numberBetween(0, 500),
            'verification_status' => VerificationStatus::Pending,
            'reported_at' => now(),
            'is_demo' => true,
        ];
    }

    public function verified(): static
    {
        return $this->state(fn (array $attributes) => [
            'verification_status' => VerificationStatus::Verified,
        ]);
    }
}
