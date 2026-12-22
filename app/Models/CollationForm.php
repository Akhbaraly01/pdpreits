<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'election_id', 'level', 'ec8_type', 'state_id', 'lga_id', 'ward_id',
    'polling_unit_id', 'scope_name', 'total_units', 'units_reported',
    'accredited_voters', 'ballot_papers_issued', 'unused_ballot_papers',
    'spoiled_ballot_papers', 'rejected_votes', 'total_valid_votes',
    'candidate_votes', 'candidate_agents', 'agent_name', 'agent_phone',
    'presiding_officer_name', 'presiding_officer_phone',
    'result_announced_at', 'gps_latitude', 'gps_longitude',
    'uploaded_by', 'disk', 'file_path',
    'original_name', 'mime_type', 'size_bytes', 'sha256', 'notes',
    'reported_at', 'is_demo',
])]
class CollationForm extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'total_units' => 'integer',
            'units_reported' => 'integer',
            'accredited_voters' => 'integer',
            'ballot_papers_issued' => 'integer',
            'unused_ballot_papers' => 'integer',
            'spoiled_ballot_papers' => 'integer',
            'rejected_votes' => 'integer',
            'total_valid_votes' => 'integer',
            'candidate_votes' => 'array',
            'candidate_agents' => 'array',
            'result_announced_at' => 'datetime',
            'gps_latitude' => 'float',
            'gps_longitude' => 'float',
            'reported_at' => 'datetime',
            'is_demo' => 'bool',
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

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
