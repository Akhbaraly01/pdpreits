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
     * the user can actually open. The resolver mirrors the HTTP middleware
     * exactly: role-permission: passes on role OR any permission, while
     * separate role:/permission: middleware entries must ALL pass (AND) —
     * e.g. EC8 pages require both the listed role and the upload permission.
     * Ungated admin pages (hierarchy, messages, EC8 forms feed) are open to
     * every signed-in user, exactly as their routes behave.
     * '/situation-room' is appended for users whose role/defaults grant
     * situation-room access.
     */
    public function adminHrefs(\App\Models\User $user): array
    {
        $hrefs = [];
        $roleValue = $user->activeRole()?->value;

        foreach (app('router')->getRoutes() as $route) {
            $uri = $route->uri();

            if (! Str::startsWith($uri, 'admin')) {
                continue;
            }

            if (Str::contains($uri, '{')) {
                continue;
            }

            $middleware = $route->gatherMiddleware();
            $allowed = true;

            foreach ($middleware as $m) {
                if (! is_string($m)) {
                    continue;
                }

                if (Str::startsWith($m, 'role-permission:')) {
                    [$rolesPart, $permissionsPart] = array_pad(explode('|', substr($m, strlen('role-permission:')), 2), 2, '');
                    $roles = array_map('trim', explode(',', $rolesPart));
                    $permissions = array_values(array_filter(array_map('trim', explode('|', $permissionsPart))));

                    $allowed = $allowed && (in_array($roleValue, $roles, true)
                        || ($permissions !== [] && $user->hasAnyPermission($permissions)));
                } elseif (Str::startsWith($m, 'role:')) {
                    $roles = array_map('trim', explode(',', str_replace('|', ',', substr($m, 5))));

                    $allowed = $allowed && in_array($roleValue, $roles, true);
                } elseif (Str::startsWith($m, 'permission:')) {
                    $permissions = array_values(array_filter(array_map('trim', explode(',', str_replace('|', ',', substr($m, strlen('permission:')))))));

                    $allowed = $allowed && $permissions !== [] && $user->hasAnyPermission($permissions);
                }
            }

            if ($allowed) {
                $hrefs[] = '/'.$uri;
            }
        }

        if ($user->canAccessSituationRoom()) {
            $hrefs[] = '/situation-room';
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
