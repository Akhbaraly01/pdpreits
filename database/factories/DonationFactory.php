<?php

namespace Database\Factories;

use App\Enums\DonationStatus;
use App\Models\Donation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Donation>
 */
class DonationFactory extends Factory
{
    protected $model = Donation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => 'DON-'.Str::upper(Str::random(12)),
            'donor_name' => fake()->name(),
            'email' => fake()->safeEmail(),
            'amount_kobo' => fake()->numberBetween(1, 100) * 100_000,
            'currency' => 'NGN',
            'status' => DonationStatus::Pledged,
            'method' => 'pledge',
            'is_anonymous' => false,
            'message' => null,
            'paid_at' => null,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => DonationStatus::Paid,
            'paid_at' => now(),
        ]);
    }
}
