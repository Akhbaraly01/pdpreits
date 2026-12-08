<?php

namespace Database\Factories;

use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\Party;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ElectionCandidate>
 */
class ElectionCandidateFactory extends Factory
{
    protected $model = ElectionCandidate::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->name();

        return [
            'election_id' => Election::factory(),
            'party_id' => Party::factory(),
            'state_id' => null,
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1000, 999999),
            'running_mate' => fake()->name(),
            'declared_votes' => null,
            'results_source_id' => null,
            'is_demo' => true,
        ];
    }

    public function withVotes(?int $votes = null): static
    {
        return $this->state(fn (array $attributes) => [
            'declared_votes' => $votes ?? fake()->numberBetween(10_000, 5_000_000),
        ]);
    }
}
