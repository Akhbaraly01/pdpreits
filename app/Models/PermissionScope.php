<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PermissionScope extends Model
{
    protected $fillable = [
        'holder_type',
        'holder_id',
        'permission',
        'scope',
        'scope_value',
    ];

    protected $casts = [
        'scope' => 'string',
    ];

    public function holder()
    {
        return $this->holder_type === 'user'
            ? $this->belongsTo(User::class, 'holder_id')
            : null;
    }
}
