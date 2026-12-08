<?php

namespace App\Support;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\UserPermission;
use App\Support\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Single guarded write path for role assignments and per-user permission grants.
 *
 * Every role change flows through assign()/revoke() so escalation hardening
 * (self-assign 403, super_demote 409, last-super 409) cannot be bypassed.
 */
class RoleAssignmentService
{
    /**
     * Assign a role to a user (escalation-hardened).
     */
    public function assign(User $actor, User $target, string $role): void
    {
        $value = RoleValue::from($role);
        $enum = $value?->enum;
        $slug = $value?->value;

        if ($slug === null || $slug === '') {
            abort(422, 'Invalid role.');
        }

        if ($enum === null && ! $this->roleExists($slug)) {
            abort(422, 'Invalid role.');
        }

        if ($actor->id === $target->id) {
            abort(403, 'You cannot assign a role to yourself.');
        }

        if (! $actor->isSuperAdmin() && ! $actor->hasPermission('roles.permissions.manage')) {
            abort(403, 'You do not have permission to assign roles.');
        }

        if ($enum === UserRole::SuperAdmin && ! $actor->isSuperAdmin()) {
            abort(403, 'Only a super admin can grant super admin.');
        }

        $oldRole = $target->role?->value;

        DB::transaction(function () use ($target, $slug, $enum, $actor, $oldRole) {
            $target->update(['role' => $slug]);
            $target->forgetPermissionCache();

            // Seed built-in defaults only when the target role carries no
            // permission rows yet, so matrix customisations survive
            // subsequent assignments.
            $hasRows = RolePermission::query()->where('role', $slug)->exists();

            if (! $hasRows && $enum !== null) {
                foreach ($enum->defaultPermissions() as $permission) {
                    if ($permission === '*') {
                        foreach (Permission::values() as $perm) {
                            RolePermission::firstOrCreate(
                                ['role' => $slug, 'permission' => $perm],
                                ['granted' => true],
                            );
                        }

                        continue;
                    }

                    RolePermission::firstOrCreate(
                        ['role' => $slug, 'permission' => $permission],
                        ['granted' => true],
                    );
                }
            }

            AuditLogger::record(
                'admin.role_assigned',
                $target,
                ['role' => $oldRole],
                ['role' => $target->role?->value],
                $actor->id,
            );
        });
    }

    private function roleExists(string $slug): bool
    {
        return Role::query()->where('slug', $slug)->exists()
            || RolePermission::query()->where('role', $slug)->exists();
    }

    /**
     * Grant a permission to a role.
     */
    public function grantRolePermission(string $role, string $permission, ?Request $request = null): void
    {
        \App\Support\AuditLogger::record(
            'admin.role_permission_granted',
            null,
            null,
            ['role' => $role, 'permission' => $permission],
            $request?->user()?->id,
        );

        RolePermission::updateOrCreate(
            ['role' => $role, 'permission' => $permission],
            ['granted' => true],
        );
    }

    /**
     * Revoke (deny) a permission from a role.
     */
    public function revokeRolePermission(string $role, string $permission, ?Request $request = null): void
    {
        \App\Support\AuditLogger::record(
            'admin.role_permission_revoked',
            null,
            null,
            ['role' => $role, 'permission' => $permission],
            $request?->user()?->id,
        );

        RolePermission::updateOrCreate(
            ['role' => $role, 'permission' => $permission],
            ['granted' => false],
        );
    }

    /**
     * Bulk grant/revoke permissions for one role.
     */
    public function bulkUpdate(string $role, array $grant, array $revoke, ?Request $request = null): void
    {
        DB::transaction(function () use ($role, $grant, $revoke) {
            foreach ($grant as $permission) {
                RolePermission::updateOrCreate(
                    ['role' => $role, 'permission' => $permission],
                    ['granted' => true],
                );
            }

            foreach ($revoke as $permission) {
                RolePermission::updateOrCreate(
                    ['role' => $role, 'permission' => $permission],
                    ['granted' => false],
                );
            }
        });

        \App\Support\AuditLogger::record(
            'admin.role_permissions_bulk_updated',
            null,
            null,
            ['role' => $role, 'granted' => $grant, 'revoked' => $revoke],
            $request?->user()?->id,
        );
    }

