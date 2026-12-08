<?php

namespace App\Models;

use App\Enums\LedgerType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['donation_id', 'type', 'category', 'description', 'amount_kobo', 'occurred_at', 'receipt_path'])]
class FundingLedgerEntry extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => LedgerType::class,
            'amount_kobo' => 'integer',
            'occurred_at' => 'datetime',
        ];
    }

    public function donation(): BelongsTo
    {
        return $this->belongsTo(Donation::class);
    }
}
