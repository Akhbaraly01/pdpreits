<?php

namespace Database\Factories;

use App\Models\Lga;
use App\Models\State;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lga>
 */
class LgaFactory extends Factory
{
    protected $model = Lga::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'state_id' => State::factory(),
            'name' => fake()->city().' LGA',
            'code' => strtoupper(fake()->unique()->bothify('LGA-####')),
            'latitude' => fake()->latitude(4, 14),
            'longitude' => fake()->longitude(2, 15),
        ];
    }
}
