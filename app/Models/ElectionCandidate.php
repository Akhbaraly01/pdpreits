<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'election_id', 'external_id', 'party_id', 'state_id', 'name', 'slug', 'running_mate',
    'photo_path', 'bio', 'declared_votes', 'results_source_id', 'is_demo',
])]
class ElectionCandidate extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'declared_votes' => 'integer',
            'is_demo' => 'bool',
        ];
    }

    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function resultsSource(): BelongsTo
    {
        return $this->belongsTo(DataSource::class, 'results_source_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(CandidatePhoto::class);
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null;
    }
}
