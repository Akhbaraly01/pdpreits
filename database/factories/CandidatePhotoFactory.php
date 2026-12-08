<?php

namespace Database\Factories;

use App\Models\CandidatePhoto;
use App\Models\ElectionCandidate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CandidatePhoto>
 */
class CandidatePhotoFactory extends Factory
{
    protected $model = CandidatePhoto::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'election_candidate_id' => ElectionCandidate::factory(),
            'path' => 'candidate-photos/'.fake()->uuid().'.jpg',
            'credit' => fake()->company(),
            'license' => 'CC BY 4.0',
            'source_url' => fake()->url(),
            'is_approved' => false,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_approved' => true,
        ]);
    }
}
