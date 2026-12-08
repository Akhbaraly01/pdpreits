<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['election_candidate_id', 'path', 'credit', 'license', 'source_url', 'is_approved'])]
class CandidatePhoto extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_approved' => 'bool',
        ];
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(ElectionCandidate::class, 'election_candidate_id');
    }
}
