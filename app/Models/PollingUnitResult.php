<?php

namespace App\Models;

use App\Enums\VerificationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'election_id', 'polling_unit_id', 'box_number', 'party_id', 'election_candidate_id', 'submission_id',
    'votes', 'agent_name', 'verification_status', 'reported_at', 'data_source_id', 'is_demo',
])]
class PollingUnitResult extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'votes' => 'integer',
            'verification_status' => VerificationStatus::class,
            'reported_at' => 'datetime',
            'is_demo' => 'bool',
        ];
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

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(ElectionCandidate::class, 'election_candidate_id');
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(ResultSubmission::class, 'submission_id');
    }
}
