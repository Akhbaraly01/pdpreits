<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Party;
use App\Models\ResultSubmission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminDashboardUsersTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        return User::factory()->create([
            'role' => UserRole::SuperAdmin->value,
            'status' => UserStatus::Active->value,
        ]);
    }

    public function test_dashboard_provides_attention_coverage_and_recent_activity(): void
    {
        $this->actingAs($this->superAdmin())
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/dashboard')
                ->has('stats.total_wards')
                ->has('stats.total_agents')
                ->has('stats.active_elections')
                ->has('stats.registered_voters')
                ->has('adminAccess')
                ->has('attention.pending_submissions')
                ->has('attention.open_discrepancies')
                ->has('attention.expired_role_grants')
                ->has('coverage.reporting_units')
                ->has('coverage.coverage_percent')
                ->has('recentSubmissions')
                ->has('recentAuditLogs')
                ->has('expiringGrants'));
    }

    public function test_users_page_lists_custom_roles_and_parties_for_management(): void
    {
        Role::create(['slug' => 'field_auditor', 'name' => 'Field Auditor']);
        $party = Party::factory()->create(['name' => 'Test Party', 'acronym' => 'TP', 'is_active' => true]);

        $this->actingAs($this->superAdmin())
            ->get('/admin/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/users')
                ->has('users.data')
                ->has('parties', 1)
                ->where('parties.0.acronym', 'TP')
                ->has('roles')
                ->where('roles', fn ($roles) => collect($roles)->contains('value', 'field_auditor')));
    }

    public function test_update_user_role_changes_go_through_guarded_service_and_password_can_be_reset(): void
    {
        $actor = $this->superAdmin();
        $target = User::factory()->create([
            'role' => UserRole::Viewer->value,
            'status' => UserStatus::Active->value,
        ]);

        $this->actingAs($actor)->put("/admin/users/{$target->id}", [
            'name' => $target->name,
            'email' => $target->email,
            'password' => 'reset-secret-123',
            'password_confirmation' => 'reset-secret-123',
            'role' => UserRole::Admin->value,
            'status' => UserStatus::Active->value,
            'party_id' => null,
            'phone' => null,
        ])->assertRedirect();

        $target->refresh();
        $this->assertSame(UserRole::Admin->value, $target->role?->value);
        $this->assertTrue(Hash::check('reset-secret-123', $target->password));
        $this->assertTrue(AuditLog::query()->where('action', 'admin.role_assigned')->exists());
        $this->assertTrue(AuditLog::query()->where('action', 'admin.user_updated')->exists());
    }

    public function test_user_cannot_suspend_themselves_via_update(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)->put("/admin/users/{$actor->id}", [
            'name' => $actor->name,
            'email' => $actor->email,
            'role' => UserRole::SuperAdmin->value,
            'status' => UserStatus::Suspended->value,
            'party_id' => null,
            'phone' => null,
        ])->assertRedirect();

        $this->assertSame(UserStatus::Active, $actor->fresh()->status);
    }

    public function test_store_user_rejects_unknown_roles_and_non_super_admin_super_admin_creation(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)->post('/admin/users', [
            'name' => 'Nobody',
            'email' => 'nobody@example.test',
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
            'role' => 'ghost_role',
            'status' => 'active',
        ])->assertStatus(422);

        $admin = User::factory()->create([
            'role' => UserRole::Admin->value,
            'status' => UserStatus::Active->value,
        ]);

        $this->actingAs($admin)->post('/admin/users', [
            'name' => 'Wannabe Super',
            'email' => 'wannabe@example.test',
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
            'role' => UserRole::SuperAdmin->value,
            'status' => 'active',
        ])->assertForbidden();
    }

    public function test_destroy_user_blocked_when_user_has_election_activity(): void
    {
        $actor = $this->superAdmin();
        $target = User::factory()->create([
            'role' => UserRole::Agent->value,
            'status' => UserStatus::Active->value,
        ]);
        ResultSubmission::factory()->create(['submitted_by' => $target->id]);

        $this->actingAs($actor)->delete("/admin/users/{$target->id}")->assertRedirect();

        $this->assertTrue(User::query()->whereKey($target->id)->exists());
    }
}