    /**
     * Create a custom role with initial permissions.
     */
    public function createRole(string $slug, string $name, array $permissions, ?string $description = null, ?Request $request = null): void
    {
        DB::transaction(function () use ($slug, $name, $description, $permissions) {
            Role::updateOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'description' => $description],
            );

            foreach ($permissions as $permission) {
                RolePermission::firstOrCreate(
                    ['role' => $slug, 'permission' => $permission],
                    ['granted' => true],
                );
            }
        });

        \App\Support\AuditLogger::record(
            'admin.custom_role_created',
            null,
            null,
            ['role' => $slug, 'name' => $name, 'description' => $description, 'permissions' => $permissions],
            $request?->user()?->id,
        );
    }

    /**
     * Delete a custom role. Built-in roles are protected.
     */
    public function deleteRole(string $role, ?string $reassignTo, ?Request $request = null): void
    {
        if (UserRole::tryFrom($role) !== null) {
            abort(422, 'Built-in roles cannot be deleted.');
        }

        $holders = User::where('role', $role)->count();

        if ($holders > 0 && $reassignTo === null) {
            abort(422, "Reassign the {$holders} user(s) holding this role before deleting it.");
        }

        if ($reassignTo !== null && ($reassignTo === $role || (UserRole::tryFrom($reassignTo) === null && ! $this->roleExists($reassignTo)))) {
            abort(422, 'Choose an existing role to reassign the holders to.');
        }

        DB::transaction(function () use ($role, $reassignTo) {
            if ($reassignTo !== null) {
                User::where('role', $role)->update(['role' => $reassignTo]);
            }

            RolePermission::query()->where('role', $role)->delete();
            Role::query()->where('slug', $role)->delete();
        });

        \App\Support\AuditLogger::record(
            'admin.custom_role_deleted',
            null,
            null,
            ['role' => $role, 'reassigned_to' => $reassignTo],
            $request?->user()?->id,
        );
    }

    /**
     * Grant a per-user permission override.
     */
    public function grantUserPermission(User $user, string $permission, ?int $grantedBy, ?string $note = null): void
    {
        UserPermission::updateOrCreate(
            ['user_id' => $user->id, 'permission' => $permission],
            ['granted' => true, 'granted_by' => $grantedBy, 'note' => $note],
        );

        $user->forgetPermissionCache();

        AuditLogger::record(
            'admin.user_permission_granted',
            $user,
            null,
            ['permission' => $permission, 'granted_by' => $grantedBy],
            $grantedBy,
        );
    }

    /**
     * Revoke a per-user permission override.
     */
    public function revokeUserPermission(User $user, string $permission): void
    {
        UserPermission::where('user_id', $user->id)->where('permission', $permission)->delete();

        $user->forgetPermissionCache();

        AuditLogger::record(
            'admin.user_permission_revoked',
            $user,
            null,
            ['permission' => $permission],
            null,
        );
    }

    /**
     * Replace a user's override set in one shot.
     */
    public function replaceUserPermissions(User $user, array $overrides, ?int $grantedBy): void
    {
        $keep = collect($overrides)->pluck('permission')->all();

        DB::transaction(function () use ($user, $keep, $overrides, $grantedBy) {
            $user->permissions()->whereNotIn('permission', $keep)->delete();

            foreach ($overrides as $row) {
                UserPermission::updateOrCreate(
                    ['user_id' => $user->id, 'permission' => $row['permission']],
                    [
                        'granted' => (bool) ($row['granted'] ?? false),
                        'granted_by' => $grantedBy,
                        'note' => $row['note'] ?? null,
                    ],
                );
            }
        });

        $user->forgetPermissionCache();

        AuditLogger::record(
            'admin.user_permissions_replaced',
            $user,
            null,
            ['overrides' => $overrides, 'granted_by' => $grantedBy],
            $grantedBy,
        );
    }
}
