<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Role extends Model
{
    protected $fillable = ['slug', 'name', 'description'];

    /**
     * Human-readable label for a role slug. Built-in enum labels take
     * precedence; registered custom roles use their stored name; anything
     * else falls back to a title-cased slug.
     */
    public static function labelFor(string $slug): string
    {
        $enum = \App\Enums\UserRole::tryFrom($slug);
        if ($enum !== null) {
            return $enum->label();
        }

        static $cache = null;
        if ($cache === null) {
            $cache = [];
            if (Schema::hasTable('roles')) {
                $cache = static::query()->pluck('name', 'slug')->all();
            }
        }

        return $cache[$slug] ?? Str::headline(str_replace('_', ' ', $slug));
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'role', 'slug');
    }
}
