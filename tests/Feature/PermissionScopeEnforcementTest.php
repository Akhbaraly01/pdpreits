<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Election;
use App\Models\Lga;
use App\Models\PollingUnit;
use App\Models\ResultSubmission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use App\Support\AgentScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PermissionScopeEnforcementTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        return User::factory()->create([
            'role' => UserRole::SuperAdmin->value,
            'status' => 'active',
        ]);
    }

    /**
     * @return array{0: PollingUnit, 1: PollingUnit}
     */
    private function geographyInTwoStates(): array
    {
        $bauchi = State::factory()->create(['name' => 'Bauchi', 'code' => 'BA']);
        $kano = State::factory()->create(['name' => 'Kano', 'code' => 'KN']);

        $makeUnit = function (State $state, string $prefix): PollingUnit {
            $lga = Lga::factory()->create([
                'name' => $prefix.' LGA',
                'code' => $prefix.'-LGA',
                'state_id' => $state->id,
            ]);
            $ward = Ward::factory()->create([
                'name' => $prefix.' Ward',
                'code' => $prefix.'-WARD',
                'lga_id' => $lga->id,
            ]);

            return PollingUnit::factory()->create([
                'name' => $prefix.' PU',
                'code' => $prefix.'-PU',
                'ward_id' => $ward->id,
            ]);
        };

        return [$makeUnit($bauchi, 'BA'), $makeUnit($kano, 'KN')];
    }

    private function auditorWithSubmissionAccess(): User
    {
        Role::create(['slug' => 'field_auditor', 'name' => 'Field Auditor']);
        RolePermission::create([
            'role' => 'field_auditor',
            'permission' => Permission::SubmissionsView->value,
            'granted' => true,
        ]);
        RolePermission::create([
            'role' => 'field_auditor',
            'permission' => Permission::AnalyticsView->value,
            'granted' => true,
        ]);

        return User::factory()->create([
            'role' => 'field_auditor',
            'status' => 'active',
        ]);
    }

    public function test_role_permission_scope_restricts_submission_queries(): void
    {
        [$bauchiUnit, $kanoUnit] = $this->geographyInTwoStates();
        $election = Election::factory()->create();
        $auditor = $this->auditorWithSubmissionAccess();

        $bauchiSubmission = ResultSubmission::factory()->create([
            'election_id' => $election->id,
            'polling_unit_id' => $bauchiUnit->id,
        ]);
        ResultSubmission::factory()->create([
            'election_id' => $election->id,
            'polling_unit_id' => $kanoUnit->id,
        ]);

        $visible = AgentScope::scopeSubmissions(ResultSubmission::query(), $auditor->fresh())
            ->pluck('id')
            ->all();
        $this->assertCount(2, $visible, 'Without a scope row the auditor sees both states.');

        $this->actingAs($this->superAdmin())->postJson('/api/admin/rbac/scopes', [
            'holder_type' => 'role',
            'holder_id' => 'field_auditor',
            'permission' => Permission::SubmissionsView->value,
            'scope' => 'state',
            'scope_value' => 'BA',
        ])->assertOk();

        $visible = AgentScope::scopeSubmissions(ResultSubmission::query(), $auditor->fresh())
            ->pluck('id')
            ->all();
        $this->assertSame([$bauchiSubmission->id], $visible, 'A BA state scope must hide the Kano submission everywhere AgentScope is used.');

        $this->actingAs($auditor)->get('/admin/submissions')
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/submissions')
                ->has('submissions.data', 1)
                ->where('submissions.data.0.id', $bauchiSubmission->id),
            );
    }

    public function test_user_own_scope_restricts_to_own_submissions(): void
    {
        [$bauchiUnit, $kanoUnit] = $this->geographyInTwoStates();
        $election = Election::factory()->create();
        $auditor = $this->auditorWithSubmissionAccess();

        $own = ResultSubmission::factory()->create([
            'election_id' => $election->id,
            'polling_unit_id' => $kanoUnit->id,
            'submitted_by' => $auditor->id,
        ]);
        ResultSubmission::factory()->create([
            'election_id' => $election->id,
            'polling_unit_id' => $bauchiUnit->id,
        ]);

        $this->actingAs($this->superAdmin())->postJson('/api/admin/rbac/scopes', [
            'holder_type' => 'user',
            'holder_id' => (string) $auditor->id,
            'permission' => Permission::SubmissionsView->value,
            'scope' => 'own',
        ])->assertOk();

        $visible = AgentScope::scopeSubmissions(ResultSubmission::query(), $auditor->fresh())
            ->pluck('id')
            ->all();
        $this->assertSame([$own->id], $visible);
    }

    public function test_scope_store_validates_holder_and_geography_code(): void
    {
        $this->geographyInTwoStates();
        $auditor = $this->auditorWithSubmissionAccess();
        $admin = $this->superAdmin();

        $this->actingAs($admin)->postJson('/api/admin/rbac/scopes', [
            'holder_type' => 'user',
            'holder_id' => '999999',
            'permission' => Permission::SubmissionsView->value,
            'scope' => 'global',
        ])->assertUnprocessable()->assertJsonValidationErrors('holder_id');

        $this->actingAs($admin)->postJson('/api/admin/rbac/scopes', [
            'holder_type' => 'role',
            'holder_id' => 'ghost_role',
            'permission' => Permission::SubmissionsView->value,
            'scope' => 'global',
        ])->assertUnprocessable()->assertJsonValidationErrors('holder_id');

        $this->actingAs($admin)->postJson('/api/admin/rbac/scopes', [
            'holder_type' => 'user',
            'holder_id' => (string) $auditor->id,
            'permission' => Permission::SubmissionsView->value,
            'scope' => 'state',
            'scope_value' => 'ZZ',
        ])->assertUnprocessable()->assertJsonValidationErrors('scope_value');

        $this->actingAs($admin)->postJson('/api/admin/rbac/scopes', [
            'holder_type' => 'user',
            'holder_id' => (string) $auditor->id,
            'permission' => Permission::SubmissionsView->value,
            'scope' => 'state',
        ])->assertUnprocessable()->assertJsonValidationErrors('scope_value');
    }

    public function test_custom_role_user_reaches_permission_gated_pages(): void
    {
        $auditor = $this->auditorWithSubmissionAccess();

        $this->actingAs($auditor)->get('/admin/analytics')->assertOk();
        $this->actingAs($auditor)->get('/admin/submissions')->assertOk();
    }
}
