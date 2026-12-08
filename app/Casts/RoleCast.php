<?php

namespace App\Casts;

use App\Support\RoleValue;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Casts the `users.role` string column to a RoleValue so custom role slugs
 * (absent from the UserRole enum) can be persisted while built-in roles
 * still delegate to the enum.
 */
class RoleCast implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?RoleValue
    {
        return RoleValue::from(is_string($value) ? $value : null);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return RoleValue::from($value)?->value;
    }
}
