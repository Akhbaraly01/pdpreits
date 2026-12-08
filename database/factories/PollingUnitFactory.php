<?php

namespace Database\Factories;

use App\Enums\PollingUnitStatus;
use App\Models\PollingUnit;
use App\Models\Ward;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PollingUnit>
 */
class PollingUnitFactory extends Factory
{
    protected $model = PollingUnit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ward_id' => Ward::factory(),
            'name' => fake()->streetName().' Polling Unit',
            'code' => strtoupper(fake()->unique()->bothify('PU-######')),
            'latitude' => fake()->latitude(4, 14),
            'longitude' => fake()->longitude(2, 15),
            'registered_voters' => fake()->numberBetween(100, 1200),
            'status' => PollingUnitStatus::Active,
        ];
    }
}
