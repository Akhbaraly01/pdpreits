<?php

namespace App\Models;

use App\Enums\DonationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'reference', 'donor_name', 'email', 'amount_kobo', 'currency',
    'status', 'method', 'is_anonymous', 'message', 'paid_at',
])]
class Donation extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount_kobo' => 'integer',
            'status' => DonationStatus::class,
            'is_anonymous' => 'bool',
            'paid_at' => 'datetime',
        ];
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(FundingLedgerEntry::class);
    }

    public function amountInNaira(): float
    {
        return $this->amount_kobo / 100;
    }
}
