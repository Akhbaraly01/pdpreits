<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TimeLimitedAccessTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        return User::factory()->create([
            'role' => UserRole::SuperAdmin->value,
            'status' => 'active',
        ]);
    }

    private function target(string $role = UserRole::Viewer->value): User
    {
        return User::factory()->create([
            'role' => $role,
            'status' => 'active',
        ]);
    }

    public function test_temporary_role_access_expires_and_can_be_regranted(): void
    {
        $admin = $this->superAdmin();
        $target = $this->target();

        $this->actingAs($admin)->postJson("/api/admin/users/{$target->id}/assign-role", [
            'role' => UserRole::Admin->value,
            'expires_at' => now()->addHour()->toIso8601String(),
        ])->assertOk();

        $target->refresh();
        $this->assertFalse($target->roleHasExpired());
        $this->assertSame(UserRole::Admin->value, $target->activeRole()?->value);
        $this->assertTrue($target->hasPermission(Permission::RolesPermissionsManage));

        $this->actingAs($target)->get('/admin/rbac')->assertOk();

        $this->travel(2)->hours();

        $target->refresh();
        $this->assertTrue($target->roleHasExpired());
        $this->assertNull($target->activeRole());
        $this->assertFalse($target->hasPermission(Permission::RolesPermissionsManage));

        $this->actingAs($target)->get('/admin/rbac')->assertForbidden();

        $this->actingAs($admin)->postJson("/api/admin/users/{$target->id}/assign-role", [
            'role' => UserRole::Admin->value,
        ])->assertOk();

        $target->refresh();
        $this->assertFalse($target->roleHasExpired());
        $this->assertSame(UserRole::Admin->value, $target->activeRole()?->value);
        $this->assertTrue($target->hasPermission(Permission::RolesPermissionsManage));
    }

    public function test_temporary_permission_grant_expires_and_can_be_regranted(): void
    {
        $admin = $this->superAdmin();
        $target = $this->target();

        $this->actingAs($admin)->postJson("/api/admin/users/{$target->id}/permissions/grant", [
            'permission' => Permission::RolesPermissionsManage->value,
            'expires_at' => now()->addHour()->toIso8601String(),
            'note' => 'Temporary RBAC coverage',
        ])->assertOk();

        $this->assertTrue($target->fresh()->hasPermission(Permission::RolesPermissionsManage));
        $this->actingAs($target)->get('/admin/rbac')->assertOk();

        $this->travel(2)->hours();

        $this->assertFalse($target->fresh()->hasPermission(Permission::RolesPermissionsManage));
        $this->actingAs($target)->get('/admin/rbac')->assertForbidden();

        $this->actingAs($admin)->postJson("/api/admin/users/{$target->id}/permissions/grant", [
            'permission' => Permission::RolesPermissionsManage->value,
        ])->assertOk();

        $this->assertTrue($target->fresh()->hasPermission(Permission::RolesPermissionsManage));
    }

    public function test_explicit_deny_blocks_role_access_until_cleared_or_regranted(): void
    {
        $admin = $this->superAdmin();
        $target = $this->target(UserRole::Admin->value);

        $this->assertTrue($target->hasPermission(Permission::SubmissionsView));

        $this->actingAs($admin)->postJson("/api/admin/users/{$target->id}/permissions/revoke", [
            'permission' => Permission::SubmissionsView->value,
            'note' => 'Temporary investigation hold',
        ])->assertOk();

        $this->assertFalse($target->fresh()->hasPermission(Permission::SubmissionsView));
        $this->assertDatabaseHas('user_permissions', [
            'user_id' => $target->id,
            'permission' => Permission::SubmissionsView->value,
            'granted' => false,
            'expires_at' => null,
        ]);

        $this->actingAs($admin)->postJson("/api/admin/users/{$target->id}/permissions/grant", [
            'permission' => Permission::SubmissionsView->value,
        ])->assertOk();

        $this->assertTrue($target->fresh()->hasPermission(Permission::SubmissionsView));

        $this->actingAs($admin)->postJson("/api/admin/users/{$target->id}/permissions/revoke", [
            'permission' => Permission::SubmissionsView->value,
        ])->assertOk();
        $this->actingAs($admin)->postJson("/api/admin/users/{$target->id}/permissions/clear", [
            'permission' => Permission::SubmissionsView->value,
        ])->assertOk();

        $this->assertTrue($target->fresh()->hasPermission(Permission::SubmissionsView));
        $this->assertDatabaseMissing('user_permissions', [
            'user_id' => $target->id,
            'permission' => Permission::SubmissionsView->value,
        ]);
    }

    public function test_multiple_permission_overrides_can_be_granted_denied_regranted_and_cleared(): void
    {
        $admin = $this->superAdmin();
        $target = $this->target();

        $this->actingAs($admin)->postJson("/api/admin/users/{$target->id}/permissions/grant-many", [
            'permissions' => [
                Permission::SubmissionsView->value,
                Permission::EvidenceView->value,
                Permission::RolesPermissionsManage->value,
            ],
            'expires_at' => now()->addHour()->toIso8601String(),
            'note' => 'Temporary multi-permission grant',
        ])->assertOk();

        $fresh = $target->fresh();
        $this->assertTrue($fresh->hasPermission(Permission::SubmissionsView));
        $this->assertTrue($fresh->hasPermission(Permission::EvidenceView));
        $this->assertTrue($fresh->hasPermission(Permission::RolesPermissionsManage));
        $this->assertSame(3, UserPermission::where('user_id', $target->id)->where('granted', true)->count());

        $this->travel(2)->hours();

        $fresh = $target->fresh();
        $this->assertFalse($fresh->hasPermission(Permission::SubmissionsView));
        $this->assertFalse($fresh->hasPermission(Permission::EvidenceView));
        $this->assertFalse($fresh->hasPermission(Permission::RolesPermissionsManage));

        $adminTarget = $this->target(UserRole::Admin->value);
        $this->assertTrue($adminTarget->hasPermission(Permission::SubmissionsView));
        $this->assertTrue($adminTarget->hasPermission(Permission::EvidenceView));

        $this->actingAs($admin)->postJson("/api/admin/users/{$adminTarget->id}/permissions/revoke-many", [
            'permissions' => [
                Permission::SubmissionsView->value,
                Permission::EvidenceView->value,
            ],
            'note' => 'Reduce access until re-granted',
        ])->assertOk();

        $freshAdminTarget = $adminTarget->fresh();
        $this->assertFalse($freshAdminTarget->hasPermission(Permission::SubmissionsView));
        $this->assertFalse($freshAdminTarget->hasPermission(Permission::EvidenceView));

        $this->actingAs($admin)->postJson("/api/admin/users/{$adminTarget->id}/permissions/grant-many", [
            'permissions' => [Permission::SubmissionsView->value],
        ])->assertOk();

        $freshAdminTarget = $adminTarget->fresh();
        $this->assertTrue($freshAdminTarget->hasPermission(Permission::SubmissionsView));
        $this->assertFalse($freshAdminTarget->hasPermission(Permission::EvidenceView));

        $this->actingAs($admin)->postJson("/api/admin/users/{$adminTarget->id}/permissions/clear-many", [
            'permissions' => [Permission::EvidenceView->value],
        ])->assertOk();

        $this->assertTrue($adminTarget->fresh()->hasPermission(Permission::EvidenceView));
        $this->assertDatabaseMissing('user_permissions', [
            'user_id' => $adminTarget->id,
            'permission' => Permission::EvidenceView->value,
        ]);

        $this->actingAs($admin)->postJson("/api/admin/users/{$adminTarget->id}/permissions/grant-many", [
            'permissions' => ['not.a.permission'],
        ])->assertStatus(422);
    }

    public function test_revoke_role_access_keeps_role_for_audit_but_blocks_permissions(): void
    {
        $admin = $this->superAdmin();
        $target = $this->target(UserRole::Admin->value);

        $this->actingAs($admin)->postJson("/api/admin/users/{$target->id}/revoke-role")
            ->assertOk();

        $target->refresh();
        $this->assertSame(UserRole::Admin->value, $target->role?->value);
        $this->assertTrue($target->roleHasExpired());
        $this->assertNull($target->activeRole());
        $this->assertFalse($target->hasPermission(Permission::RolesPermissionsManage));

        $this->actingAs($admin)->postJson("/api/admin/users/{$target->id}/assign-role", [
            'role' => UserRole::Admin->value,
        ])->assertOk();

        $this->assertTrue($target->fresh()->hasPermission(Permission::RolesPermissionsManage));
    }

    public function test_super_admin_role_cannot_be_time_limited(): void
    {
        $admin = $this->superAdmin();
        $target = $this->target();

        $this->actingAs($admin)->postJson("/api/admin/users/{$target->id}/assign-role", [
            'role' => UserRole::SuperAdmin->value,
            'expires_at' => now()->addDay()->toIso8601String(),
        ])->assertStatus(422);

        $this->assertSame(UserRole::Viewer->value, $target->fresh()->role?->value);
        $this->assertNull($target->fresh()->role_expires_at);
    }

    public function test_last_active_super_admin_cannot_be_demoted_or_revoked(): void
    {
        $delegatedAdmin = $this->target(UserRole::Admin->value);
        $onlySuperAdmin = $this->target(UserRole::SuperAdmin->value);

        $this->actingAs($delegatedAdmin)->postJson("/api/admin/users/{$onlySuperAdmin->id}/assign-role", [
            'role' => UserRole::Viewer->value,
        ])->assertStatus(409);

        $this->actingAs($delegatedAdmin)->postJson("/api/admin/users/{$onlySuperAdmin->id}/revoke-role")
            ->assertStatus(409);

        $this->assertSame(UserRole::SuperAdmin->value, $onlySuperAdmin->fresh()->role?->value);
        $this->assertFalse($onlySuperAdmin->fresh()->roleHasExpired());
    }

    public function test_expired_user_override_is_ignored(): void
    {
        $target = $this->target();

        UserPermission::create([
            'user_id' => $target->id,
            'permission' => Permission::RolesPermissionsManage->value,
            'granted' => true,
            'expires_at' => now()->subMinute(),
        ]);

        $this->assertFalse($target->fresh()->hasPermission(Permission::RolesPermissionsManage));
        $this->actingAs($target)->get('/admin/rbac')->assertForbidden();
    }

    public function test_admin_can_suspend_and_restore_user_access(): void
    {
        $admin = $this->superAdmin();
        $target = $this->target();

        $this->actingAs($admin)->postJson("/api/admin/users/{$target->id}/toggle-access")
            ->assertOk()
            ->assertJsonPath('status', UserStatus::Suspended->value);

        $this->assertSame(UserStatus::Suspended, $target->fresh()->status);

        $this->actingAs($admin)->postJson("/api/admin/users/{$target->id}/toggle-access")
            ->assertOk()
            ->assertJsonPath('status', UserStatus::Active->value);

        $this->assertSame(UserStatus::Active, $target->fresh()->status);
    }

    public function test_users_cannot_change_their_own_access(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->postJson("/api/admin/users/{$admin->id}/revoke-role")
            ->assertForbidden();

        $this->actingAs($admin)->postJson("/api/admin/users/{$admin->id}/permissions/revoke", [
            'permission' => Permission::SubmissionsView->value,
        ])->assertStatus(422);
    }
}
