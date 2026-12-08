<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'submission_id', 'uploaded_by', 'disk', 'path', 'original_name',
    'mime_type', 'size', 'sha256', 'gps_latitude', 'gps_longitude',
    'captured_at', 'is_public',
])]
class EvidenceFile extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'gps_latitude' => 'float',
            'gps_longitude' => 'float',
            'captured_at' => 'datetime',
            'is_public' => 'bool',
        ];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(ResultSubmission::class, 'submission_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
