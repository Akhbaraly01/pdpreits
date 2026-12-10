<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PermissionScope;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\UserPermission;
use App\Support\AuditLogger;
use App\Support\RoleAssignmentService;
use App\Support\ScopeResolver;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminRbacController extends Controller
{
    public function __construct(
        private readonly RoleAssignmentService $roleService,
        private readonly ScopeResolver $scopeResolver,
    ) {}

    /**
     * All roles with metadata (built-in + custom).
     */
    public function roles(): JsonResponse
    {
        $roles = collect(UserRole::cases())->map(fn (UserRole $role) => [
            'role' => $role->value,
            'label' => $role->label(),
            'user_count' => User::where('role', $role->value)->count(),
            'is_core' => true,
            'is_custom' => false,
            'is_retired' => false,
            'default_permissions' => $role->defaultPermissions(),
            'landing' => $role->landingPath(),
        ])->values()->all();

        $builtinValues = array_map(fn (UserRole $r) => $r->value, UserRole::cases());

        $registered = Role::query()
            ->whereNotIn('slug', $builtinValues)
            ->orderBy('name')
            ->get(['slug', 'name']);

        $legacySlugs = RolePermission::query()
            ->whereNotIn('role', $builtinValues)
            ->distinct('role')
            ->pluck('role')
            ->all();

        $custom = [];
        foreach ($registered as $roleRow) {
            $custom[$roleRow->slug] = $roleRow->name;
        }
        foreach ($legacySlugs as $legacySlug) {
            $custom[$legacySlug] ??= $this->humanizeRole($legacySlug);
        }

        foreach ($custom as $customRole => $customLabel) {
            $roles[] = [
                'role' => $customRole,
                'label' => $customLabel,
                'user_count' => User::where('role', $customRole)->count(),
                'is_core' => false,
                'is_custom' => true,
                'is_retired' => false,
                'default_permissions' => [],
                'landing' => '/admin/dashboard',
            ];
        }

        return response()->json(['data' => $roles]);
    }

    /**
     * Granular permission catalog grouped by module.
     */
    public function permissions(): JsonResponse
    {
        return response()->json(['data' => Permission::catalog()]);
    }

    /**
     * All permission values with labels (flat list for the picker).
     */
    public function permissionCatalog(): JsonResponse
    {
        $items = [];

        foreach (Permission::cases() as $permission) {
            [$module] = explode('.', $permission->value, 2);
            $items[] = [
                'value' => $permission->value,
                'label' => $permission->label(),
                'module' => $module,
            ];
        }

        usort($items, fn ($a, $b) => strcmp($a['module'].$a['value'], $b['module'].$b['value']));

        return response()->json(['data' => $items]);
    }

    /**
     * Effective role -> permission matrix, plus denied rows for one-click restore.
     */
    public function matrix(): JsonResponse
    {
        $builtinRoles = collect(UserRole::cases())->map(fn (UserRole $role) => $role->value)->all();

        $registeredLabels = Role::query()
            ->whereNotIn('slug', $builtinRoles)
            ->pluck('name', 'slug')
            ->all();

        $legacyRoles = RolePermission::query()
            ->whereNotIn('role', $builtinRoles)
            ->distinct('role')
            ->pluck('role')
            ->all();

        $allRoles = array_values(array_unique(array_merge($builtinRoles, array_keys($registeredLabels), $legacyRoles)));

        $granted = RolePermission::query()
            ->where('granted', true)
            ->get()
            ->groupBy('role')
            ->map(fn ($rows) => $rows->pluck('permission')->all())
            ->all();

        $denied = RolePermission::query()
            ->where('granted', false)
            ->get()
            ->groupBy('role')
            ->map(fn ($rows) => $rows->pluck('permission')->all())
            ->all();

        $userCounts = User::query()
            ->selectRaw('role, count(*) as count')
            ->groupBy('role')
            ->pluck('count', 'role')
            ->all();

        $data = collect($allRoles)->map(function (string $role) use ($granted, $denied, $userCounts, $builtinRoles, $registeredLabels) {
            $enum = UserRole::tryFrom($role);
            $defaults = $enum?->defaultPermissions() ?? [];

            return [
                'role' => $role,
                'label' => $enum?->label() ?? $registeredLabels[$role] ?? $this->humanizeRole($role),
                'permissions' => $granted[$role] ?? [],
                'denied_permissions' => $denied[$role] ?? [],
                'default_permissions' => $defaults,
                'user_count' => (int) ($userCounts[$role] ?? 0),
                'is_core' => in_array($role, $builtinRoles, true),
                'is_custom' => $enum === null,
                'is_retired' => false,
                'landing' => $enum?->landingPath() ?? '/admin/dashboard',
            ];
        })->values()->all();

        $deniedPayload = collect($denied)
            ->map(fn (array $permissions, string $role) => [
                'role' => $role,
                'permissions' => $permissions,
            ])
            ->values()
            ->all();

        return response()->json([
            'data' => $data,
            'denied' => $deniedPayload,
        ]);
    }

    /**
     * Grant a single permission to a role.
     */
    public function grant(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'role' => ['required', 'string', 'max:60'],
            'permission' => ['required', 'string', Rule::in(Permission::values())],
        ]);

        $user = $request->user();

        abort_if(
            $user === null || ! $user->hasPermission('roles.permissions.manage'),
            403,
            'You do not have permission to manage roles and permissions.',
        );

        $this->roleService->grantRolePermission(
            $validated['role'],
            $validated['permission'],
            $request,
        );

        return response()->json([
            'message' => "Granted {$validated['permission']} to {$validated['role']}",
        ]);
    }

    /**
     * Revoke a single permission from a role (stored as denied for restore).
     */
    public function revoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'role' => ['required', 'string', 'max:60'],
            'permission' => ['required', 'string', Rule::in(Permission::values())],
        ]);

        $user = $request->user();

        abort_if(
            $user === null || ! $user->hasPermission('roles.permissions.manage'),
            403,
            'You do not have permission to manage roles and permissions.',
        );

        $this->roleService->revokeRolePermission(
            $validated['role'],
            $validated['permission'],
            $request,
        );

        return response()->json([
            'message' => "Revoked {$validated['permission']} from {$validated['role']}",
        ]);
    }

    /**
     * Remove a role's explicit grant/deny so the permission inherits defaults.
     */
    public function inheritRolePermission(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'role' => ['required', 'string', 'max:60'],
            'permission' => ['required', 'string', Rule::in(Permission::values())],
        ]);

        $user = $request->user();

        abort_if(
            $user === null || ! $user->hasPermission('roles.permissions.manage'),
            403,
            'You do not have permission to manage roles and permissions.',
        );

        $this->roleService->inheritRolePermission(
            $validated['role'],
            $validated['permission'],
            $request,
        );

        return response()->json([
            'message' => "{$validated['permission']} now inherits the default for {$validated['role']}",
        ]);
    }

    /**
     * Bulk grant/revoke for one role.
     */
    public function bulkUpdate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'role' => ['required', 'string', 'max:60'],
            'grant' => ['nullable', 'array'],
            'grant.*' => ['string', Rule::in(Permission::values())],
            'revoke' => ['nullable', 'array'],
            'revoke.*' => ['string', Rule::in(Permission::values())],
        ]);

        $user = $request->user();

        abort_if(
            $user === null || ! $user->hasPermission('roles.permissions.manage'),
            403,
            'You do not have permission to manage roles and permissions.',
        );

        $this->roleService->bulkUpdate(
            $validated['role'],
            $validated['grant'] ?? [],
            $validated['revoke'] ?? [],
            $request,
        );

        return response()->json([
            'message' => "Updated {$validated['role']} (".count($validated['grant'] ?? []).' granted, '.count($validated['revoke'] ?? []).' revoked)',
        ]);
    }

    /**
     * Reset a built-in role to its seeded default permissions.
     */
    public function resetRole(Request $request, string $role): JsonResponse
    {
        $enum = UserRole::tryFrom($role);

        if ($enum === null) {
            return response()->json(['message' => 'Only built-in roles can be reset to defaults.'], 422);
        }

        $user = $request->user();

        abort_if(
            $user === null || ! $user->hasPermission('roles.permissions.manage'),
            403,
            'You do not have permission to manage roles and permissions.',
        );

        RolePermission::query()->where('role', $role)->delete();

        foreach ($enum->defaultPermissions() as $permission) {
            if ($permission === '*') {
                foreach (Permission::values() as $perm) {
                    RolePermission::create(['role' => $role, 'permission' => $perm, 'granted' => true]);
                }

                continue;
            }

            RolePermission::create(['role' => $role, 'permission' => $permission, 'granted' => true]);
        }

        $this->forgetScopeCachesForRoleHolders($role);

        AuditLogger::record(
            'admin.role_reset',
            null,
            null,
            ['role' => $role],
            $user?->id,
        );

        return response()->json(['message' => "Role {$role} reset to defaults"]);
    }

    /**
     * Create a custom role with initial permissions.
     */
    public function createRole(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]{2,39}$/', 'unique:roles,slug', 'not_in:'.implode(',', array_map(fn (UserRole $r) => $r->value, UserRole::cases()))],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in(Permission::values())],
        ]);

        $user = $request->user();

        abort_if(
            $user === null || ! $user->hasPermission('roles.permissions.manage'),
            403,
            'You do not have permission to manage roles and permissions.',
        );

        $this->roleService->createRole(
            $validated['slug'],
            $validated['name'],
            $validated['permissions'] ?? [],
            $validated['description'] ?? null,
            $request,
        );

        return response()->json([
            'message' => "Role {$validated['slug']} created",
            'slug' => $validated['slug'],
        ], 201);
    }

    /**
     * Delete a custom role. Built-in roles are protected.
     */
    public function deleteRole(Request $request, string $role): JsonResponse
    {
        if (UserRole::tryFrom($role) !== null) {
            return response()->json(['message' => 'Built-in roles cannot be deleted.'], 422);
        }

        $user = $request->user();

        abort_if(
            $user === null || ! $user->hasPermission('roles.permissions.manage'),
            403,
            'You do not have permission to manage roles and permissions.',
        );

        $holders = User::where('role', $role)->count();

        $validated = $request->validate([
            'reassign_to' => ['nullable', 'string', 'max:60'],
        ]);

        $this->roleService->deleteRole($role, $validated['reassign_to'] ?? null, $request);

        return response()->json(['message' => "Role {$role} deleted"]);
    }

    /**
     * Per-user permission overrides plus the role's effective defaults.
     */
    public function userPermissions(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();

        abort_if(
            $actor === null || ! $actor->hasPermission('roles.permissions.manage'),
            403,
            'You do not have permission to manage roles and permissions.',
        );

        $overrides = $user->permissions()->get()->map(fn ($row) => [
            'permission' => $row->permission,
            'granted' => (bool) $row->granted,
            'granted_by' => $row->granted_by,
            'note' => $row->note,
            'expires_at' => $row->expires_at?->toIso8601String(),
            'expired' => $row->expires_at !== null && ! $row->expires_at->isFuture(),
        ])->all();

        $rolePermissions = $user->roleHasExpired()
            ? []
            : RolePermission::query()
                ->where('role', $user->role?->value)
                ->where('granted', true)
                ->pluck('permission')
                ->all();

        return response()->json([
            'catalog' => Permission::values(),
            'overrides' => $overrides,
            'role_permissions' => $rolePermissions,
            'role' => $user->role?->value,
            'role_label' => $user->role?->label(),
            'role_expires_at' => $user->role_expires_at?->toIso8601String(),
            'role_expired' => $user->roleHasExpired(),
        ]);
    }

    /**
     * Replace a user's override set in one shot.
     */
    public function updateUserPermissions(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();

        abort_if(
            $actor === null || ! $actor->hasPermission('roles.permissions.manage'),
            403,
            'You do not have permission to manage roles and permissions.',
        );

        abort_if(
            $actor->id === $user->id,
            422,
            'You cannot change your own permission overrides.',
        );

        $validated = $request->validate([
            'overrides' => ['nullable', 'array'],
            'overrides.*.permission' => ['required', 'string', Rule::in(Permission::values())],
            'overrides.*.granted' => ['required', 'boolean'],
            'overrides.*.note' => ['nullable', 'string', 'max:255'],
            'overrides.*.expires_at' => ['nullable', 'date'],
        ]);

        $this->roleService->replaceUserPermissions(
            $user,
            $validated['overrides'] ?? [],
            $actor->id,
        );

        return response()->json(['message' => "Permissions updated for {$user->name}"]);
    }

    /**
     * Permission scopes for a role or user (row-level scoping).
     */
    public function scopes(Request $request): JsonResponse
    {
        $actor = $request->user();

        abort_if(
            $actor === null || ! $actor->hasPermission('roles.permissions.manage'),
            403,
            'You do not have permission to manage roles and permissions.',
        );

        $holderType = $request->input('holder_type', 'role');
        $holderId = $request->input('holder_id');

        $query = PermissionScope::query()->where('holder_type', $holderType);

        if ($holderId !== null) {
            $query->where('holder_id', $holderId);
        }

        $scopes = $query->orderBy('permission')->get()->map(fn ($s) => [
            'id' => $s->id,
            'holder_type' => $s->holder_type,
            'holder_id' => $s->holder_id,
            'permission' => $s->permission,
            'scope' => $s->scope,
            'scope_value' => $s->scope_value,
        ])->all();

        return response()->json(['data' => $scopes]);
    }

    /**
     * Grant or update a permission scope.
     */
    public function storeScope(Request $request): JsonResponse
    {
        $actor = $request->user();

        abort_if(
            $actor === null || ! $actor->hasPermission('roles.permissions.manage'),
            403,
            'You do not have permission to manage roles and permissions.',
        );

        $validated = $request->validate([
            'holder_type' => ['required', Rule::in(['role', 'user'])],
            'holder_id' => ['required', 'string', 'max:60', function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                if ($request->input('holder_type') === 'user') {
                    if (! ctype_digit((string) $value) || ! User::query()->whereKey((int) $value)->exists()) {
                        $fail('The selected user does not exist.');
                    }

                    return;
                }

                $slug = (string) $value;

                if (UserRole::tryFrom($slug) === null
                    && ! Role::query()->where('slug', $slug)->exists()
                    && ! RolePermission::query()->where('role', $slug)->exists()) {
                    $fail('The selected role does not exist.');
                }
            }],
            'permission' => ['required', 'string', Rule::in(Permission::values())],
            'scope' => ['required', Rule::in(['global', 'own', 'vendor', 'state', 'lga', 'ward', 'polling_unit', 'domain'])],
            'scope_value' => ['nullable', 'string', 'max:255', 'required_if:scope,state,lga,ward,polling_unit', function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                $tables = [
                    'state' => 'states',
                    'lga' => 'lgas',
                    'ward' => 'wards',
                    'polling_unit' => 'polling_units',
                ];
                $scope = $request->input('scope');

                if (isset($tables[$scope]) && $value !== null && $value !== '') {
                    if (! DB::table($tables[$scope])->where('code', $value)->exists()) {
                        $fail("The {$scope} code does not exist.");
                    }
                }
            }],
        ]);

        PermissionScope::updateOrCreate(
            ['holder_type' => $validated['holder_type'], 'holder_id' => $validated['holder_id'], 'permission' => $validated['permission']],
            [
                'scope' => $validated['scope'],
                'scope_value' => $validated['scope'] === 'global' ? null : ($validated['scope_value'] ?? null),
            ],
        );

        $this->forgetScopeCacheForHolder(
            $validated['holder_type'],
            (string) $validated['holder_id'],
            $validated['permission'],
        );

        AuditLogger::record(
            'admin.permission_scope_granted',
            null,
            null,
            $validated,
            $actor->id,
        );

        return response()->json(['message' => 'Permission scope saved.']);
    }

    /**
     * Revoke a permission scope (back to global).
     */
    public function destroyScope(Request $request, PermissionScope $scope): JsonResponse
    {
        $actor = $request->user();

        abort_if(
            $actor === null || ! $actor->hasPermission('roles.permissions.manage'),
            403,
            'You do not have permission to manage roles and permissions.',
        );

        $holderType = $scope->holder_type;
        $holderId = $scope->holder_id;
        $permission = $scope->permission;

        $scope->delete();

        $this->forgetScopeCacheForHolder($holderType, (string) $holderId, $permission);

        AuditLogger::record(
            'admin.permission_scope_revoked',
            null,
            null,
            ['holder_type' => $scope->holder_type, 'holder_id' => $holderId, 'permission' => $permission],
            $actor->id,
        );

        return response()->json(['message' => 'Permission scope revoked.']);
    }

    /**
     * Assign a role to a user (escalation-hardened).
     */
    public function assignRole(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();

        abort_if(
            $actor === null || ! $actor->hasPermission('roles.permissions.manage'),
            403,
            'You do not have permission to manage roles and permissions.',
        );

        $validated = $request->validate([
            'role' => ['required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]{2,39}$/'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);

        $expiresAt = isset($validated['expires_at'])
            ? Carbon::parse($validated['expires_at'])
            : null;

        $this->roleService->assign($actor, $user, $validated['role'], $expiresAt);

        return response()->json([
            'message' => "Role {$validated['role']} assigned to {$user->name}.",
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'role' => $user->role?->value,
                'role_expires_at' => $user->role_expires_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * End a user's role grant immediately (role is retained until re-granted).
     */
    public function revokeRole(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();

        abort_if(
            $actor === null || ! $actor->hasPermission('roles.permissions.manage'),
            403,
            'You do not have permission to manage roles and permissions.',
        );

        $this->roleService->revokeRoleAccess($actor, $user);

        return response()->json([
            'message' => "Role access revoked for {$user->name}.",
            'user' => [
                'id' => $user->id,
                'role' => $user->role?->value,
                'role_expires_at' => $user->role_expires_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Grant one temporary permission to a user.
     */
    public function grantUserPermission(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();

        abort_if(
            $actor === null || ! $actor->hasPermission('roles.permissions.manage'),
            403,
            'You do not have permission to manage roles and permissions.',
        );

        abort_if($actor->id === $user->id, 422, 'You cannot change your own permission overrides.');

        $validated = $request->validate([
            'permission' => ['required', 'string', Rule::in(Permission::values())],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $this->roleService->grantUserPermission(
            $user,
            $validated['permission'],
            $actor->id,
            $validated['note'] ?? null,
            isset($validated['expires_at']) ? Carbon::parse($validated['expires_at']) : null,
        );

        return response()->json(['message' => "Permission granted to {$user->name}."]);
    }

    /**
     * Explicitly deny one permission to a user until re-granted.
     */
    public function revokeUserPermission(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();

        abort_if(
            $actor === null || ! $actor->hasPermission('roles.permissions.manage'),
            403,
            'You do not have permission to manage roles and permissions.',
        );

        abort_if($actor->id === $user->id, 422, 'You cannot change your own permission overrides.');

        $validated = $request->validate([
            'permission' => ['required', 'string', Rule::in(Permission::values())],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $this->roleService->revokeUserPermission(
            $user,
            $validated['permission'],
            $actor->id,
            $validated['note'] ?? null,
        );

        return response()->json(['message' => "Permission denied for {$user->name}."]);
    }

    /**
     * Remove an override so the user inherits role access again.
     */
    public function clearUserPermission(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();

        abort_if(
            $actor === null || ! $actor->hasPermission('roles.permissions.manage'),
            403,
            'You do not have permission to manage roles and permissions.',
        );

        abort_if($actor->id === $user->id, 422, 'You cannot change your own permission overrides.');

        $validated = $request->validate([
            'permission' => ['required', 'string', Rule::in(Permission::values())],
        ]);

        $this->roleService->clearUserPermission($user, $validated['permission'], $actor->id);

        return response()->json(['message' => "Override cleared for {$user->name}."]);
    }

    /**
     * Grant one or many temporary permissions to a user.
     */
    public function grantUserPermissions(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();

        abort_if(
            $actor === null || ! $actor->hasPermission('roles.permissions.manage'),
            403,
            'You do not have permission to manage roles and permissions.',
        );

        abort_if($actor->id === $user->id, 422, 'You cannot change your own permission overrides.');

        $validated = $request->validate([
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['required', 'string', Rule::in(Permission::values())],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $this->roleService->grantUserPermissions(
            $user,
            $validated['permissions'],
            $actor->id,
            $validated['note'] ?? null,
            isset($validated['expires_at']) ? Carbon::parse($validated['expires_at']) : null,
        );

        $count = count(array_unique($validated['permissions']));

        return response()->json(['message' => "Granted {$count} permission(s) to {$user->name}."]);
    }

    /**
     * Explicitly deny one or many permissions until they are granted again.
     */
    public function revokeUserPermissions(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();

        abort_if(
            $actor === null || ! $actor->hasPermission('roles.permissions.manage'),
            403,
            'You do not have permission to manage roles and permissions.',
        );

        abort_if($actor->id === $user->id, 422, 'You cannot change your own permission overrides.');

        $validated = $request->validate([
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['required', 'string', Rule::in(Permission::values())],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $this->roleService->revokeUserPermissions(
            $user,
            $validated['permissions'],
            $actor->id,
            $validated['note'] ?? null,
        );

        $count = count(array_unique($validated['permissions']));

        return response()->json(['message' => "Denied {$count} permission(s) for {$user->name}."]);
    }

    /**
     * Clear overrides for one or many permissions so role access applies again.
     */
    public function clearUserPermissions(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();

        abort_if(
            $actor === null || ! $actor->hasPermission('roles.permissions.manage'),
            403,
            'You do not have permission to manage roles and permissions.',
        );

        abort_if($actor->id === $user->id, 422, 'You cannot change your own permission overrides.');

        $validated = $request->validate([
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['required', 'string', Rule::in(Permission::values())],
        ]);

        $this->roleService->clearUserPermissions($user, $validated['permissions'], $actor->id);

        $count = count(array_unique($validated['permissions']));

        return response()->json(['message' => "Cleared {$count} override(s) for {$user->name}."]);
    }

    /**
     * Suspend or restore a user's console access.
     */
    public function toggleAccess(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();

        abort_if(
            $actor === null || ! $actor->hasPermission('users.manage'),
            403,
            'You do not have permission to manage user access.',
        );

        abort_if($user->id === $actor->id, 422, 'You cannot change your own access.');

        $newStatus = $user->status === UserStatus::Active
            ? UserStatus::Suspended
            : UserStatus::Active;

        $user->update(['status' => $newStatus]);

        AuditLogger::record(
            'admin.user_access_toggled',
            $user,
            null,
            ['status' => $newStatus->value],
            $actor->id,
        );

        return response()->json([
            'message' => "{$user->name} is now {$newStatus->value}.",
            'status' => $newStatus->value,
        ]);
    }

    /**
     * JSON user list for the RBAC console.
     */
    public function users(Request $request): JsonResponse
    {
        $actor = $request->user();

        abort_if(
            $actor === null || ! $actor->hasPermission('users.users.view'),
            403,
            'You do not have permission to view users.',
        );

        $users = User::query()
            ->with('party')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn ($u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role?->value,
                'role_label' => $u->role?->label(),
                'role_expires_at' => $u->role_expires_at?->toIso8601String(),
                'role_expired' => $u->roleHasExpired(),
                'status' => $u->status->value,
                'status_label' => $u->status->label(),
                'party' => $u->party?->only(['name', 'acronym']),
            ])
            ->all();

        return response()->json(['data' => $users]);
    }

    private function humanizeRole(string $slug): string
    {
        return str($slug)->replace('_', ' ')->title()->toString();
    }

    private function forgetScopeCachesForRoleHolders(string $role): void
    {
        foreach (User::query()->where('role', $role)->pluck('id') as $holderId) {
            $this->scopeResolver->forgetForUser((int) $holderId);
        }
    }

    private function forgetScopeCacheForHolder(string $holderType, string $holderId, string $permission): void
    {
        $cache = app(\Illuminate\Contracts\Cache\Factory::class);

        if ($holderType === 'role') {
            foreach (User::query()->where('role', $holderId)->pluck('id') as $userId) {
                $cache->forget('permission.scopes.'.$userId.'.'.md5($permission));
            }

            return;
        }

        $cache->forget('permission.scopes.'.$holderId.'.'.md5($permission));
    }
}
