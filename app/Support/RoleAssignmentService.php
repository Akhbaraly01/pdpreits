<?php

namespace App\Support;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\UserPermission;
use App\Support\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Single guarded write path for role assignments and per-user permission grants.
 *
 * Every role change flows through assign()/revokeRoleAccess() so escalation
 * hardening (self-assign 403, last-super 409) cannot be bypassed.
 */
class RoleAssignmentService
{
    public function __construct(private readonly ScopeResolver $scopeResolver) {}

    /**
     * Assign a role to a user (escalation-hardened), optionally until a deadline.
     */
    public function assign(User $actor, User $target, string $role, ?CarbonInterface $expiresAt = null): void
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

        if ($slug === UserRole::SuperAdmin->value && $expiresAt !== null) {
            abort(422, 'The super admin role must remain permanent.');
        }

        if ($expiresAt !== null && $expiresAt->getTimestamp() <= now()->getTimestamp()) {
            abort(422, 'Access expiry must be in the future.');
        }

        if ($this->isActiveSuperAdmin($target) && $slug !== UserRole::SuperAdmin->value) {
            $this->ensureAnotherActiveSuperAdmin($target);
        }

        $oldRole = $target->role?->value;
        $oldExpiry = $target->role_expires_at?->toIso8601String();

        DB::transaction(function () use ($target, $slug, $enum, $actor, $oldRole, $oldExpiry, $expiresAt) {
            $target->update(['role' => $slug, 'role_expires_at' => $expiresAt]);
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
                ['role' => $oldRole, 'role_expires_at' => $oldExpiry],
                ['role' => $target->role?->value, 'role_expires_at' => $target->role_expires_at?->toIso8601String()],
                $actor->id,
            );
        });

        $this->scopeResolver->forgetForUser($target->id);
    }

    /**
     * Immediately end the target's current role grant (revocable until re-granted).
     */
    public function revokeRoleAccess(User $actor, User $target): void
    {
        if ($actor->id === $target->id) {
            abort(403, 'You cannot revoke your own role access.');
        }

        if (! $actor->isSuperAdmin() && ! $actor->hasPermission('roles.permissions.manage')) {
            abort(403, 'You do not have permission to revoke roles.');
        }

        if ($this->isActiveSuperAdmin($target)) {
            $this->ensureAnotherActiveSuperAdmin($target);
        }

        $oldExpiry = $target->role_expires_at?->toIso8601String();
        $revokedAt = now();

        DB::transaction(function () use ($target, $actor, $oldExpiry, $revokedAt): void {
            $target->update(['role_expires_at' => $revokedAt]);
            $target->forgetPermissionCache();

            AuditLogger::record(
                'admin.role_access_revoked',
                $target,
                ['role' => $target->role?->value, 'role_expires_at' => $oldExpiry],
                ['role' => $target->role?->value, 'role_expires_at' => $revokedAt->toIso8601String()],
                $actor->id,
            );
        });

        $this->scopeResolver->forgetForUser($target->id);
    }

    private function isActiveSuperAdmin(User $user): bool
    {
        return $user->role?->value === UserRole::SuperAdmin->value
            && ! $user->roleHasExpired()
            && $user->status === UserStatus::Active;
    }

    private function ensureAnotherActiveSuperAdmin(User $target): void
    {
        $exists = User::query()
            ->where('role', UserRole::SuperAdmin->value)
            ->where('id', '!=', $target->id)
            ->where('status', UserStatus::Active->value)
            ->where(function ($query): void {
                $query->whereNull('role_expires_at')->orWhere('role_expires_at', '>', now());
            })
            ->exists();

        abort_if(! $exists, 409, 'At least one active super admin is required.');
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

        $this->forgetScopeCachesForRoleHolders($role);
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

        $this->forgetScopeCachesForRoleHolders($role);
    }

    /**
     * Remove a role's explicit grant/deny row so the permission inherits
     * the built-in role defaults again.
     */
    public function inheritRolePermission(string $role, string $permission, ?Request $request = null): void
    {
        RolePermission::query()
            ->where('role', $role)
            ->where('permission', $permission)
            ->delete();

        $this->forgetScopeCachesForRoleHolders($role);

        \App\Support\AuditLogger::record(
            'admin.role_permission_inherited',
            null,
            null,
            ['role' => $role, 'permission' => $permission],
            $request?->user()?->id,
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

        $this->forgetScopeCachesForRoleHolders($role);

        \App\Support\AuditLogger::record(
            'admin.role_permissions_bulk_updated',
            null,
            null,
            ['role' => $role, 'granted' => $grant, 'revoked' => $revoke],
            $request?->user()?->id,
        );
    }

    /**
     * Forget cached scope decisions for everyone holding a role, so a
     * super-admin permission change applies on their very next request.
     */
    private function forgetScopeCachesForRoleHolders(string $role): void
    {
        foreach (User::query()->where('role', $role)->pluck('id') as $holderId) {
            $this->scopeResolver->forgetForUser((int) $holderId);
        }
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

        $holderIds = User::where('role', $role)->pluck('id');

        DB::transaction(function () use ($role, $reassignTo) {
            if ($reassignTo !== null) {
                User::where('role', $role)->update(['role' => $reassignTo, 'role_expires_at' => null]);
            }

            RolePermission::query()->where('role', $role)->delete();
            Role::query()->where('slug', $role)->delete();
        });

        foreach ($holderIds as $holderId) {
            $this->scopeResolver->forgetForUser((int) $holderId);
        }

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
    public function grantUserPermission(
        User $user,
        string $permission,
        ?int $grantedBy,
        ?string $note = null,
        ?CarbonInterface $expiresAt = null,
    ): void {
        $old = UserPermission::query()
            ->where('user_id', $user->id)
            ->where('permission', $permission)
            ->first();

        UserPermission::updateOrCreate(
            ['user_id' => $user->id, 'permission' => $permission],
            ['granted' => true, 'granted_by' => $grantedBy, 'note' => $note, 'expires_at' => $expiresAt],
        );

        $user->forgetPermissionCache();
        $this->scopeResolver->forgetForUser($user->id);

        AuditLogger::record(
            'admin.user_permission_granted',
            $user,
            ['permission' => $permission, 'granted' => $old?->granted, 'expires_at' => $old?->expires_at?->toIso8601String()],
            [
                'permission' => $permission,
                'granted' => true,
                'granted_by' => $grantedBy,
                'note' => $note,
                'expires_at' => $expiresAt?->toIso8601String(),
            ],
            $grantedBy,
        );
    }

    /**
     * Explicitly deny a permission to one user until a super admin re-grants it.
     */
    public function revokeUserPermission(User $user, string $permission, ?int $grantedBy = null, ?string $note = null): void
    {
        $old = UserPermission::query()
            ->where('user_id', $user->id)
            ->where('permission', $permission)
            ->first();

        UserPermission::updateOrCreate(
            ['user_id' => $user->id, 'permission' => $permission],
            ['granted' => false, 'granted_by' => $grantedBy, 'note' => $note, 'expires_at' => null],
        );

        $user->forgetPermissionCache();
        $this->scopeResolver->forgetForUser($user->id);

        AuditLogger::record(
            'admin.user_permission_revoked',
            $user,
            ['permission' => $permission, 'granted' => $old?->granted, 'expires_at' => $old?->expires_at?->toIso8601String()],
            ['permission' => $permission, 'granted' => false, 'granted_by' => $grantedBy, 'note' => $note],
            $grantedBy,
        );
    }

    /**
     * Remove a per-user override so the user inherits role access again.
     */
    public function clearUserPermission(User $user, string $permission, ?int $grantedBy = null): void
    {
        $old = UserPermission::query()
            ->where('user_id', $user->id)
            ->where('permission', $permission)
            ->first();

        UserPermission::where('user_id', $user->id)->where('permission', $permission)->delete();

        $user->forgetPermissionCache();
        $this->scopeResolver->forgetForUser($user->id);

        AuditLogger::record(
            'admin.user_permission_cleared',
            $user,
            ['permission' => $permission, 'granted' => $old?->granted, 'expires_at' => $old?->expires_at?->toIso8601String()],
            ['permission' => $permission, 'cleared' => true],
            $grantedBy,
        );
    }

    /**
     * Grant the same override to many permissions in one transaction.
     *
     * @param  string[]  $permissions
     */
    public function grantUserPermissions(
        User $user,
        array $permissions,
        ?int $grantedBy,
        ?string $note = null,
        ?CarbonInterface $expiresAt = null,
    ): void {
        $permissions = array_values(array_unique($permissions));

        DB::transaction(function () use ($user, $permissions, $grantedBy, $note, $expiresAt): void {
            foreach ($permissions as $permission) {
                UserPermission::updateOrCreate(
                    ['user_id' => $user->id, 'permission' => $permission],
                    ['granted' => true, 'granted_by' => $grantedBy, 'note' => $note, 'expires_at' => $expiresAt],
                );
            }
        });

        $user->forgetPermissionCache();
        $this->scopeResolver->forgetForUser($user->id);

        AuditLogger::record(
            'admin.user_permissions_granted',
            $user,
            null,
            [
                'permissions' => $permissions,
                'granted' => true,
                'granted_by' => $grantedBy,
                'note' => $note,
                'expires_at' => $expiresAt?->toIso8601String(),
            ],
            $grantedBy,
        );
    }

    /**
     * Explicitly deny many permissions until they are granted again.
     *
     * @param  string[]  $permissions
     */
    public function revokeUserPermissions(
        User $user,
        array $permissions,
        ?int $grantedBy = null,
        ?string $note = null,
    ): void {
        $permissions = array_values(array_unique($permissions));

        DB::transaction(function () use ($user, $permissions, $grantedBy, $note): void {
            foreach ($permissions as $permission) {
                UserPermission::updateOrCreate(
                    ['user_id' => $user->id, 'permission' => $permission],
                    ['granted' => false, 'granted_by' => $grantedBy, 'note' => $note, 'expires_at' => null],
                );
            }
        });

        $user->forgetPermissionCache();
        $this->scopeResolver->forgetForUser($user->id);

        AuditLogger::record(
            'admin.user_permissions_revoked',
            $user,
            null,
            [
                'permissions' => $permissions,
                'granted' => false,
                'granted_by' => $grantedBy,
                'note' => $note,
            ],
            $grantedBy,
        );
    }

    /**
     * Clear overrides for many permissions so role access applies again.
     *
     * @param  string[]  $permissions
     */
    public function clearUserPermissions(User $user, array $permissions, ?int $grantedBy = null): void
    {
        $permissions = array_values(array_unique($permissions));

        DB::transaction(function () use ($user, $permissions): void {
            UserPermission::query()
                ->where('user_id', $user->id)
                ->whereIn('permission', $permissions)
                ->delete();
        });

        $user->forgetPermissionCache();
        $this->scopeResolver->forgetForUser($user->id);

        AuditLogger::record(
            'admin.user_permissions_cleared',
            $user,
            null,
            ['permissions' => $permissions, 'cleared' => true],
            $grantedBy,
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
                        'expires_at' => $row['expires_at'] ?? null,
                    ],
                );
            }
        });

        $user->forgetPermissionCache();
        $this->scopeResolver->forgetForUser($user->id);

        AuditLogger::record(
            'admin.user_permissions_replaced',
            $user,
            null,
            ['overrides' => $overrides, 'granted_by' => $grantedBy],
            $grantedBy,
        );
    }
}
