<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'polling_unit_id', 'box_number', 'name', 'registered_voters',
    'data_source_id', 'source_record_id', 'is_demo',
])]
class PollingUnitBox extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'registered_voters' => 'integer',
            'is_demo' => 'bool',
        ];
    }

    public function pollingUnit(): BelongsTo
    {
        return $this->belongsTo(PollingUnit::class);
    }

    public function dataSource(): BelongsTo
    {
        return $this->belongsTo(DataSource::class);
    }
}
