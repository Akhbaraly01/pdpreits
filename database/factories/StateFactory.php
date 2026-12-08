<?php

namespace Database\Factories;

use App\Models\State;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<State>
 */
class StateFactory extends Factory
{
    protected $model = State::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->city().' State',
            'code' => strtoupper(fake()->unique()->bothify('S??')),
            'geopolitical_zone' => fake()->randomElement([
                'North Central', 'North East', 'North West',
                'South East', 'South South', 'South West',
            ]),
            'capital' => fake()->city(),
            'latitude' => fake()->latitude(4, 14),
            'longitude' => fake()->longitude(2, 15),
        ];
    }
}
