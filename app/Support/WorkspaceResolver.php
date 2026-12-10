<?php

namespace App\Support;

use App\Enums\UserRole;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class WorkspaceResolver
{
    private const GLOBAL_PERMISSIONS = [
        'state_summary.state_summary.view',
        'results.results.view',
        'analytics.analytics.view',
    ];

    public function __construct(
        private readonly array $landings = [],
        private readonly array $landingPriority = [],
        private readonly array $adminConsoleRoles = [],
    ) {}

    /**
     * The landing path for a user, resolved from their role.
     */
    public function landingPath(UserRole|RoleValue|string|null $role): string
    {
        if ($role === null) {
            return '/';
        }

        $value = RoleValue::from($role);
        $slug = $value?->value ?? (is_string($role) ? $role : '');

        return $this->landings[$slug] ?? $value?->landingPath() ?? '/';
    }

    /**
     * The landing path for the authenticated user, resolved from the user instance.
     */
    public function landingPathForUser(\App\Models\User $user): string
    {
        return $this->landingPath($user->activeRole());
    }

    /**
     * True when the user can see the whole country (unrestricted scope).
     */
    public function isNational(\App\Models\User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return in_array($user->activeRole()?->value, [UserRole::Admin->value, UserRole::SituationRoomAdmin->value, UserRole::AnalystAdmin->value], true);
    }

    /**
     * Admin hrefs visible in the sidebar: every non-parameterized /admin/* URI
     * whose role: middleware names the user's role.
     */
    public function adminHrefs(\App\Models\User $user): array
    {
        $hrefs = [];

        foreach (app('router')->getRoutes() as $route) {
            $uri = $route->uri();
            $name = $route->getName();

            if (! Str::startsWith($uri, 'admin')) {
                continue;
            }

            if (Str::contains($uri, '{')) {
                continue;
            }

            $middleware = $route->gatherMiddleware();
            $hasRoleGate = false;

            foreach ($middleware as $m) {
                if (is_string($m) && Str::startsWith($m, 'role:')) {
                    $hasRoleGate = true;
                    $roles = array_map('trim', explode(',', substr($m, 5)));

                    if (in_array($user->activeRole()?->value, $roles, true)) {
                        $hrefs[] = '/'.$uri;
                    }
                }
            }

            if (! $hasRoleGate && $user->isSuperAdmin()) {
                $hrefs[] = '/'.$uri;
            }
        }

        return array_values(array_unique($hrefs));
    }

    /**
     * Scope users beneath this user (plus themselves).
     */
    public function scopeUsers(\App\Models\User $user, \Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        if ($this->isNational($user)) {
            return $query;
        }

        return $query->where(function ($q) use ($user) {
            $q->where('id', $user->id);
            $applied = false;

            if ($user->state_id !== null) {
                $q->orWhere('state_id', $user->state_id);
                $applied = true;
            }

            if ($user->lga_id !== null) {
                $q->orWhere('lga_id', $user->lga_id);
                $applied = true;
            }

            if ($user->ward_id !== null) {
                $q->orWhere('ward_id', $user->ward_id);
                $applied = true;
            }

            if ($user->polling_unit_id !== null) {
                $q->orWhere('polling_unit_id', $user->polling_unit_id);
                $applied = true;
            }

            if (! $applied) {
                $q->whereRaw('1 = 0');
            }
        });
    }

    /**
     * Can this user see another user's record?
     */
    public function canSee(\App\Models\User $actor, \App\Models\User $other): bool
    {
        if ($this->isNational($actor) || $other->id === $actor->id) {
            return true;
        }

        if ($actor->state_id !== null && $other->state_id === $actor->state_id) {
            return true;
        }

        if ($actor->lga_id !== null && $other->lga_id === $actor->lga_id) {
            return true;
        }

        if ($actor->ward_id !== null && $other->ward_id === $actor->ward_id) {
            return true;
        }

        return $actor->polling_unit_id !== null
            && $other->polling_unit_id === $actor->polling_unit_id;
    }
}
