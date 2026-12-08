<?php

namespace Database\Factories;

use App\Models\Lga;
use App\Models\Ward;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ward>
 */
class WardFactory extends Factory
{
    protected $model = Ward::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'lga_id' => Lga::factory(),
            'name' => fake()->streetName().' Ward',
            'code' => strtoupper(fake()->unique()->bothify('W-#####')),
            'registered_voters' => fake()->numberBetween(200, 4000),
        ];
    }
}
