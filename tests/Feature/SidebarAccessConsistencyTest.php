<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Lga;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use App\Support\WorkspaceResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The sidebar must contain exactly the pages the signed-in user can open.
 *
 * Sidebar visibility is driven by the server-shared workspace.adminHrefs
 * (WorkspaceResolver), so for every built-in role this test proves:
 *
 *   nav href listed in resources/js/config/consoleNavigation.ts
 *     => GET returns 200  if and only if  the href is in adminHrefs(user)
 *
 * Any drift between the route gates (role: / permission: /
 * role-permission:) and the resolver shows up here as a mismatch row.
 */
class SidebarAccessConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private State $state;

    private Lga $lga;

    private Ward $ward;

    protected function setUp(): void
    {
        parent::setUp();

        $this->state = State::factory()->create(['name' => 'Bauchi', 'code' => 'BA']);
        $this->lga = Lga::factory()->create(['state_id' => $this->state->id]);
        $this->ward = Ward::factory()->create(['lga_id' => $this->lga->id]);
    }

    private function user(UserRole $role): User
    {
        $attributes = [
            'role' => $role->value,
            'status' => 'active',
            'state_id' => $this->state->id,
        ];

        $attributes = match ($role) {
            UserRole::LgaAdmin => [
                ...$attributes,
                'lga_id' => $this->lga->id,
            ],
            UserRole::SuperAgent => [
                ...$attributes,
                'lga_id' => $this->lga->id,
                'ward_id' => $this->ward->id,
            ],
            UserRole::Agent => [
                ...$attributes,
                'lga_id' => $this->lga->id,
                'ward_id' => $this->ward->id,
                'polling_unit_id' => PollingUnit::factory()->create(['ward_id' => $this->ward->id])->id,
            ],
            default => $attributes,
        };

        return User::factory()->create($attributes);
    }

    /**
     * @return array<int, string>
     */
    private function navHrefs(): array
    {
        $config = file_get_contents(base_path('resources/js/config/consoleNavigation.ts'));
        preg_match_all("/href: '([^']+)'/", $config, $matches);

        return array_values(array_unique($matches[1]));
    }

    public function test_sidebar_hrefs_match_actual_page_access_for_every_role(): void
    {
        $resolver = app(WorkspaceResolver::class);
        $hrefs = $this->navHrefs();
        $this->assertNotEmpty($hrefs, 'consoleNavigation.ts exposes no hrefs');

        $mismatches = [];

        foreach (UserRole::cases() as $role) {
            $user = $this->user($role);
            $visible = $resolver->adminHrefs($user);

            foreach ($hrefs as $href) {
                $status = $this->actingAs($user)->get($href)->status();
                $inSidebar = in_array($href, $visible, true);
                $canOpen = $status === 200;

                if ($inSidebar !== $canOpen) {
                    $mismatches[] = sprintf(
                        '%s %s: sidebar=%s http=%d',
                        $role->value,
                        $href,
                        $inSidebar ? 'yes' : 'no',
                        $status,
                    );
                }
            }
        }

        $this->assertSame([], $mismatches, "Sidebar/access mismatches:\n".implode("\n", $mismatches));
    }

    public function test_landing_page_is_openable_for_every_role(): void
    {
        $resolver = app(WorkspaceResolver::class);

        foreach (UserRole::cases() as $role) {
            $user = $this->user($role);
            $landing = $resolver->landingPathForUser($user);

            $response = $this->actingAs($user)->get($landing);
            $this->assertSame(
                200,
                $response->status(),
                "{$role->value} landing {$landing} returned {$response->status()}",
            );
        }
    }

    public function test_delegated_team_manager_sees_enrollment_in_sidebar(): void
    {
        $user = $this->user(UserRole::StateAdmin);
        $user->permissions()->create([
            'permission' => Permission::TeamView->value,
            'granted' => true,
        ]);
        $user->forgetPermissionCache();

        $visible = app(WorkspaceResolver::class)->adminHrefs($user);

        $this->assertContains('/admin/enrollment', $visible);
        $this->actingAs($user)->get('/admin/enrollment')->assertOk();
    }

    public function test_permission_only_grant_opens_sidebar_entry(): void
    {
        $user = $this->user(UserRole::Agent);
        $user->permissions()->create([
            'permission' => Permission::AnalyticsView->value,
            'granted' => true,
        ]);
        $user->forgetPermissionCache();

        $visible = app(WorkspaceResolver::class)->adminHrefs($user);

        $this->assertContains('/admin/analytics', $visible);
        $this->actingAs($user)->get('/admin/analytics')->assertOk();
    }

    public function test_explicit_deny_hides_ec8_page_from_its_role(): void
    {
        $user = $this->user(UserRole::SuperAgent);
        $user->permissions()->create([
            'permission' => Permission::WardSummaryUploadEc8b->value,
            'granted' => false,
        ]);
        $user->forgetPermissionCache();

        $visible = app(WorkspaceResolver::class)->adminHrefs($user);

        $this->assertNotContains('/admin/ec8b', $visible);
        $this->actingAs($user)->get('/admin/ec8b')->assertForbidden();
    }
}
