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
     * Effective context for a permission, falling back to its two-segment
     * alias (`module.submission.view` -> `submissions.view`) when no exact
     * row exists, mirroring User::hasPermission().
     *
     * @return array{scope: string, scope_value: string|null, holder_type: string|null, holder_id: string|null}
     */
    public function effectiveContextFor(User $user, string $permission): array
    {
        $context = $this->contextFor($user, $permission);

        if ($context['holder_type'] !== null) {
            return $context;
        }

        $segments = explode('.', $permission);

        if (count($segments) === 3) {
            return $this->contextFor($user, $segments[0].'.'.$segments[2]);
        }

        return $context;
    }

    /**
     * Intersect a query with the user's permission scope for $permission.
     *
     * $paths maps scope levels to either a column on the queried model
     * ('polling_unit_id', 'submitted_by') or a dotted relation path ending
     * in a column ('pollingUnit.ward.lga.state_id'). Geography scopes fail
     * closed: an unknown code, or a missing path for the scoped level,
     * yields an empty result instead of leaking national data. Global,
     * vendor and domain scopes do not narrow geographically (placement
     * scoping still applies separately).
     *
     * @param  Builder<*>  $query
     * @param  array<string, string>  $paths
     * @return Builder<*>
     */
    public function applyToQuery(Builder $query, User $user, string $permission, array $paths = []): Builder
    {
        $context = $this->effectiveContextFor($user, $permission);
        $scope = $context['scope'];

        if (in_array($scope, ['global', 'vendor', 'domain'], true)) {
            return $query;
        }

        if ($scope === 'own') {
            $path = $paths['own'] ?? null;

            if ($path === null) {
                return $query->whereRaw('1 = 0');
            }

            return $this->constrain($query, $path, $user->id);
        }

        $models = [
            'state' => \App\Models\State::class,
            'lga' => \App\Models\Lga::class,
            'ward' => \App\Models\Ward::class,
            'polling_unit' => \App\Models\PollingUnit::class,
        ];

        if (! isset($models[$scope])) {
            return $query;
        }

        $path = $paths[$scope] ?? null;
        $code = $context['scope_value'];

        if ($path === null || $code === null || $code === '') {
            return $query->whereRaw('1 = 0');
        }

        $id = $models[$scope]::query()->where('code', $code)->value('id');

        if ($id === null) {
            return $query->whereRaw('1 = 0');
        }

        return $this->constrain($query, $path, (int) $id);
    }

    private function constrain(Builder $query, string $path, int $value): Builder
    {
        $segments = explode('.', $path);

        if (count($segments) === 1) {
            return $query->where($segments[0], $value);
        }

        $column = array_pop($segments);
        $relation = implode('.', $segments);

        return $query->whereHas($relation, fn (Builder $q) => $q->where($column, $value));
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
