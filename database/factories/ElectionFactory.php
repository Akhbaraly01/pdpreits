<?php

namespace Database\Factories;

use App\Enums\ElectionStatus;
use App\Enums\ElectionType;
use App\Models\Election;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Election>
 */
class ElectionFactory extends Factory
{
    protected $model = Election::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->year().' '.Str::title(fake()->words(2, true)).' Election';

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1000, 999999),
            'type' => ElectionType::Presidential,
            'election_date' => fake()->dateTimeBetween('now', '+18 months')->format('Y-m-d'),
            'status' => ElectionStatus::Upcoming,
            'data_source_id' => null,
            'description' => null,
            'is_demo' => true,
        ];
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes) => [
            'election_date' => fake()->dateTimeBetween('-4 years', '-1 month')->format('Y-m-d'),
            'status' => ElectionStatus::Archived,
        ]);
    }

    public function live(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ElectionStatus::Live,
            'election_date' => now()->format('Y-m-d'),
        ]);
    }
}
