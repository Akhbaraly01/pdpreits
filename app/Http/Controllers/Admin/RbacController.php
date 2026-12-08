<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\UserPermission;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RbacController extends Controller
{
    /**
     * Built-in roles. Custom roles can be created through the console.
     */
    public const CORE_ROLES = [
        'super_admin',
        'admin',
        'party_admin',
        'analyst_admin',
        'state_admin',
        'lga_admin',
        'situation_room_admin',
        'super_agent',
        'agent',
        'viewer',
    ];

    /**
     * All built-in roles with metadata.
     */
    public function roles(): JsonResponse
    {
        $roles = collect(UserRole::cases())->map(fn (UserRole $role) => [
            'role' => $role->value,
            'label' => $role->label(),
            'user_count' => User::where('role', $role->value)->count(),
            'is_core' => in_array($role->value, self::CORE_ROLES, true),
            'is_custom' => false,
            'is_retired' => false,
        ])->values()->all();

        $customRoles = RolePermission::query()
            ->whereNotIn('role', array_map(fn (UserRole $r) => $r->value, UserRole::cases()))
            ->distinct('role')
            ->pluck('role');

        foreach ($customRoles as $customRole) {
            $roles[] = [
                'role' => $customRole,
                'label' => $this->humanizeRole($customRole),
                'user_count' => User::where('role', $customRole)->count(),
                'is_core' => false,
                'is_custom' => true,
                'is_retired' => false,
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
     * Effective role -> permission matrix, plus denied rows for one-click restore.
     */
    public function matrix(): JsonResponse
    {
        $roles = collect(UserRole::cases())->map(fn (UserRole $role) => $role->value)->all();
        $customRoles = RolePermission::query()
            ->whereNotIn('role', $roles)
            ->distinct('role')
            ->pluck('role')
            ->all();

        $allRoles = array_values(array_unique(array_merge($roles, $customRoles)));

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

        $data = collect($allRoles)->map(function (string $role) use ($granted, $denied, $userCounts) {
            $enum = UserRole::tryFrom($role);

            return [
                'role' => $role,
                'label' => $enum?->label() ?? $this->humanizeRole($role),
                'permissions' => $granted[$role] ?? [],
                'user_count' => (int) ($userCounts[$role] ?? 0),
                'is_core' => in_array($role, self::CORE_ROLES, true),
                'is_custom' => $enum === null,
                'is_retired' => false,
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

        $this->ensureCanManagePermissions($request);

        RolePermission::updateOrCreate(
            ['role' => $validated['role'], 'permission' => $validated['permission']],
            ['granted' => true],
        );

        $this->audit('role_permission_granted', $validated['role'], $validated['permission'], $request);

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

        $this->ensureCanManagePermissions($request);

        RolePermission::updateOrCreate(
            ['role' => $validated['role'], 'permission' => $validated['permission']],
            ['granted' => false],
        );

        $this->audit('role_permission_revoked', $validated['role'], $validated['permission'], $request);

        return response()->json([
            'message' => "Revoked {$validated['permission']} from {$validated['role']}",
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

        $this->ensureCanManagePermissions($request);

        $grant = $validated['grant'] ?? [];
        $revoke = $validated['revoke'] ?? [];

        DB::transaction(function () use ($grant, $revoke, $validated) {
            foreach ($grant as $permission) {
                RolePermission::updateOrCreate(
                    ['role' => $validated['role'], 'permission' => $permission],
                    ['granted' => true],
                );
            }

            foreach ($revoke as $permission) {
                RolePermission::updateOrCreate(
                    ['role' => $validated['role'], 'permission' => $permission],
                    ['granted' => false],
                );
            }
        });

        $this->audit('role_permissions_bulk_updated', $validated['role'], null, $request, [
            'granted' => $grant,
            'revoked' => $revoke,
        ]);

        return response()->json([
            'message' => "Updated {$validated['role']} (".count($grant).' granted, '.count($revoke).' revoked)',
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

        $this->ensureCanManagePermissions($request);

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

        $this->audit('role_reset', $role, null, $request);

        return response()->json(['message' => "Role {$role} reset to defaults"]);
    }

    /**
     * Create a custom role with initial permissions.
     */
    public function createRole(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]{2,39}$/', 'not_in:'.implode(',', array_map(fn (UserRole $r) => $r->value, UserRole::cases()))],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in(Permission::values())],
        ]);

        $this->ensureCanManagePermissions($request);

        $slug = $validated['slug'];

        DB::transaction(function () use ($slug, $validated) {
            foreach ($validated['permissions'] ?? [] as $permission) {
                RolePermission::create(['role' => $slug, 'permission' => $permission, 'granted' => true]);
            }
        });

        $this->audit('custom_role_created', $slug, null, $request, [
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'permissions' => $validated['permissions'] ?? [],
        ]);

        return response()->json([
            'message' => "Role {$slug} created",
            'slug' => $slug,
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

        $this->ensureCanManagePermissions($request);

        $holders = User::where('role', $role)->count();

        $validated = $request->validate([
            'reassign_to' => ['nullable', 'string'],
        ]);

        $reassignTo = $validated['reassign_to'] ?? null;

        if ($holders > 0 && $reassignTo === null) {
            return response()->json([
                'message' => "Reassign the {$holders} user(s) holding this role before deleting it.",
                'holders' => $holders,
            ], 422);
        }

        if ($reassignTo !== null && ($reassignTo === $role || UserRole::tryFrom($reassignTo) === null)) {
            return response()->json([
                'message' => 'Choose an existing built-in role to reassign the holders to.',
            ], 422);
        }

        DB::transaction(function () use ($role, $reassignTo) {
            if ($reassignTo !== null) {
                User::where('role', $role)->update(['role' => $reassignTo]);
            }

            RolePermission::query()->where('role', $role)->delete();
        });

        $this->audit('custom_role_deleted', $role, null, $request, [
            'reassigned_to' => $reassignTo,
        ]);

        return response()->json(['message' => "Role {$role} deleted"]);
    }

    /**
     * Per-user permission overrides plus the role's effective defaults.
     */
    public function userPermissions(Request $request, User $user): JsonResponse
    {
        $this->ensureCanManagePermissions($request);

        $overrides = $user->permissions()->get()->map(fn ($row) => [
            'permission' => $row->permission,
            'granted' => (bool) $row->granted,
        ])->all();

        $rolePermissions = RolePermission::query()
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
        ]);
    }

    /**
     * Replace a user's override set in one shot.
     */
    public function updateUserPermissions(Request $request, User $user): JsonResponse
    {
        $this->ensureCanManagePermissions($request);

        $validated = $request->validate([
            'overrides' => ['nullable', 'array'],
            'overrides.*.permission' => ['required', 'string', Rule::in(Permission::values())],
            'overrides.*.granted' => ['required', 'boolean'],
        ]);

        $actor = $request->user();

        abort_if(
            $actor !== null && $actor->id === $user->id,
            422,
            'You cannot change your own permission overrides.',
        );

        $rows = collect($validated['overrides'] ?? []);

        DB::transaction(function () use ($user, $rows, $actor) {
            $keep = $rows->pluck('permission')->all();

            $user->permissions()->whereNotIn('permission', $keep)->delete();

            foreach ($rows as $row) {
                UserPermission::updateOrCreate(
                    ['user_id' => $user->id, 'permission' => $row['permission']],
                    [
                        'granted' => (bool) $row['granted'],
                        'granted_by' => $actor?->id,
                    ],
                );
            }
        });

        $this->audit('user_permissions_updated', $user->role?->value ?? '', null, $request, [
            'user_id' => $user->id,
            'overrides' => $rows->all(),
        ]);

        return response()->json(['message' => "Permissions updated for {$user->name}"]);
    }

    private function ensureCanManagePermissions(Request $request): void
    {
        $user = $request->user();

        abort_if(
            $user === null || ! $user->hasPermission('roles.permissions.manage'),
            403,
            'You do not have permission to manage roles and permissions.',
        );
    }

    private function humanizeRole(string $slug): string
    {
        return str($slug)->replace('_', ' ')->title()->toString();
    }

    private function audit(string $action, string $role, ?string $permission, Request $request, array $extra = []): void
    {
        $user = $request->user();

        AuditLogger::record(
            'admin.'.$action,
            null,
            null,
            array_merge([
                'role' => $role,
                'permission' => $permission,
                'performed_by' => $user?->id,
            ], $extra),
            $user?->id,
        );
    }
}
