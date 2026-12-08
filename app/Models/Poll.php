<?php

namespace App\Models;

use App\Enums\PollStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['title', 'slug', 'description', 'methodology_url', 'status', 'starts_at', 'ends_at', 'is_demo'])]
class Poll extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => PollStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_demo' => 'bool',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function options(): HasMany
    {
        return $this->hasMany(PollOption::class);
    }

    public function votes(): HasMany
    {
        return $this->hasMany(PollVote::class);
    }

    public function isAcceptingVotes(): bool
    {
        return $this->status === PollStatus::Open
            && ($this->starts_at === null || $this->starts_at->isPast())
            && ($this->ends_at === null || $this->ends_at->isFuture());
    }
}
