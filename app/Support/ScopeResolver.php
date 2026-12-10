<?php

namespace App\Support;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Resolves the effective permission scope context for a user + permission.
 *
 * Absence of a permission_scopes row = global (zero behavior change until
 * scoped). User rows beat role rows; narrowest role row wins by precedence.
 */
class ScopeResolver
{
    private const PRECEDENCE = [
        'global' => 0,
        'own' => 1,
        'vendor' => 2,
        'state' => 3,
        'lga' => 4,
        'ward' => 5,
        'polling_unit' => 6,
        'domain' => 7,
    ];

    /**
     * The resolved scope context for a user + permission.
     *
     * @return array{scope: string, scope_value: string|null, holder_type: string|null, holder_id: string|null}
     */
    public function contextFor(User $user, string $permission): array
    {
        $cacheKey = 'permission.scopes.'.$user->id.'.'.md5($permission);

        return Cache::remember($cacheKey, 300, function () use ($user, $permission) {
            // Super admin always global.
            if ($user->isSuperAdmin()) {
                return ['scope' => 'global', 'scope_value' => null, 'holder_type' => null, 'holder_id' => null];
            }

            $userRow = \App\Models\PermissionScope::query()
                ->where('holder_type', 'user')
                ->where('holder_id', $user->id)
                ->where('permission', $permission)
                ->first();

            if ($userRow !== null) {
                return [
                    'scope' => $userRow->scope,
                    'scope_value' => $userRow->scope_value,
                    'holder_type' => 'user',
                    'holder_id' => $userRow->holder_id,
                ];
            }

            // Role rows for this user's active role only.
            $roleSlug = $user->activeRole()?->value;

            $roleRows = $roleSlug === null
                ? collect()
                : \App\Models\PermissionScope::query()
                    ->where('holder_type', 'role')
                    ->where('holder_id', $roleSlug)
                    ->where('permission', $permission)
                    ->get();

            $best = null;

            foreach ($roleRows as $row) {
                $rank = self::PRECEDENCE[$row->scope] ?? 0;

                if ($best === null || $rank < $best['rank']) {
                    $best = [
                        'rank' => $rank,
                        'scope' => $row->scope,
                        'scope_value' => $row->scope_value,
                        'holder_type' => 'role',
                        'holder_id' => $row->holder_id,
                    ];
                }
            }

            if ($best !== null) {
                unset($best['rank']);
                return $best;
            }

            return ['scope' => 'global', 'scope_value' => null, 'holder_type' => null, 'holder_id' => null];
        });
    }

    /**
     * Check whether a role+permission grant exists.
     */
    public function rolePermissionExists(string $role, string $permission): bool
    {
        return \App\Models\RolePermission::query()
            ->where('role', $role)
            ->where('permission', $permission)
            ->where('granted', true)
            ->exists();
    }

    /**
     * Check whether a user+permission grant exists.
     */
    public function userPermissionExists(string $userId, string $permission): bool
    {
        return \App\Models\UserPermission::query()
            ->where('user_id', $userId)
            ->where('permission', $permission)
            ->where('granted', true)
            ->where(function (Builder $query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->exists();
    }

    /**
     * Forget every cached scope decision for one user.
     */
    public function forgetForUser(int $userId): void
    {
        foreach (Permission::values() as $permission) {
            Cache::forget('permission.scopes.'.$userId.'.'.md5($permission));
        }
    }
}
