<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomRoleRbacTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        return User::factory()->create([
            'role' => UserRole::SuperAdmin->value,
            'status' => 'active',
        ]);
    }

    public function test_custom_role_can_be_created_and_listed_even_with_zero_permissions(): void
    {
        $this->actingAs($this->superAdmin());

        $this->postJson('/api/admin/rbac/roles', [
            'name' => 'Field Auditor',
            'slug' => 'field_auditor',
            'description' => 'Read-only auditor',
            'permissions' => [],
        ])->assertStatus(201);

        $this->assertDatabaseHas('roles', [
            'slug' => 'field_auditor',
            'name' => 'Field Auditor',
        ]);

        $roles = $this->getJson('/api/admin/rbac/roles')->assertStatus(200)->json('data');
        $match = collect($roles)->firstWhere('role', 'field_auditor');
        $this->assertNotNull($match, 'Zero-permission custom role must remain visible in the roles list.');
        $this->assertSame('Field Auditor', $match['label']);
        $this->assertTrue($match['is_custom']);

        $matrix = $this->getJson('/api/admin/rbac/matrix')->assertStatus(200)->json('data');
        $this->assertNotNull(collect($matrix)->firstWhere('role', 'field_auditor'));
    }

    public function test_custom_role_can_be_assigned_and_enforces_db_permissions(): void
    {
        $this->actingAs($this->superAdmin());

        $this->postJson('/api/admin/rbac/roles', [
            'name' => 'Field Auditor',
            'slug' => 'field_auditor',
            'permissions' => [Permission::SubmissionsView->value],
        ])->assertStatus(201);

        $target = User::factory()->create([
            'role' => UserRole::Viewer->value,
            'status' => 'active',
        ]);

        $this->post('/api/admin/users/'.$target->id.'/assign-role', [
            'user_id' => $target->id,
            'role' => 'field_auditor',
        ])->assertStatus(200);

        $target->refresh();
        $this->assertSame('field_auditor', $target->role?->value);
        $this->assertTrue($target->hasPermission(Permission::SubmissionsView));
        $this->assertFalse($target->hasPermission(Permission::SubmissionsManage));

        // DB-backed grant takes effect without reseeding.
        $this->postJson('/api/admin/rbac/grant', [
            'role' => 'field_auditor',
            'permission' => Permission::SubmissionsVerify->value,
        ])->assertStatus(200);

        $this->assertTrue($target->fresh()->hasPermission(Permission::SubmissionsVerify));
        $this->assertTrue($target->fresh()->canVerify());

        // DB-backed revoke (deny row) blocks the permission.
        $this->postJson('/api/admin/rbac/revoke', [
            'role' => 'field_auditor',
            'permission' => Permission::SubmissionsVerify->value,
        ])->assertStatus(200);

        $this->assertFalse($target->fresh()->hasPermission(Permission::SubmissionsVerify));
    }

    public function test_reassignment_preserves_customised_role_permissions(): void
    {
        $this->actingAs($this->superAdmin());

        $this->postJson('/api/admin/rbac/roles', [
            'name' => 'Field Auditor',
            'slug' => 'field_auditor',
            'permissions' => [Permission::EvidenceView->value],
        ])->assertStatus(201);

        $target = User::factory()->create([
            'role' => UserRole::Viewer->value,
            'status' => 'active',
        ]);

        foreach (['field_auditor', UserRole::Agent->value, 'field_auditor'] as $role) {
            $this->post('/api/admin/users/'.$target->id.'/assign-role', [
                'user_id' => $target->id,
                'role' => $role,
            ])->assertStatus(200);
        }

        $roleRow = RolePermission::query()
            ->where('role', 'field_auditor')
            ->where('permission', Permission::EvidenceView->value)
            ->first();

        $this->assertNotNull($roleRow, 'Assigning a role away and back must not wipe its permissions.');
        $this->assertTrue($target->fresh()->hasPermission(Permission::EvidenceView));
    }

    public function test_unknown_custom_role_slug_is_rejected(): void
    {
        $this->actingAs($this->superAdmin());

        $target = User::factory()->create([
            'role' => UserRole::Viewer->value,
            'status' => 'active',
        ]);

        $this->post('/api/admin/users/'.$target->id.'/assign-role', [
            'user_id' => $target->id,
            'role' => 'ghost_role',
        ])->assertStatus(422);
    }

    public function test_builtin_alias_defaults_resolve_for_three_segment_permissions(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin->value,
            'status' => 'active',
        ]);

        $this->assertTrue($admin->hasPermission('users.users.view'));
        $this->assertTrue($admin->hasPermission('users.users.manage'));
        $this->assertTrue($admin->hasPermission(Permission::UsersView));
        $this->assertTrue($admin->hasPermission('settings.settings.manage'));
    }

    public function test_explicit_alias_deny_blocks_expanded_candidate(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin->value,
            'status' => 'active',
        ]);

        UserPermission::create([
            'user_id' => $admin->id,
            'permission' => 'users.view',
            'granted' => false,
        ]);

        $this->assertFalse($admin->fresh()->hasPermission('users.users.view'));
    }

    public function test_state_admin_can_verify_via_default_permission(): void
    {
        $stateAdmin = User::factory()->create([
            'role' => UserRole::StateAdmin->value,
            'status' => 'active',
        ]);

        $this->assertTrue($stateAdmin->canVerify());
        $this->assertTrue($stateAdmin->canAccessSituationRoom());
    }

    public function test_custom_user_role_round_trips_through_cast(): void
    {
        Role::create(['slug' => 'field_auditor', 'name' => 'Field Auditor']);

        $user = User::factory()->create([
            'role' => 'field_auditor',
            'status' => 'active',
        ]);

        $this->assertSame('field_auditor', $user->role?->value);
        $this->assertSame('Field Auditor', $user->role?->label());
        $this->assertFalse($user->role?->isCore());
        $this->assertTrue($user->role?->canAccessAdmin());
    }
}
