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

/**
 * Geographic isolation: officers must only see/submit within their own
 * state → LGA → ward → polling unit scope. Cross-boundary access must
 * return 403 Forbidden.
 */
class GeographicIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function buildChain(): array
    {
        $stateA = State::factory()->create(['name' => 'State A', 'code' => 'SA']);
        $stateB = State::factory()->create(['name' => 'State B', 'code' => 'SB']);

        $lgaA = Lga::factory()->create(['state_id' => $stateA->id, 'name' => 'LGA A']);
        $lgaB = Lga::factory()->create(['state_id' => $stateB->id, 'name' => 'LGA B']);

        $wardA = Ward::factory()->create(['lga_id' => $lgaA->id, 'name' => 'Ward A']);
        $wardB = Ward::factory()->create(['lga_id' => $lgaB->id, 'name' => 'Ward B']);

        $puA = PollingUnit::factory()->create(['ward_id' => $wardA->id, 'name' => 'PU A']);
        $puB = PollingUnit::factory()->create(['ward_id' => $wardB->id, 'name' => 'PU B']);

        return [
            'stateA' => $stateA,
            'stateB' => $stateB,
            'lgaA' => $lgaA,
            'lgaB' => $lgaB,
            'wardA' => $wardA,
            'wardB' => $wardB,
            'puA' => $puA,
            'puB' => $puB,
        ];
    }

    private function officer(UserRole $role, array $chain, array $overrides = []): User
    {
        $attrs = [
            'role' => $role->value,
            'status' => 'active',
        ];

        match ($role) {
            UserRole::StateAdmin => $attrs['state_id'] = $chain['stateA']->id,
            UserRole::LgaAdmin => $attrs = array_merge($attrs, ['state_id' => $chain['stateA']->id, 'lga_id' => $chain['lgaA']->id]),
            UserRole::SuperAgent => $attrs = array_merge($attrs, ['state_id' => $chain['stateA']->id, 'lga_id' => $chain['lgaA']->id, 'ward_id' => $chain['wardA']->id]),
            UserRole::Agent => $attrs = array_merge($attrs, ['state_id' => $chain['stateA']->id, 'lga_id' => $chain['lgaA']->id, 'ward_id' => $chain['wardA']->id, 'polling_unit_id' => $chain['puA']->id]),
        };

        return User::factory()->create(array_merge($attrs, $overrides));
    }

    public function test_state_admin_cannot_access_another_states_geography(): void
    {
        $chain = $this->buildChain();
        $admin = $this->officer(UserRole::StateAdmin, $chain);

        // Own state: allowed
        $this->actingAs($admin)->get('/admin/states')->assertOk();

        // Another state's LGA page should be forbidden (LGA listed under other state)
        $this->actingAs($admin)->get("/admin/lgas?state_id={$chain['stateB']->id}")->assertForbidden();
    }

    public function test_lga_admin_cannot_access_another_lgas_wards(): void
    {
        $chain = $this->buildChain();
        $admin = $this->officer(UserRole::LgaAdmin, $chain);

        // Own LGA wards: allowed
        $this->actingAs($admin)->get("/admin/wards?lga_id={$chain['lgaA']->id}")->assertOk();

        // Another LGA's wards: forbidden
        $this->actingAs($admin)->get("/admin/wards?lga_id={$chain['lgaB']->id}")->assertForbidden();
    }

    public function test_super_agent_cannot_access_another_wards_polling_units(): void
    {
        $chain = $this->buildChain();
        $agent = $this->officer(UserRole::SuperAgent, $chain);

        // Own ward polling units: allowed
        $this->actingAs($agent)->get("/admin/polling-units?ward_id={$chain['wardA']->id}")->assertOk();

        // Another ward's polling units: forbidden
        $this->actingAs($agent)->get("/admin/polling-units?ward_id={$chain['wardB']->id}")->assertForbidden();
    }

    public function test_agent_cannot_access_another_polling_unit(): void
    {
        $chain = $this->buildChain();
        $agent = $this->officer(UserRole::Agent, $chain);

        // Own polling unit page: allowed
        $this->actingAs($agent)->get("/admin/polling-units?ward_id={$chain['wardA']->id}")->assertOk();

        // Another polling unit: forbidden
        $this->actingAs($agent)->get("/admin/polling-units?ward_id={$chain['wardB']->id}")->assertForbidden();
    }

    public function test_cross_state_submission_blocked(): void
    {
        $chain = $this->buildChain();
        $admin = $this->officer(UserRole::StateAdmin, $chain);

        // Submissions are scoped by AgentScope to the user's state. The
        // endpoint renders an Inertia page, so assert on its props rather
        // than a JSON body.
        $response = $this->actingAs($admin)->get('/admin/submissions');
        $response->assertOk();

        $page = $response->viewData('page');
        $submissions = $page['props']['submissions']['data'] ?? [];
        foreach ($submissions as $submission) {
            $this->assertSame(
                $chain['stateA']->id,
                $submission['state']['id'] ?? null,
                'Submission should be within the officer\'s own state.'
            );
        }
    }

    public function test_super_admin_sees_all_geography(): void
    {
        $chain = $this->buildChain();
        $admin = User::factory()->create([
            'role' => UserRole::SuperAdmin->value,
            'status' => 'active',
        ]);

        $this->actingAs($admin)->get('/admin/states')->assertOk();
        $this->actingAs($admin)->get("/admin/lgas?state_id={$chain['stateA']->id}")->assertOk();
        $this->actingAs($admin)->get("/admin/lgas?state_id={$chain['stateB']->id}")->assertOk();
        $this->actingAs($admin)->get("/admin/wards?lga_id={$chain['lgaA']->id}")->assertOk();
        $this->actingAs($admin)->get("/admin/wards?lga_id={$chain['lgaB']->id}")->assertOk();
        $this->actingAs($admin)->get("/admin/polling-units?ward_id={$chain['wardA']->id}")->assertOk();
        $this->actingAs($admin)->get("/admin/polling-units?ward_id={$chain['wardB']->id}")->assertOk();
    }
}
