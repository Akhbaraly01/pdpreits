<?php

namespace Database\Factories;

use App\Enums\PollStatus;
use App\Models\Poll;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Poll>
 */
class PollFactory extends Factory
{
    protected $model = Poll::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->unique()->sentence(5);

        return [
            'title' => rtrim($title, '.'),
            'slug' => Str::slug($title).'-'.fake()->unique()->numberBetween(1000, 999999),
            'description' => fake()->paragraph(),
            'methodology_url' => null,
            'status' => PollStatus::Open,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
            'is_demo' => true,
        ];
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PollStatus::Closed,
            'ends_at' => now()->subDay(),
        ]);
    }
}
