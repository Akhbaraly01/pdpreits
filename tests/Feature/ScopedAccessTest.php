<?php

namespace Tests\Feature;

use App\Enums\ElectionStatus;
use App\Enums\UserRole;
use App\Models\AgentAssignment;
use App\Models\DiscrepancyReport;
use App\Models\Election;
use App\Models\EvidenceFile;
use App\Models\Lga;
use App\Models\PollingUnit;
use App\Models\ResultSubmission;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Row-level scoping beyond the console pages: submissions, evidence,
 * discrepancy reports and agent assignments must stay inside the
 * signed-in officer's placement, whoever asks by ID.
 */
class ScopedAccessTest extends TestCase
{
    use RefreshDatabase;

    private State $homeState;

    private State $foreignState;

    private Lga $homeLga;

    private Lga $foreignLga;

    private Ward $homeWard;

    private Ward $foreignWard;

    private PollingUnit $homePu;

    private PollingUnit $foreignPu;

    private Election $election;

    private User $homeAgent;

    private User $foreignAgent;

    private User $homeStateHead;

    private User $foreignStateHead;

    protected function setUp(): void
    {
        parent::setUp();

        $this->homeState = State::factory()->create(['name' => 'Bauchi', 'code' => 'BA']);
        $this->homeLga = Lga::factory()->create(['state_id' => $this->homeState->id]);
        $this->homeWard = Ward::factory()->create(['lga_id' => $this->homeLga->id]);
        $this->homePu = PollingUnit::factory()->create(['ward_id' => $this->homeWard->id, 'code' => 'BA-PU-1']);

        $this->foreignState = State::factory()->create(['name' => 'Kano', 'code' => 'KN']);
        $this->foreignLga = Lga::factory()->create(['state_id' => $this->foreignState->id]);
        $this->foreignWard = Ward::factory()->create(['lga_id' => $this->foreignLga->id]);
        $this->foreignPu = PollingUnit::factory()->create(['ward_id' => $this->foreignWard->id, 'code' => 'KN-PU-1']);

        $this->election = Election::factory()->create([
            'status' => ElectionStatus::Live,
            'state_id' => $this->homeState->id,
        ]);

        $this->homeAgent = $this->placedAgent($this->homeState, $this->homeLga, $this->homeWard, $this->homePu);
        $this->foreignAgent = $this->placedAgent($this->foreignState, $this->foreignLga, $this->foreignWard, $this->foreignPu);
        $this->homeStateHead = $this->placedUser(UserRole::StateAdmin, $this->homeState);
        $this->foreignStateHead = $this->placedUser(UserRole::StateAdmin, $this->foreignState);
    }

    private function placedAgent(State $state, Lga $lga, Ward $ward, PollingUnit $pu): User
    {
        return User::factory()->create([
            'role' => UserRole::Agent->value,
            'status' => 'active',
            'state_id' => $state->id,
            'lga_id' => $lga->id,
            'ward_id' => $ward->id,
            'polling_unit_id' => $pu->id,
        ]);
    }

    private function placedUser(UserRole $role, State $state, ?Lga $lga = null): User
    {
        return User::factory()->create([
            'role' => $role->value,
            'status' => 'active',
            'state_id' => $state->id,
            'lga_id' => $lga?->id,
        ]);
    }

    private function homeSubmission(): ResultSubmission
    {
        return ResultSubmission::factory()->create([
            'submitted_by' => $this->homeAgent->id,
            'polling_unit_id' => $this->homePu->id,
            'election_id' => $this->election->id,
        ]);
    }

    /* ------------------------------------------------------------ submissions */

    public function test_submission_show_is_limited_to_submitter_and_own_area(): void
    {
        $submission = $this->homeSubmission();

        $this->actingAs($this->homeAgent)->get("/submission/{$submission->id}")->assertOk();
        $this->actingAs($this->homeStateHead)->get("/submission/{$submission->id}")->assertOk();
        $this->actingAs($this->foreignAgent)->get("/submission/{$submission->id}")->assertForbidden();
        $this->actingAs($this->foreignStateHead)->get("/submission/{$submission->id}")->assertForbidden();
    }

    public function test_evidence_download_is_limited_to_submitter_and_scoped_verifiers(): void
    {
        $submission = $this->homeSubmission();
        $evidence = EvidenceFile::create([
            'submission_id' => $submission->id,
            'uploaded_by' => $this->homeAgent->id,
            'disk' => 'local',
            'path' => 'evidence/scoped-test.pdf',
            'original_name' => 'ec8a.pdf',
            'mime_type' => 'application/pdf',
            'size' => 1234,
            'sha256' => hash('sha256', 'scoped-test'),
            'captured_at' => now(),
            'is_public' => false,
        ]);

        // Foreign verifier (holds submissions.verify but outside scope): 403.
        $this->actingAs($this->foreignStateHead)->get("/evidence/{$evidence->id}")->assertForbidden();
        // Foreign agent: 403.
        $this->actingAs($this->foreignAgent)->get("/evidence/{$evidence->id}")->assertForbidden();
        // Submitter and own-state verifier pass the gate (404: file not on disk).
        $this->actingAs($this->homeAgent)->get("/evidence/{$evidence->id}")->assertNotFound();
        $this->actingAs($this->homeStateHead)->get("/evidence/{$evidence->id}")->assertNotFound();
    }

