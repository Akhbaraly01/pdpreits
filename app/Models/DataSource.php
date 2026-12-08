<?php

namespace App\Models;

use App\Enums\SourceReliability;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['key', 'name', 'publisher', 'url', 'published_at', 'retrieved_at', 'checksum', 'reliability', 'notes'])]
class DataSource extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'published_at' => 'date',
            'retrieved_at' => 'datetime',
            'reliability' => SourceReliability::class,
        ];
    }

    public function elections(): HasMany
    {
        return $this->hasMany(Election::class);
    }

    public function candidateResults(): HasMany
    {
        return $this->hasMany(ElectionCandidate::class, 'results_source_id');
    }
}
