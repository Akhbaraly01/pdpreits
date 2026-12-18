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
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TeamDelegationTest extends TestCase
{
    use RefreshDatabase;

    private function geography(): array
    {
        $bauchi = State::factory()->create(['name' => 'Bauchi', 'code' => 'BA']);
        $kano = State::factory()->create(['name' => 'Kano', 'code' => 'KN']);

        $make = function (State $state, string $prefix): array {
            $lga = Lga::factory()->create(['name' => $prefix.' LGA', 'code' => $prefix.'-LGA', 'state_id' => $state->id]);
            $ward = Ward::factory()->create(['name' => $prefix.' Ward', 'code' => $prefix.'-WARD', 'lga_id' => $lga->id]);
            $unit = PollingUnit::factory()->create(['name' => $prefix.' PU', 'code' => $prefix.'-PU', 'ward_id' => $ward->id]);

            return [$state, $lga, $ward, $unit];
        };

        return [$make($bauchi, 'BA'), $make($kano, 'KN')];
    }

    private function superAdmin(): User
    {
        return User::factory()->create(['role' => UserRole::SuperAdmin->value, 'status' => 'active']);
    }

    private function agentAt(array $geo, string $role): User
    {
        [$state, $lga, $ward, $unit] = $geo;

        return User::factory()->create([
            'role' => $role,
            'status' => 'active',
            'state_id' => $state->id,
            'lga_id' => $lga->id,
            'ward_id' => $ward->id,
            'polling_unit_id' => $unit->id,
        ]);
    }

    public function test_state_head_cannot_open_enrollment_without_delegation(): void
    {
        [$bauchi] = $this->geography();
        $head = $this->agentAt($bauchi, UserRole::StateAdmin->value);

        $this->actingAs($head)->get('/admin/enrollment')->assertForbidden();
    }

    public function test_temp_team_manage_grant_opens_enrollment_and_scopes_to_own_state(): void
    {
        [$bauchiGeo, $kanoGeo] = $this->geography();
        $head = $this->agentAt($bauchiGeo, UserRole::StateAdmin->value);
        $ownAgent = $this->agentAt($bauchiGeo, UserRole::Agent->value);
        $foreignAgent = $this->agentAt($kanoGeo, UserRole::Agent->value);

        $admin = $this->superAdmin();
        $this->actingAs($admin)->postJson("/api/admin/users/{$head->id}/permissions/grant", [
            'permission' => Permission::TeamManage->value,
            'expires_at' => now()->addDays(7)->toIso8601String(),
        ])->assertOk();

        $this->actingAs($head->fresh())->get('/admin/enrollment')->assertOk();

        $response = $this->actingAs($head->fresh())->get('/admin/enrollment');
        $ids = collect($response->viewData('page')['props']['users']['data'] ?? [])->pluck('id')->all();
        $this->assertContains($ownAgent->id, $ids);
        $this->assertNotContains($foreignAgent->id, $ids);
    }

    public function test_expired_team_manage_grant_blocks_enrollment_again(): void
    {
        [$bauchiGeo] = $this->geography();
        $head = $this->agentAt($bauchiGeo, UserRole::StateAdmin->value);

        $admin = $this->superAdmin();
        $this->actingAs($admin)->postJson("/api/admin/users/{$head->id}/permissions/grant", [
            'permission' => Permission::TeamManage->value,
            'expires_at' => now()->subMinute()->toIso8601String(),
        ])->assertUnprocessable();

        $this->actingAs($admin)->postJson("/api/admin/users/{$head->id}/permissions/grant", [
            'permission' => Permission::TeamManage->value,
            'expires_at' => now()->addDay()->toIso8601String(),
        ])->assertOk();

        $this->travel(2)->days();
        $this->actingAs($head->fresh())->get('/admin/enrollment')->assertForbidden();
    }

    public function test_delegated_lga_head_can_suspend_own_agent_but_not_foreign(): void
    {
        [$bauchiGeo, $kanoGeo] = $this->geography();
        $lgaHead = $this->agentAt($bauchiGeo, UserRole::LgaAdmin->value);
        $ownAgent = $this->agentAt($bauchiGeo, UserRole::Agent->value);
        $foreignAgent = $this->agentAt($kanoGeo, UserRole::Agent->value);

        $admin = $this->superAdmin();
        $this->actingAs($admin)->postJson("/api/admin/users/{$lgaHead->id}/permissions/grant", [
            'permission' => Permission::TeamManage->value,
            'expires_at' => now()->addDays(3)->toIso8601String(),
        ])->assertOk();

        $this->actingAs($lgaHead->fresh())->post("/admin/enrollment/{$ownAgent->id}/status")
            ->assertRedirect();
        $this->assertSame('suspended', $ownAgent->fresh()->status->value);

        $this->actingAs($lgaHead->fresh())->post("/admin/enrollment/{$foreignAgent->id}/status")
            ->assertForbidden();
        $this->assertSame('active', $foreignAgent->fresh()->status->value);
    }

    public function test_delegated_head_cannot_manage_self_or_superiors(): void
    {
        [$bauchiGeo] = $this->geography();
        $wardHead = $this->agentAt($bauchiGeo, UserRole::SuperAgent->value);
        $puAgent = $this->agentAt($bauchiGeo, UserRole::Agent->value);
        $senior = $this->agentAt($bauchiGeo, UserRole::LgaAdmin->value);

        $admin = $this->superAdmin();
        $this->actingAs($admin)->postJson("/api/admin/users/{$wardHead->id}/permissions/grant", [
            'permission' => Permission::TeamManage->value,
        ])->assertOk();

        // Self is blocked by the manage guard (403) before any mutation.
        $this->actingAs($wardHead->fresh())->post("/admin/enrollment/{$wardHead->id}/status")
            ->assertForbidden();
        $this->assertSame('active', $wardHead->fresh()->status->value);

        // Superiors in the chain are outside scopeUsers/canSee for the head.
        $this->actingAs($wardHead->fresh())->post("/admin/enrollment/{$senior->id}/status")
            ->assertForbidden();
        $this->assertSame('active', $senior->fresh()->status->value);
    }

    public function test_delegated_head_cannot_enroll_outside_placement(): void
    {
        [$bauchiGeo, $kanoGeo] = $this->geography();
        $lgaHead = $this->agentAt($bauchiGeo, UserRole::LgaAdmin->value);
        [, $kanoLga] = $kanoGeo;

        $admin = $this->superAdmin();
        $this->actingAs($admin)->postJson("/api/admin/users/{$lgaHead->id}/permissions/grant", [
            'permission' => Permission::TeamManage->value,
            'expires_at' => now()->addDays(3)->toIso8601String(),
        ])->assertOk();

        $payload = [
            'first_name' => 'Out',
            'surname' => 'Sider',
            'email' => 'outsider@transparency.local',
            'phone' => '08030000009',
            'role' => UserRole::Agent->value,
            'state_id' => $kanoLga->state_id,
            'lga_id' => $kanoLga->id,
            'ward_id' => Ward::factory()->create(['lga_id' => $kanoLga->id])->id,
            'polling_unit_id' => PollingUnit::factory()->create()->id,
        ];

        $response = $this->actingAs($lgaHead->fresh())->post('/admin/enrollment', $payload);
        $this->assertContains($response->status(), [422, 302]);
        if ($response->status() === 302) {
            $response->assertSessionHasErrors();
        }
        $this->assertDatabaseMissing('users', ['email' => 'outsider@transparency.local']);
    }
}
