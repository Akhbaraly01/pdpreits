<?php

namespace Database\Factories;

use App\Models\Party;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Party>
 */
class PartyFactory extends Factory
{
    protected $model = Party::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company().' Party',
            'acronym' => strtoupper(fake()->unique()->bothify('P??#')),
            'color' => fake()->hexColor(),
            'founded_year' => fake()->numberBetween(1998, 2024),
            'ideology' => fake()->randomElement(['Social democracy', 'Progressivism', 'Conservatism', 'Centrism']),
            'is_active' => true,
        ];
    }
}