    /* ----------------------------------------------------------- discrepancies */

    private function report(PollingUnit $pu, Ward $ward, Lga $lga, State $state, User $reporter): DiscrepancyReport
    {
        return DiscrepancyReport::create([
            'election_id' => $this->election->id,
            'polling_unit_id' => $pu->id,
            'state_id' => $state->id,
            'lga_id' => $lga->id,
            'ward_id' => $ward->id,
            'reported_by' => $reporter->id,
            'description' => 'Tally mismatch at this polling unit.',
            'status' => 'pending',
        ]);
    }

    public function test_discrepancy_index_and_show_are_scoped_to_placement(): void
    {
        $home = $this->report($this->homePu, $this->homeWard, $this->homeLga, $this->homeState, $this->homeAgent);
        $foreign = $this->report($this->foreignPu, $this->foreignWard, $this->foreignLga, $this->foreignState, $this->foreignAgent);

        // Home agent: sees the home report (own PU area), not the foreign one.
        $this->actingAs($this->homeAgent)->get('/discrepancies')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('reports.total', 1));
        $this->actingAs($this->homeAgent)->get("/discrepancies/{$home->reference}")->assertOk();
        $this->actingAs($this->homeAgent)->get("/discrepancies/{$foreign->reference}")->assertForbidden();

        // Foreign state head: foreign report only.
        $this->actingAs($this->foreignStateHead)->get('/discrepancies')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('reports.total', 1));
        $this->actingAs($this->foreignStateHead)->get("/discrepancies/{$home->reference}")->assertForbidden();

        // Unplaced viewer: national read-only oversight (legacy AgentScope
        // rule) — can read every report, but cannot review (can_review
        // stays false, covered by DiscrepancyReviewTest).
        $viewer = User::factory()->create(['role' => UserRole::Viewer->value, 'status' => 'active']);
        $this->actingAs($viewer)->get('/discrepancies')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('reports.total', 2));
        $this->actingAs($viewer)->get("/discrepancies/{$home->reference}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('report.can_review', false));
    }

    public function test_discrepancy_self_review_is_blocked_but_scoped_verifier_can_review(): void
    {
        $report = $this->report($this->homePu, $this->homeWard, $this->homeLga, $this->homeState, $this->homeStateHead);

        // Reporter cannot review their own report even though they can verify.
        $this->actingAs($this->homeStateHead)
            ->put(route('discrepancies.update', $report), ['status' => 'confirmed'])
            ->assertForbidden();

        // A different in-scope verifier (LGA admin of the same state) can.
        $lgaHead = $this->placedUser(UserRole::LgaAdmin, $this->homeState, $this->homeLga);
        $this->actingAs($lgaHead)
            ->put(route('discrepancies.update', $report), [
                'status' => 'confirmed',
                'review_notes' => 'Checked against the signed form.',
            ])
            ->assertRedirect(route('discrepancies.show', $report));
        $this->assertSame('confirmed', $report->fresh()->status->value);
    }

    /* ------------------------------------------------------- agent assignments */

    public function test_state_head_manages_assignments_only_in_own_state(): void
    {
        $payload = [
            'user_id' => $this->homeAgent->id,
            'election_id' => $this->election->id,
            'state_id' => $this->homeState->id,
            'lga_id' => $this->homeLga->id,
            'ward_id' => $this->homeWard->id,
            'polling_unit_id' => $this->homePu->id,
            'assignment_type' => 'polling_unit',
            'status' => 'active',
        ];

        $this->actingAs($this->homeStateHead)
            ->post('/admin/agent-assignments', $payload)
            ->assertRedirect(route('admin.agent-assignments'));
        $this->assertDatabaseHas('agent_assignments', [
            'user_id' => $this->homeAgent->id,
            'state_id' => $this->homeState->id,
        ]);

        // Foreign agent + foreign state: rejected.
        $this->actingAs($this->homeStateHead)
            ->post('/admin/agent-assignments', [
                ...$payload,
                'user_id' => $this->foreignAgent->id,
                'state_id' => $this->foreignState->id,
                'lga_id' => $this->foreignLga->id,
            ])
            ->assertSessionHasErrors(['user_id', 'state_id']);

        // Index list is scoped too: a foreign assignment created by a
        // national admin is invisible to the home state head.
        AgentAssignment::create([
            'user_id' => $this->foreignAgent->id,
            'election_id' => $this->election->id,
            'state_id' => $this->foreignState->id,
            'assignment_type' => 'polling_unit',
            'status' => 'active',
            'assigned_at' => now(),
        ]);
        $this->actingAs($this->homeStateHead)->get('/admin/agent-assignments')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('assignments.total', 1));
    }
}
