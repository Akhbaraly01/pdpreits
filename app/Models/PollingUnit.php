<?php

namespace App\Models;

use App\Enums\PollingUnitStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['ward_id', 'name', 'code', 'latitude', 'longitude', 'registered_voters', 'status', 'data_source_id', 'source_record_id'])]
class PollingUnit extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'status' => PollingUnitStatus::class,
        ];
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class);
    }

    public function dataSource(): BelongsTo
    {
        return $this->belongsTo(DataSource::class);
    }

    public function boxes(): HasMany
    {
        return $this->hasMany(PollingUnitBox::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(PollingUnitResult::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(ResultSubmission::class);
    }

    public function scopeInState(Builder $query, int $stateId): Builder
    {
        return $query->whereHas('ward.lga', fn (Builder $q) => $q->where('state_id', $stateId));
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }
}
