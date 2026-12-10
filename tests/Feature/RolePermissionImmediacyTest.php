<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Support\ScopeResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RolePermissionImmediacyTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        return User::factory()->create([
            'role' => UserRole::SuperAdmin->value,
            'status' => 'active',
        ]);
    }

    private function scopeCacheKey(User $user, string $permission): string
    {
        return 'permission.scopes.'.$user->id.'.'.md5($permission);
    }

    public function test_role_permission_revoke_and_regrant_apply_immediately_and_flush_holder_scope_cache(): void
    {
        Role::create(['slug' => 'field_auditor', 'name' => 'Field Auditor']);
        RolePermission::create([
            'role' => 'field_auditor',
            'permission' => Permission::SubmissionsView->value,
            'granted' => true,
        ]);

        $target = User::factory()->create([
            'role' => 'field_auditor',
            'status' => 'active',
        ]);
        $permission = Permission::SubmissionsView->value;
        $cacheKey = $this->scopeCacheKey($target, $permission);

        app(ScopeResolver::class)->contextFor($target, $permission);
        $this->assertNotNull(Cache::get($cacheKey));

        $this->assertTrue($target->fresh()->hasPermission($permission));

        $this->actingAs($this->superAdmin())->postJson('/api/admin/rbac/revoke', [
            'role' => 'field_auditor',
            'permission' => $permission,
        ])->assertOk();

        $this->assertFalse($target->fresh()->hasPermission($permission));
        $this->assertNull(Cache::get($cacheKey), 'Role revoke must flush holders\' cached scope decisions immediately.');

        $this->actingAs($this->superAdmin())->postJson('/api/admin/rbac/grant', [
            'role' => 'field_auditor',
            'permission' => $permission,
        ])->assertOk();

        $this->assertTrue($target->fresh()->hasPermission($permission));
    }

    public function test_role_scope_save_applies_immediately_and_flushes_holder_cache(): void
    {
        $state = \App\Models\State::factory()->create(['name' => 'Bauchi', 'code' => 'BA']);
        \App\Models\Lga::factory()->create(['name' => 'Bauchi', 'code' => 'BA-02', 'state_id' => $state->id]);

        Role::create(['slug' => 'field_auditor', 'name' => 'Field Auditor']);
        RolePermission::create([
            'role' => 'field_auditor',
            'permission' => Permission::SubmissionsView->value,
            'granted' => true,
        ]);

        $target = User::factory()->create([
            'role' => 'field_auditor',
            'status' => 'active',
        ]);
        $permission = Permission::SubmissionsView->value;
        $cacheKey = $this->scopeCacheKey($target, $permission);

        $context = app(ScopeResolver::class)->contextFor($target, $permission);
        $this->assertSame('global', $context['scope']);
        $this->assertNotNull(Cache::get($cacheKey));

        $this->actingAs($this->superAdmin())->postJson('/api/admin/rbac/scopes', [
            'holder_type' => 'role',
            'holder_id' => 'field_auditor',
            'permission' => $permission,
            'scope' => 'state',
            'scope_value' => 'BA',
        ])->assertOk();

        $this->assertNull(Cache::get($cacheKey), 'Saving a role scope must flush holders\' cached decisions immediately.');

        $context = app(ScopeResolver::class)->contextFor($target->fresh(), $permission);
        $this->assertSame('state', $context['scope']);
        $this->assertSame('BA', $context['scope_value']);

        $this->actingAs($this->superAdmin())->postJson('/api/admin/rbac/scopes', [
            'holder_type' => 'user',
            'holder_id' => (string) $target->id,
            'permission' => $permission,
            'scope' => 'lga',
            'scope_value' => 'BA-02',
        ])->assertOk();

        $context = app(ScopeResolver::class)->contextFor($target->fresh(), $permission);
        $this->assertSame('lga', $context['scope'], 'A user scope must win over the role scope immediately.');
        $this->assertSame('BA-02', $context['scope_value']);
    }
}
