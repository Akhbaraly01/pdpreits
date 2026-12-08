<?php

namespace App\Models;

use App\Enums\VolunteerStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id', 'full_name', 'email', 'phone', 'state_id', 'lga_id',
    'ward_id', 'polling_unit_id', 'motivation', 'status', 'consent_at', 'ip_hash',
])]
class VolunteerApplication extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => VolunteerStatus::class,
            'consent_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function lga(): BelongsTo
    {
        return $this->belongsTo(Lga::class);
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class);
    }

    public function pollingUnit(): BelongsTo
    {
        return $this->belongsTo(PollingUnit::class);
    }
}
