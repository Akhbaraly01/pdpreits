<?php

namespace Database\Factories;

use App\Enums\LedgerType;
use App\Models\FundingLedgerEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FundingLedgerEntry>
 */
class FundingLedgerEntryFactory extends Factory
{
    protected $model = FundingLedgerEntry::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'donation_id' => null,
            'type' => LedgerType::Income,
            'category' => 'donation',
            'description' => fake()->sentence(),
            'amount_kobo' => fake()->numberBetween(1, 100) * 100_000,
            'occurred_at' => now(),
            'receipt_path' => null,
        ];
    }

    public function expense(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => LedgerType::Expense,
            'amount_kobo' => -abs((int) $attributes['amount_kobo']),
        ]);
    }
}
