<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Support\WorkspaceResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkspaceAccessTest extends TestCase
{
    use RefreshDatabase;

    private function hrefsFor(User $user): array
    {
        return app(WorkspaceResolver::class)->adminHrefs($user->fresh());
    }

    public function test_admin_role_sees_role_permission_pages_and_situation_room(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin->value, 'status' => 'active']);
        $hrefs = $this->hrefsFor($admin);

        $this->assertContains('/admin/dashboard', $hrefs);
        $this->assertContains('/admin/parties', $hrefs);
        $this->assertContains('/admin/submissions', $hrefs);
        $this->assertContains('/admin/rbac', $hrefs);
        $this->assertContains('/situation-room', $hrefs);
    }

    public function test_custom_role_sees_only_pages_its_permissions_open(): void
    {
        Role::create(['slug' => 'field_auditor', 'name' => 'Field Auditor']);
        RolePermission::create(['role' => 'field_auditor', 'permission' => Permission::AnalyticsView->value, 'granted' => true]);
        RolePermission::create(['role' => 'field_auditor', 'permission' => Permission::SubmissionsView->value, 'granted' => true]);

        $auditor = User::factory()->create(['role' => 'field_auditor', 'status' => 'active']);
        $hrefs = $this->hrefsFor($auditor);

        $this->assertContains('/admin/analytics', $hrefs);
        $this->assertContains('/admin/submissions', $hrefs);
        $this->assertNotContains('/admin/parties', $hrefs);
        $this->assertNotContains('/admin/rbac', $hrefs);
        $this->assertNotContains('/situation-room', $hrefs);
    }

    public function test_viewer_has_dashboard_but_not_situation_room(): void
    {
        $viewer = User::factory()->create(['role' => UserRole::Viewer->value, 'status' => 'active']);
        $hrefs = $this->hrefsFor($viewer);

        $this->assertContains('/admin/dashboard', $hrefs);
        $this->assertNotContains('/situation-room', $hrefs);
        $this->assertNotContains('/admin/rbac', $hrefs);
    }

    public function test_analyst_sees_situation_room(): void
    {
        $analyst = User::factory()->create(['role' => UserRole::AnalystAdmin->value, 'status' => 'active']);
        $hrefs = $this->hrefsFor($analyst);

        $this->assertContains('/situation-room', $hrefs);
        $this->assertContains('/admin/analytics', $hrefs);
    }
}
