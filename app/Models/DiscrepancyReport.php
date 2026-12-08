<?php

namespace App\Models;

use App\Enums\DiscrepancyResolution;
use App\Enums\DiscrepancyStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable([
    'election_id', 'state_id', 'lga_id', 'ward_id', 'polling_unit_id',
    'submission_id', 'reported_by', 'reported_by_name', 'reported_by_email',
    'description', 'agent_reported_votes', 'inec_reported_votes',
    'evidence_files', 'status', 'reviewed_by', 'reviewed_at', 'review_notes',
    'resolution',
])]
class DiscrepancyReport extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (self $report) {
            $report->reference ??= 'DR-'.Str::upper(Str::random(10));
        });
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    protected function casts(): array
    {
        return [
            'agent_reported_votes' => 'array',
            'inec_reported_votes' => 'array',
            'evidence_files' => 'array',
            'status' => DiscrepancyStatus::class,
            'resolution' => DiscrepancyResolution::class,
            'reviewed_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class);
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

    public function submission(): BelongsTo
    {
        return $this->belongsTo(ResultSubmission::class, 'submission_id');
    }

    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
