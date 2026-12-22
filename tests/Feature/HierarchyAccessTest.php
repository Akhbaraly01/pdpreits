<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Lga;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Command-chain visibility must stay inside the signed-in officer's own
 * placement: heads see the people under them (with contact details), and
 * nobody sees another area's officers, wards or EC8 uploads.
 */
class HierarchyAccessTest extends TestCase
{
    use RefreshDatabase;

    private State $homeState;

    private Lga $homeLga;

    private Ward $homeWard;

    private PollingUnit $homeUnit;

    private State $foreignState;

    private Ward $foreignWard;

    protected function setUp(): void
    {
        parent::setUp();

        $this->homeState = State::factory()->create(['name' => 'Bauchi', 'code' => 'BA']);
        $this->homeLga = Lga::factory()->create(['state_id' => $this->homeState->id]);
        $this->homeWard = Ward::factory()->create(['lga_id' => $this->homeLga->id]);
        $this->homeUnit = PollingUnit::factory()->create(['ward_id' => $this->homeWard->id]);

        $this->foreignState = State::factory()->create(['name' => 'Kano', 'code' => 'KN']);
        $foreignLga = Lga::factory()->create(['state_id' => $this->foreignState->id]);
        $this->foreignWard = Ward::factory()->create(['lga_id' => $foreignLga->id]);
        PollingUnit::factory()->create(['ward_id' => $this->foreignWard->id]);
    }

    private function placedUser(UserRole $role, string $level): User
    {
        $attributes = [
            'role' => $role->value,
            'status' => 'active',
            'phone' => '08030000000',
        ];

        return match ($level) {
            'state' => User::factory()->create([...$attributes, 'state_id' => $this->homeState->id]),
            'lga' => User::factory()->create([...$attributes, 'state_id' => $this->homeState->id, 'lga_id' => $this->homeLga->id]),
            'ward' => User::factory()->create([...$attributes, 'state_id' => $this->homeState->id, 'lga_id' => $this->homeLga->id, 'ward_id' => $this->homeWard->id]),
            'polling_unit' => User::factory()->create([...$attributes, 'state_id' => $this->homeState->id, 'lga_id' => $this->homeLga->id, 'ward_id' => $this->homeWard->id, 'polling_unit_id' => $this->homeUnit->id]),
            default => User::factory()->create($attributes),
        };
    }

    public function test_state_head_sees_underlings_with_contacts_but_no_foreign_tree(): void
    {
        $head = $this->placedUser(UserRole::StateAdmin, 'state');
        $this->placedUser(UserRole::LgaAdmin, 'lga');
        $this->placedUser(UserRole::SuperAgent, 'ward');
        $this->placedUser(UserRole::Agent, 'polling_unit');
        User::factory()->create([
            'role' => UserRole::Agent->value,
            'status' => 'active',
            'state_id' => $this->foreignState->id,
        ]);

        $chain = $this->actingAs($head)->getJson('/admin/hierarchy/chain')->assertOk();
        $phones = collect($chain->json('reports'))->pluck('phone')->all();
        $this->assertContains('08030000000', $phones);

        $tree = $this->actingAs($head)->getJson('/admin/hierarchy/tree')->assertOk();
        $this->assertSame([$this->homeState->id], collect($tree->json('states'))->pluck('id')->all());
        $this->assertSame([$this->homeLga->id], collect($tree->json('lgas'))->pluck('id')->all());
        $this->assertSame([$this->homeWard->id], collect($tree->json('wards'))->pluck('id')->all());
    }

    public function test_unplaced_non_national_user_gets_empty_tree_and_directory_forbidden(): void
    {
        $viewer = $this->placedUser(UserRole::Viewer, 'none');
        $this->placedUser(UserRole::StateAdmin, 'state');

        $tree = $this->actingAs($viewer)->getJson('/admin/hierarchy/tree')->assertOk();
        $this->assertSame([], $tree->json('states'));
        $this->assertSame([], $tree->json('lgas'));
        $this->assertSame([], $tree->json('wards'));

        $this->actingAs($viewer)
            ->getJson('/admin/hierarchy/directory?ward_id='.$this->homeWard->id)
            ->assertForbidden();

        $this->actingAs($viewer)
            ->getJson('/admin/ec8/forms?type=EC8A')
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('can_manage', false);
    }

    public function test_agent_cannot_open_foreign_ward_directory(): void
    {
        $agent = $this->placedUser(UserRole::Agent, 'polling_unit');

        $this->actingAs($agent)
            ->getJson('/admin/hierarchy/directory?ward_id='.$this->foreignWard->id)
            ->assertForbidden();

        $this->actingAs($agent)
            ->getJson('/admin/hierarchy/directory?ward_id='.$this->homeWard->id)
            ->assertOk()
            ->assertJsonPath('polling_units.0.id', $this->homeUnit->id);
    }

    public function test_enrollment_geography_feed_is_separate_from_geography_page(): void
    {
        $admin = $this->placedUser(UserRole::Admin, 'none');

        $this->actingAs($admin)
            ->getJson('/admin/enrollment/geography?level=polling_units&parent_id='.$this->homeWard->id)
            ->assertOk()
            ->assertJsonPath('data.0.id', $this->homeUnit->id);

        $agent = $this->placedUser(UserRole::Agent, 'polling_unit');
        $this->actingAs($agent)
            ->getJson('/admin/enrollment/geography?level=polling_units&parent_id='.$this->homeWard->id)
            ->assertForbidden();
    }

    public function test_geography_page_props_are_scoped_to_the_users_area(): void
    {
        $agent = $this->placedUser(UserRole::Agent, 'polling_unit');

        $this->actingAs($agent)->get('/admin/geography')->assertInertia(fn (Assert $page) => $page
            ->component('admin/geography')
            ->has('states', 1)
            ->where('states.0.id', $this->homeState->id)
            ->has('lgas.data', 1)
            ->where('lgas.data.0.id', $this->homeLga->id)
        );
    }

    public function test_delegated_team_manager_can_use_enrollment_geography_feed(): void
    {
        $head = $this->placedUser(UserRole::StateAdmin, 'state');
        $head->permissions()->create([
            'permission' => Permission::TeamView->value,
            'granted' => true,
        ]);
        $head->forgetPermissionCache();

        $this->actingAs($head)
            ->getJson('/admin/enrollment/geography?level=wards&parent_id='.$this->homeLga->id)
            ->assertOk()
            ->assertJsonPath('data.0.id', $this->homeWard->id);
    }
}
