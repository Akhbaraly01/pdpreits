<?php

namespace Database\Factories;

use App\Enums\SourceReliability;
use App\Models\DataSource;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<DataSource>
 */
class DataSourceFactory extends Factory
{
    protected $model = DataSource::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(3, true);

        return [
            'key' => Str::slug($name).'-'.fake()->unique()->numberBetween(1000, 999999),
            'name' => Str::title($name),
            'publisher' => fake()->company(),
            'url' => fake()->url(),
            'published_at' => fake()->dateTimeBetween('-2 years')->format('Y-m-d'),
            'retrieved_at' => now(),
            'reliability' => SourceReliability::Verified,
            'notes' => null,
        ];
    }

    public function official(): static
    {
        return $this->state(fn (array $attributes) => [
            'reliability' => SourceReliability::Official,
        ]);
    }
}
