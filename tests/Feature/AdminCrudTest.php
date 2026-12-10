<?php

namespace Tests\Feature;

use App\Enums\ElectionStatus;
use App\Enums\ElectionType;
use App\Enums\SubmissionStatus;
use App\Enums\UserRole;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\Party;
use App\Models\PollingUnit;
use App\Models\PollingUnitResult;
use App\Models\ResultSubmission;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminCrudTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        return User::factory()->create([
            'role' => UserRole::SuperAdmin->value,
            'status' => 'active',
        ]);
    }

    public function test_party_create_update_and_delete_guard(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)->post('/admin/parties', [
            'name' => 'Probe Party',
            'acronym' => 'PRB',
            'color' => '#123456',
            'founded_year' => 2020,
            'ideology' => 'Test ideology',
            'is_active' => true,
        ])->assertRedirect()->assertSessionHas('success');

        $party = Party::query()->where('acronym', 'PRB')->firstOrFail();

        $this->actingAs($actor)->put("/admin/parties/{$party->id}", [
            'name' => 'Probe Party Renamed',
            'acronym' => 'PRB',
            'color' => '#654321',
            'founded_year' => 2021,
            'ideology' => 'Updated ideology',
            'is_active' => false,
        ])->assertRedirect();

        $this->assertSame('Probe Party Renamed', $party->fresh()->name);
        $this->assertFalse($party->fresh()->is_active);

        ElectionCandidate::factory()->create(['party_id' => $party->id]);

        $this->actingAs($actor)->delete("/admin/parties/{$party->id}")->assertRedirect();

        $this->assertTrue(Party::query()->whereKey($party->id)->exists(), 'Party with candidates must not be deletable.');
    }

    public function test_election_create_and_delete_guard(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)->post('/admin/elections', [
            'name' => 'Probe Governorship Election',
            'slug' => 'probe-governorship-election',
            'type' => ElectionType::Governorship->value,
            'status' => ElectionStatus::Upcoming->value,
            'election_date' => '2027-02-06',
            'description' => 'Probe',
            'is_demo' => false,
        ])->assertRedirect()->assertSessionHas('success');

        $election = Election::query()->where('slug', 'probe-governorship-election')->firstOrFail();
        ElectionCandidate::factory()->create(['election_id' => $election->id]);

        $this->actingAs($actor)->delete("/admin/elections/{$election->slug}")->assertRedirect();

        $this->assertTrue(Election::query()->whereKey($election->id)->exists(), 'Election with candidates must not be deletable.');
    }

    public function test_candidate_create_update_and_delete_guard_with_results(): void
    {
        $actor = $this->superAdmin();
        $election = Election::factory()->create();
        $party = Party::factory()->create();

        $this->actingAs($actor)->post('/admin/candidates', [
            'name' => 'Probe Candidate',
            'election_id' => $election->id,
            'party_id' => $party->id,
            'state_id' => null,
            'running_mate' => 'Probe Mate',
            'declared_votes' => 123,
            'is_demo' => false,
        ])->assertRedirect()->assertSessionHas('success');

        $candidate = ElectionCandidate::query()->where('name', 'Probe Candidate')->firstOrFail();

        $this->actingAs($actor)->put("/admin/candidates/{$candidate->id}", [
            'name' => 'Probe Candidate Renamed',
            'election_id' => $election->id,
            'party_id' => $party->id,
            'state_id' => null,
            'running_mate' => 'Probe Mate',
            'declared_votes' => 456,
            'is_demo' => false,
        ])->assertRedirect();

        $this->assertSame('Probe Candidate Renamed', $candidate->fresh()->name);
        $this->assertSame(456, $candidate->fresh()->declared_votes);

        PollingUnitResult::factory()->create([
            'election_id' => $election->id,
            'polling_unit_id' => PollingUnit::factory()->create()->id,
            'party_id' => $party->id,
            'election_candidate_id' => $candidate->id,
            'box_number' => '01',
            'is_demo' => false,
        ]);

        $this->actingAs($actor)->delete("/admin/candidates/{$candidate->id}")->assertRedirect();

        $this->assertTrue(ElectionCandidate::query()->whereKey($candidate->id)->exists(), 'Candidate with results must not be deletable.');
    }

    public function test_settings_shape_and_support_email_update(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)
            ->get('/admin/settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/settings')
                ->where('settings.0.key', 'support_email')
                ->where('settings.0.immutable', false)
                ->where('settings.1.key', 'demo_mode')
                ->where('settings.1.immutable', true));

        $this->actingAs($actor)->put('/admin/settings', [
            'key' => 'support_email',
            'value' => 'help@example.test',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('help@example.test', Setting::get('support_email'));
    }

    public function test_analytics_page_provides_trends_and_coverage(): void
    {
        $this->actingAs($this->superAdmin())
            ->get('/admin/analytics')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/analytics')
                ->has('stats.verification_rate')
                ->has('trend', 14)
                ->has('byStatus')
                ->has('topElections')
                ->has('coverageByState'));
    }

    public function test_dashboard_shares_real_pending_submission_notifications(): void
    {
        ResultSubmission::factory()->create([
            'status' => SubmissionStatus::Pending,
            'is_demo' => false,
        ]);

        $this->actingAs($this->superAdmin())
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/dashboard')
                ->has('notifications', 1)
                ->where('notifications.0.href', '/admin/submissions'));
    }
}
