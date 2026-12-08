<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['lga_id', 'name', 'code', 'registered_voters', 'data_source_id', 'source_record_id'])]
class Ward extends Model
{
    use HasFactory;

    public function lga(): BelongsTo
    {
        return $this->belongsTo(Lga::class);
    }

    public function dataSource(): BelongsTo
    {
        return $this->belongsTo(DataSource::class);
    }

    public function pollingUnits(): HasMany
    {
        return $this->hasMany(PollingUnit::class);
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }
}
