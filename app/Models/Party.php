<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'acronym', 'color', 'logo_path', 'founded_year', 'ideology', 'is_active'])]
class Party extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_active' => 'bool',
        ];
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(ElectionCandidate::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function pollOptions(): HasMany
    {
        return $this->hasMany(PollOption::class);
    }
}
