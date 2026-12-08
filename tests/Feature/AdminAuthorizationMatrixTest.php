<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Party;
use App\Models\Election;
use App\Models\ResultSubmission;
use App\Enums\UserRole;
use App\Enums\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuthorizationMatrixTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_ROLES = [
        UserRole::SuperAdmin->value,
        UserRole::Admin->value,
        UserRole::PartyAdmin->value,
        UserRole::AnalystAdmin->value,
        UserRole::StateAdmin->value,
        UserRole::LgaAdmin->value,
        UserRole::SituationRoomAdmin->value,
        UserRole::SuperAgent->value,
        UserRole::Agent->value,
        UserRole::Viewer->value,
    ];

    /** @var array<string, string[]> role => allowed admin paths */
    private const ROLE_PATHS = [
        UserRole::SuperAdmin->value => [
            '/admin/dashboard', '/admin/users', '/admin/rbac', '/admin/parties',
            '/admin/elections', '/admin/candidates', '/admin/submissions',
            '/admin/audit-logs', '/admin/analytics', '/admin/settings',
            '/admin/states', '/admin/lgas', '/admin/geography', '/admin/hierarchy',
            '/admin/agent-assignments',
        ],
        UserRole::Admin->value => [
            '/admin/dashboard', '/admin/users', '/admin/rbac', '/admin/parties',
            '/admin/elections', '/admin/candidates', '/admin/submissions',
            '/admin/audit-logs', '/admin/analytics', '/admin/settings',
            '/admin/states', '/admin/lgas', '/admin/geography', '/admin/hierarchy',
            '/admin/agent-assignments',
        ],
        UserRole::StateAdmin->value => [
            '/admin/dashboard', '/admin/candidates', '/admin/submissions',
            '/admin/analytics', '/admin/states', '/admin/geography', '/admin/hierarchy',
        ],
        UserRole::LgaAdmin->value => [
            '/admin/dashboard', '/admin/candidates', '/admin/submissions',
            '/admin/analytics', '/admin/lgas', '/admin/geography',
        ],
        UserRole::Viewer->value => [
            '/admin/dashboard', '/admin/candidates', '/admin/submissions',
        ],
    ];

    public function test_super_admin_can_access_all_admin_pages(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::SuperAdmin->value,
            'status' => 'active',
        ]);

        $this->actingAs($user);

        foreach (self::ROLE_PATHS[UserRole::SuperAdmin->value] as $path) {
            $response = $this->get($path);
            $response->assertStatus(200);
        }
    }

    public function test_role_based_access_is_enforced(): void
    {
        // State admin cannot access users management
        $stateAdmin = User::factory()->create([
            'role' => UserRole::StateAdmin->value,
            'status' => 'active',
        ]);

        $this->actingAs($stateAdmin);
        $this->get('/admin/users')->assertStatus(403);

        // LGA admin cannot access states
        $lgaAdmin = User::factory()->create([
            'role' => UserRole::LgaAdmin->value,
            'status' => 'active',
        ]);

        $this->actingAs($lgaAdmin);
        $this->get('/admin/states')->assertStatus(403);

        // Viewer cannot access RBAC
        $viewer = User::factory()->create([
            'role' => UserRole::Viewer->value,
            'status' => 'active',
        ]);

        $this->actingAs($viewer);
        $this->get('/admin/rbac')->assertStatus(403);
    }

    public function test_unauthenticated_user_is_redirected_to_login(): void
    {
        $this->get('/admin/dashboard')->assertRedirect('/login');
    }

    public function test_rbac_api_returns_roles(): void
    {
        $superAdmin = User::factory()->create([
            'role' => UserRole::SuperAdmin->value,
            'status' => 'active',
        ]);

        $this->actingAs($superAdmin);
        $response = $this->get('/api/admin/rbac/roles');
        $response->assertStatus(200);
        $json = $response->json('data');
        $this->assertIsArray($json);
        $this->assertGreaterThan(0, count($json));
    }

    public function test_rbac_api_returns_permissions(): void
    {
        $superAdmin = User::factory()->create([
            'role' => UserRole::SuperAdmin->value,
            'status' => 'active',
        ]);

        $this->actingAs($superAdmin);
        $response = $this->get('/api/admin/rbac/permissions');
        $response->assertStatus(200);
        $response->assertJsonStructure(['data' => ['users', 'roles', 'parties', 'elections', 'submissions', 'state_summary', 'lga_summary', 'ward_summary', 'polling_unit_results']]);
    }

    public function test_rbac_api_returns_matrix(): void
    {
        $superAdmin = User::factory()->create([
            'role' => UserRole::SuperAdmin->value,
            'status' => 'active',
        ]);

        $this->actingAs($superAdmin);
        $response = $this->get('/api/admin/rbac/matrix');
        $response->assertStatus(200);
        $json = $response->json();
        $this->assertIsArray($json['data']);
        $this->assertIsArray($json['denied']);
    }

    public function test_non_super_admin_cannot_access_rbac_api(): void
    {
        $stateAdmin = User::factory()->create([
            'role' => UserRole::StateAdmin->value,
            'status' => 'active',
        ]);

        $this->actingAs($stateAdmin);
        $this->get('/api/admin/rbac/roles')->assertStatus(403);
    }

    public function test_permission_catalog_has_expected_entries(): void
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

    public function test_dashboard_returns_stats(): void
    {
        $superAdmin = User::factory()->create([
            'role' => UserRole::SuperAdmin->value,
            'status' => 'active',
        ]);

        Party::factory()->count(3)->create();
        Election::factory()->count(5)->create();
        ResultSubmission::factory()->count(10)->create();

        $this->actingAs($superAdmin);
        $response = $this->get('/admin/dashboard');
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page->has('stats'));
    }

    public function test_workspace_resolver_returns_landing_path(): void
    {
        $resolver = app(\App\Support\WorkspaceResolver::class);

        $this->assertSame('/admin/dashboard', $resolver->landingPath(UserRole::SuperAdmin));
        $this->assertSame('/admin/states', $resolver->landingPath(UserRole::StateAdmin));
        $this->assertSame('/submission/create', $resolver->landingPath(UserRole::Agent));
    }

    public function test_user_can_have_permission_overrides(): void
    {
        $superAdmin = User::factory()->create([
            'role' => UserRole::SuperAdmin->value,
            'status' => 'active',
        ]);
        $target = User::factory()->create([
            'role' => UserRole::Agent->value,
            'status' => 'active',
        ]);

        $this->actingAs($superAdmin);

        // Grant a permission to the agent
        $this->post('/api/admin/users/'.$target->id.'/permissions', [
            'overrides' => [
                ['permission' => 'submissions.submissions.verify', 'granted' => true],
            ],
        ])->assertStatus(200);

        // Verify the agent now has the permission through override
        $target->refresh();
        $this->assertTrue($target->hasPermission('submissions.submissions.verify'));
    }

    public function test_role_assignment_is_escalation_hardened(): void
    {
        $superAdmin = User::factory()->create([
            'role' => UserRole::SuperAdmin->value,
            'status' => 'active',
        ]);
        $admin = User::factory()->create([
            'role' => UserRole::Admin->value,
            'status' => 'active',
        ]);
        $target = User::factory()->create([
            'role' => UserRole::Agent->value,
            'status' => 'active',
        ]);

        $this->actingAs($superAdmin);

        // Super admin can assign role
        $this->post('/api/admin/users/'.$target->id.'/assign-role', [
            'user_id' => $target->id,
            'role' => UserRole::StateAdmin->value,
        ])->assertStatus(200);

        // Admin cannot assign super admin role
        $this->actingAs($admin);
        $this->post('/api/admin/users/'.$target->id.'/assign-role', [
            'user_id' => $target->id,
            'role' => UserRole::SuperAdmin->value,
        ])->assertStatus(403);

        // Self-assign is forbidden
        $this->actingAs($superAdmin);
        $this->post('/api/admin/users/'.$superAdmin->id.'/assign-role', [
            'user_id' => $superAdmin->id,
            'role' => UserRole::Admin->value,
        ])->assertStatus(403);
    }
}
