<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Lga;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAccessMatrixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $state = State::factory()->create(['name' => 'Bauchi', 'code' => 'BA']);
        $lga = Lga::factory()->create(['state_id' => $state->id]);
        $ward = Ward::factory()->create(['lga_id' => $lga->id]);
        PollingUnit::factory()->create(['ward_id' => $ward->id]);
        $this->placement = [$state, $lga, $ward];
    }

    private array $placement;

    private function user(UserRole $role): User
    {
        [$state, $lga, $ward] = $this->placement;

        $attributes = [
            'role' => $role->value,
            'status' => 'active',
            'state_id' => $state->id,
        ];

        $attributes = match ($role) {
            UserRole::LgaAdmin => [
                ...$attributes,
                'lga_id' => $lga->id,
            ],
            UserRole::SuperAgent => [
                ...$attributes,
                'lga_id' => $lga->id,
                'ward_id' => $ward->id,
            ],
            UserRole::Agent => [
                ...$attributes,
                'lga_id' => $lga->id,
                'ward_id' => $ward->id,
                'polling_unit_id' => PollingUnit::factory()->create(['ward_id' => $ward->id])->id,
            ],
            default => $attributes,
        };

        return User::factory()->create($attributes);
    }

    /**
     * Expected HTTP status per role per page. Pages are gated by
     * role-permission middleware: a built-in role passes with its role
     * listed OR a granted permission. Viewer has no permissions but the
     * dashboard route explicitly lists viewer.
     */
    public function test_role_page_access_matrix(): void
    {
        $pages = [
            '/admin/dashboard',
            '/admin/hierarchy',
            '/admin/analytics',
            '/admin/parties',
            '/admin/elections',
            '/admin/candidates',
            '/admin/submissions',
            '/admin/agent-assignments',
            '/admin/audit-logs',
            '/admin/settings',
            '/admin/states',
            '/admin/lgas',
            '/admin/wards',
            '/admin/polling-units',
            '/admin/geography',
            '/admin/ec8a',
            '/admin/ec8b',
            '/admin/ec8c',
            '/admin/ec8d',
            '/admin/users',
            '/admin/enrollment',
            '/admin/rbac',
            '/admin/volunteers',
            '/admin/contacts',
            '/admin/content',
            '/situation-room',
        ];

        $expected = [
            UserRole::SuperAdmin->value => array_fill_keys($pages, 200),
            UserRole::Admin->value => array_fill_keys($pages, 200),
            UserRole::PartyAdmin->value => [
                '/admin/dashboard' => 200,
                '/admin/hierarchy' => 200,
                '/admin/analytics' => 200,
                '/admin/parties' => 200,
                '/admin/candidates' => 200,
                '/admin/submissions' => 200,
                '/admin/elections' => 200,
            ],
            UserRole::AnalystAdmin->value => [
                '/admin/dashboard' => 200,
                '/admin/analytics' => 200,
                '/admin/parties' => 200,
                '/admin/elections' => 200,
                '/admin/candidates' => 200,
                '/admin/submissions' => 200,
                '/situation-room' => 200,
                '/admin/states' => 200,
                '/admin/lgas' => 200,
                '/admin/geography' => 200,
                '/admin/audit-logs' => 200,
            ],
            UserRole::StateAdmin->value => [
                '/admin/dashboard' => 200,
                '/admin/analytics' => 200,
                '/admin/elections' => 200,
                '/admin/candidates' => 200,
                '/admin/submissions' => 200,
                '/situation-room' => 200,
                '/admin/states' => 200,
                '/admin/lgas' => 200,
                '/admin/geography' => 200,
                '/admin/ec8d' => 200,
                '/admin/ec8b' => 403,
                '/admin/ec8c' => 403,
                '/admin/ec8a' => 403,
                '/admin/parties' => 403,
                '/admin/rbac' => 403,
                '/admin/users' => 403,
                '/admin/enrollment' => 403,
                '/admin/agent-assignments' => 200,
                '/admin/audit-logs' => 403,
                '/admin/settings' => 403,
                '/admin/volunteers' => 403,
                '/admin/contacts' => 403,
                '/admin/content' => 403,
            ],
            UserRole::LgaAdmin->value => [
                '/admin/dashboard' => 200,
                '/admin/analytics' => 200,
                '/admin/elections' => 200,
                '/admin/candidates' => 200,
                '/admin/submissions' => 200,
                '/situation-room' => 200,
                '/admin/lgas' => 200,
                '/admin/geography' => 200,
                '/admin/ec8c' => 200,
                '/admin/ec8b' => 403,
                '/admin/ec8d' => 403,
                '/admin/states' => 403,
                '/admin/parties' => 403,
                '/admin/rbac' => 403,
                '/admin/users' => 403,
                '/admin/enrollment' => 403,
                '/admin/agent-assignments' => 200,
                '/admin/audit-logs' => 403,
                '/admin/settings' => 403,
                '/admin/volunteers' => 403,
                '/admin/contacts' => 403,
                '/admin/content' => 403,
            ],
            UserRole::SituationRoomAdmin->value => [
                '/admin/dashboard' => 200,
                '/admin/analytics' => 200,
                '/admin/candidates' => 200,
                '/admin/submissions' => 200,
                '/situation-room' => 200,
                '/admin/geography' => 200,
                '/admin/elections' => 403,
                '/admin/parties' => 403,
                '/admin/states' => 403,
                '/admin/lgas' => 403,
                '/admin/rbac' => 403,
                '/admin/users' => 403,
                '/admin/enrollment' => 403,
                '/admin/agent-assignments' => 200,
                '/admin/audit-logs' => 403,
                '/admin/settings' => 403,
                '/admin/volunteers' => 403,
                '/admin/contacts' => 403,
                '/admin/content' => 403,
                '/admin/ec8a' => 403,
                '/admin/ec8b' => 403,
                '/admin/ec8c' => 403,
                '/admin/ec8d' => 403,
            ],
            UserRole::SuperAgent->value => [
                '/admin/dashboard' => 200,
                '/admin/candidates' => 200,
                '/admin/submissions' => 200,
                '/situation-room' => 200,
                '/admin/geography' => 200,
                '/admin/ec8a' => 200,
                '/admin/ec8b' => 200,
                '/admin/ec8c' => 403,
                '/admin/ec8d' => 403,
                '/admin/analytics' => 403,
                '/admin/parties' => 403,
                '/admin/elections' => 403,
                '/admin/states' => 403,
                '/admin/lgas' => 403,
                '/admin/rbac' => 403,
                '/admin/users' => 403,
                '/admin/enrollment' => 403,
                '/admin/agent-assignments' => 403,
                '/admin/audit-logs' => 403,
                '/admin/settings' => 403,
                '/admin/volunteers' => 403,
                '/admin/contacts' => 403,
                '/admin/content' => 403,
            ],
            UserRole::Agent->value => [
                '/admin/dashboard' => 200,
                '/admin/candidates' => 200,
                '/admin/submissions' => 200,
                '/admin/ec8a' => 200,
                '/admin/geography' => 200,
                '/admin/ec8b' => 403,
                '/admin/ec8c' => 403,
                '/admin/ec8d' => 403,
                '/admin/analytics' => 403,
                '/admin/parties' => 403,
                '/admin/elections' => 403,
                '/admin/states' => 403,
                '/admin/lgas' => 403,
                '/admin/rbac' => 403,
                '/admin/users' => 403,
                '/admin/enrollment' => 403,
                '/admin/agent-assignments' => 403,
                '/admin/audit-logs' => 403,
                '/admin/settings' => 403,
                '/admin/volunteers' => 403,
                '/admin/contacts' => 403,
                '/admin/content' => 403,
                '/situation-room' => 403,
            ],
            UserRole::Viewer->value => [
                '/admin/dashboard' => 200,
                '/admin/candidates' => 200,
                '/admin/submissions' => 200,
                '/admin/analytics' => 403,
                '/admin/parties' => 403,
                '/admin/elections' => 403,
                '/admin/states' => 403,
                '/admin/lgas' => 403,
                '/admin/geography' => 403,
                '/admin/ec8a' => 403,
                '/admin/ec8b' => 403,
                '/admin/ec8c' => 403,
                '/admin/ec8d' => 403,
                '/admin/rbac' => 403,
                '/admin/users' => 403,
                '/admin/enrollment' => 403,
                '/admin/agent-assignments' => 403,
                '/admin/audit-logs' => 403,
                '/admin/settings' => 403,
                '/admin/volunteers' => 403,
                '/admin/contacts' => 403,
                '/admin/content' => 403,
                '/situation-room' => 403,
            ],
        ];

        foreach ($expected as $roleValue => $rolePages) {
            $role = UserRole::from($roleValue);
            $user = $this->user($role);

            foreach ($pages as $page) {
                // Hierarchy is intentionally open to every signed-in officer.
                // Wards shares the LGAs gate; Polling Units shares Geography.
                $want = $page === '/admin/hierarchy'
                    ? 200
                    : ($page === '/admin/wards'
                        ? ($rolePages['/admin/lgas'] ?? 403)
                        : ($page === '/admin/polling-units'
                            ? ($rolePages['/admin/geography'] ?? 403)
                            : ($rolePages[$page] ?? 403)));
                $response = $this->actingAs($user)->get($page);
                $this->assertSame(
                    $want,
                    $response->status(),
                    "{$roleValue} GET {$page} expected {$want}, got {$response->status()}",
                );
            }
        }
    }

    public function test_role_api_access_matrix(): void
    {
        $matrixEndpoints = [
            '/api/admin/rbac/roles',
            '/api/admin/rbac/permissions',
            '/api/admin/rbac/permission-catalog',
            '/api/admin/rbac/matrix',
            '/api/admin/users',
            '/api/admin/rbac/scopes',
        ];

        foreach (UserRole::cases() as $role) {
            $user = $this->user($role);
            $allowed = $role === UserRole::SuperAdmin || $role === UserRole::Admin;

            foreach ($matrixEndpoints as $endpoint) {
                $response = $this->actingAs($user)->getJson($endpoint);
                if ($allowed) {
                    $this->assertSame(200, $response->status(), "{$role->value} GET {$endpoint} expected 200");
                } else {
                    $this->assertSame(403, $response->status(), "{$role->value} GET {$endpoint} expected 403");
                }
            }
        }
    }

    public function test_profile_available_to_every_role(): void
    {
        foreach (UserRole::cases() as $role) {
            $user = $this->user($role);
            $this->actingAs($user)->get('/profile')->assertOk();
        }
    }
}
