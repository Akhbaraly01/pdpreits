<?php

namespace App\Models;

use App\Enums\SubmissionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

#[Fillable([
    'reference', 'election_id', 'polling_unit_id', 'box_number', 'submitted_by', 'status',
    'gps_latitude', 'gps_longitude', 'device_id', 'registered_voters',
    'accredited_voters', 'ballot_papers_issued', 'unused_ballot_papers',
    'spoiled_ballot_papers', 'total_used_ballot_papers', 'total_valid_votes',
    'rejected_votes', 'presiding_officer_name', 'presiding_officer_phone', 'agent_phone',
    'result_announced_at',
    'notes', 'reported_at', 'data_source_id', 'is_demo',
])]
class ResultSubmission extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => SubmissionStatus::class,
            'gps_latitude' => 'float',
            'gps_longitude' => 'float',
            'registered_voters' => 'integer',
            'accredited_voters' => 'integer',
            'ballot_papers_issued' => 'integer',
            'unused_ballot_papers' => 'integer',
            'spoiled_ballot_papers' => 'integer',
            'total_used_ballot_papers' => 'integer',
            'total_valid_votes' => 'integer',
            'rejected_votes' => 'integer',
            'result_announced_at' => 'datetime',
            'reported_at' => 'datetime',
            'is_demo' => 'bool',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $submission) {
            $submission->reference ??= 'SUB-'.Str::upper(Str::random(10));
        });
    }

    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class);
    }

    public function pollingUnit(): BelongsTo
    {
        return $this->belongsTo(PollingUnit::class);
    }

    public function dataSource(): BelongsTo
    {
        return $this->belongsTo(DataSource::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function results(): HasMany
    {
        return $this->hasMany(PollingUnitResult::class, 'submission_id');
    }

    public function evidenceFiles(): HasMany
    {
        return $this->hasMany(EvidenceFile::class, 'submission_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(VerificationReview::class, 'submission_id');
    }

    public function latestReview(): HasOne
    {
        return $this->hasOne(VerificationReview::class, 'submission_id')->latestOfMany();
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->when(
            ! (bool) config('transparency.demo_mode', false),
            fn (Builder $query) => $query->where('is_demo', false),
        );
    }
}
