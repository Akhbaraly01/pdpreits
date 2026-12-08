<?php

namespace App\Models;

use App\Enums\ElectionStatus;
use App\Enums\ElectionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name', 'slug', 'type', 'state_id', 'election_date', 'status', 'data_source_id', 'description', 'is_demo',
    'registered_voters', 'accredited_voters', 'total_votes_cast', 'valid_votes',
    'rejected_votes', 'total_units', 'reporting_units',
    'neis_race_id', 'district_name', 'neis_senatorial_district_id',
    'neis_federal_constituency_id', 'neis_state_constituency_id',
])]
class Election extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => ElectionType::class,
            'status' => ElectionStatus::class,
            'state_id' => 'integer',
            'election_date' => 'date',
            'is_demo' => 'bool',
            'registered_voters' => 'integer',
            'accredited_voters' => 'integer',
            'total_votes_cast' => 'integer',
            'valid_votes' => 'integer',
            'rejected_votes' => 'integer',
            'total_units' => 'integer',
            'reporting_units' => 'integer',
            'neis_race_id' => 'integer',
            'neis_senatorial_district_id' => 'integer',
            'neis_federal_constituency_id' => 'integer',
            'neis_state_constituency_id' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function dataSource(): BelongsTo
    {
        return $this->belongsTo(DataSource::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(ElectionCandidate::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(ResultSubmission::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(PollingUnitResult::class);
    }

    public function collationForms(): HasMany
    {
        return $this->hasMany(CollationForm::class);
    }

    public function verifiedResults(): HasMany
    {
        return $this->hasMany(PollingUnitResult::class)
            ->where('verification_status', 'verified');
    }

    public function scopeVisible(Builder $query): Builder
    {
        if (filter_var(config('transparency.demo_mode'), FILTER_VALIDATE_BOOL)) {
            return $query;
        }

        return $query->where('is_demo', false);
    }
}
