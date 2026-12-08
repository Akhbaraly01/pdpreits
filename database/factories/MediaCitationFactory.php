<?php

namespace Database\Factories;

use App\Models\MediaCitation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MediaCitation>
 */
class MediaCitationFactory extends Factory
{
    protected $model = MediaCitation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'outlet' => fake()->company(),
            'title' => fake()->sentence(8),
            'url' => fake()->url(),
            'published_at' => fake()->dateTimeBetween('-2 years')->format('Y-m-d'),
            'excerpt' => fake()->sentence(20),
            'sort_order' => fake()->numberBetween(0, 20),
            'is_active' => true,
        ];
    }
}
