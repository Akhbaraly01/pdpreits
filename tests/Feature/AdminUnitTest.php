<?php

namespace Tests\Feature;

use App\Models\User;
use App\Enums\UserRole;
use App\Enums\Permission;
use App\Support\WorkspaceResolver;
use Tests\TestCase;

class AdminUnitTest extends TestCase
{
    public function test_user_role_enum_has_expected_cases(): void
    {
        $cases = UserRole::cases();
        $this->assertCount(10, $cases);
        $this->assertContains(UserRole::SuperAdmin, $cases);
        $this->assertContains(UserRole::Agent, $cases);
        $this->assertContains(UserRole::Viewer, $cases);
    }

    public function test_permission_catalog_has_expected_modules(): void
    {
        $catalog = Permission::catalog();
        $this->assertArrayHasKey('users', $catalog);
        $this->assertArrayHasKey('roles', $catalog);
        $this->assertArrayHasKey('parties', $catalog);
        $this->assertArrayHasKey('elections', $catalog);
        $this->assertArrayHasKey('submissions', $catalog);
        $this->assertArrayHasKey('state_summary', $catalog);
        $this->assertArrayHasKey('lga_summary', $catalog);
        $this->assertArrayHasKey('ward_summary', $catalog);
        $this->assertArrayHasKey('polling_unit_results', $catalog);
    }

    public function test_permission_aliases_resolve(): void
    {
        $this->assertSame('users.users.view', Permission::alias('users.view')[0]);
        $this->assertSame('roles.permissions.manage', Permission::alias('roles.manage')[0]);
        $this->assertSame('state_summary.state_summary.upload_ec8d', Permission::alias('state_summary.upload_ec8d')[0]);
    }

    public function test_workspace_resolver_returns_landing_paths(): void
    {
        $resolver = app(WorkspaceResolver::class);

        $this->assertSame('/admin/dashboard', $resolver->landingPath(UserRole::SuperAdmin));
        $this->assertSame('/admin/states', $resolver->landingPath(UserRole::StateAdmin));
        $this->assertSame('/submission/create', $resolver->landingPath(UserRole::Agent));
    }

    public function test_workspace_resolver_is_national(): void
    {
        $resolver = app(WorkspaceResolver::class);
        $superAdmin = new User(['role' => UserRole::SuperAdmin->value, 'status' => 'active']);
        $stateAdmin = new User(['role' => UserRole::StateAdmin->value, 'status' => 'active']);

        $this->assertTrue($resolver->isNational($superAdmin));
        $this->assertFalse($resolver->isNational($stateAdmin));
    }

    public function test_admin_console_roles_include_super_admin(): void
    {
        $resolver = app(WorkspaceResolver::class);
        $superAdmin = new User(['role' => UserRole::SuperAdmin->value, 'status' => 'active']);
        $other = new User(['role' => UserRole::Agent->value, 'status' => 'active']);

        $this->assertTrue($resolver->canSee($superAdmin, $other));
    }
}
