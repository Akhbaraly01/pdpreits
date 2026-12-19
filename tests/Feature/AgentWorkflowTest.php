<?php

namespace Tests\Feature;

use App\Enums\ElectionStatus;
use App\Enums\ElectionType;
use App\Enums\SubmissionStatus;
use App\Enums\UserRole;
use App\Models\CollationForm;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\Lga;
use App\Models\Party;
use App\Models\PollingUnit;
use App\Models\ResultSubmission;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AgentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private State $state;
    private Election $election;
    private Party $party;
    private Ward $ward;
    private PollingUnit $ownPu;
    private PollingUnit $otherPu;

    protected function setUp(): void
    {
        parent::setUp();

        $this->state = State::factory()->create(['name' => 'Lagos', 'code' => 'LA']);
        $lga = Lga::factory()->create(['state_id' => $this->state->id]);
        $this->ward = Ward::factory()->create(['lga_id' => $lga->id]);
        $otherWard = Ward::factory()->create(['lga_id' => $lga->id]);

        $this->ownPu = PollingUnit::factory()->create([
            'ward_id' => $this->ward->id,
            'code' => 'LA-TEST-001',
            'registered_voters' => 500,
        ]);
        $this->otherPu = PollingUnit::factory()->create([
            'ward_id' => $otherWard->id,
            'code' => 'LA-TEST-002',
            'registered_voters' => 500,
        ]);

        $this->party = Party::factory()->create(['acronym' => 'PRP']);
        $this->election = Election::factory()->create([
            'type' => ElectionType::Governorship,
            'state_id' => $this->state->id,
            'status' => ElectionStatus::Live,
            'is_demo' => false,
        ]);
        ElectionCandidate::factory()->create([
            'election_id' => $this->election->id,
            'party_id' => $this->party->id,
            'state_id' => $this->state->id,
            'is_demo' => false,
        ]);
    }

    private function payload(PollingUnit $pu): array
    {
        return [
            'election_slug' => $this->election->slug,
            'polling_unit_code' => $pu->code,
            'box_number' => '01',
            'registered_voters' => 500,
            'accredited_voters' => 300,
            'ballot_papers_issued' => 315,
            'unused_ballot_papers' => 15,
            'spoiled_ballot_papers' => 5,
            'rejected_votes' => 5,
            'candidate_votes' => [(string) $this->party->id => 290],
            'candidate_agents' => [(string) $this->party->id => 'Polling Agent'],
            'presiding_officer_name' => 'Test Presiding Officer',
            'result_announced_at' => now()->toIso8601String(),
            'evidence_files' => [UploadedFile::fake()->image('ec8a.png')],
        ];
    }

    private function puAgent(): User
    {
        return User::factory()->create([
            'role' => UserRole::Agent->value,
            'status' => 'active',
            'state_id' => $this->state->id,
            'lga_id' => $this->ward->lga_id,
            'ward_id' => $this->ward->id,
            'polling_unit_id' => $this->ownPu->id,
        ]);
    }

    public function test_assigned_pu_agent_submission_is_auto_verified_but_other_pu_is_rejected(): void
    {
        Storage::fake('local');
        $agent = $this->puAgent();

        $this->actingAs($agent)
            ->post(route('submission.store'), $this->payload($this->otherPu))
            ->assertSessionHasErrors('polling_unit_code');

        $this->assertDatabaseCount('result_submissions', 0);

        $this->actingAs($agent)
            ->post(route('submission.store'), $this->payload($this->ownPu))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $submission = ResultSubmission::query()->firstOrFail();
        $this->assertSame(SubmissionStatus::Verified, $submission->status);
        $this->assertDatabaseHas('polling_unit_results', [
            'submission_id' => $submission->id,
            'verification_status' => 'verified',
        ]);
    }

    public function test_unplaced_agent_cannot_submit_anywhere(): void
    {
        Storage::fake('local');
        $agent = User::factory()->create([
            'role' => UserRole::Agent->value,
            'status' => 'active',
        ]);

        $this->actingAs($agent)
            ->post(route('submission.store'), $this->payload($this->ownPu))
            ->assertSessionHasErrors('polling_unit_code');

        $this->assertDatabaseCount('result_submissions', 0);
    }

    public function test_evidence_upload_by_assigned_agent_auto_verifies_pending_submission(): void
    {
        Storage::fake('local');
        $agent = $this->puAgent();
        $submission = ResultSubmission::factory()->create([
            'election_id' => $this->election->id,
            'polling_unit_id' => $this->ownPu->id,
            'submitted_by' => $agent->id,
            'status' => SubmissionStatus::Pending,
            'is_demo' => false,
        ]);
        $submission->results()->create([
            'election_id' => $this->election->id,
            'polling_unit_id' => $this->ownPu->id,
            'box_number' => '01',
            'party_id' => $this->party->id,
            'election_candidate_id' => ElectionCandidate::query()->value('id'),
            'votes' => 10,
            'verification_status' => 'pending',
            'reported_at' => now(),
            'is_demo' => false,
        ]);

        $this->actingAs($agent)->post('/evidence', [
            'submission_id' => $submission->id,
            'file' => UploadedFile::fake()->image('ec8a.png'),
        ])->assertRedirect();

        $this->assertSame(SubmissionStatus::Verified, $submission->fresh()->status);
        $this->assertDatabaseHas('polling_unit_results', [
            'submission_id' => $submission->id,
            'verification_status' => 'verified',
        ]);
    }

    public function test_ward_agent_ec8b_only_for_own_ward(): void
    {
        Storage::fake('public');
        $wardAgent = User::factory()->create([
            'role' => UserRole::SuperAgent->value,
            'status' => 'active',
            'state_id' => $this->state->id,
            'lga_id' => $this->ward->lga_id,
            'ward_id' => $this->ward->id,
        ]);

        $payload = [
            'election_id' => $this->election->id,
            'lga_id' => $this->ward->lga_id,
            'ward_id' => $this->otherPu->ward_id,
            'total_polling_units' => 10,
            'polling_units_reported' => 9,
            'accredited_voters' => 400,
            'ballot_papers_issued' => 500,
            'unused_ballot_papers' => 90,
            'spoiled_ballot_papers' => 5,
            'rejected_votes' => 5,
            'total_valid_votes' => 400,
            'candidate_votes' => [$this->party->id => 400],
            'candidate_agents' => [],
            'evidence_file' => UploadedFile::fake()->image('ec8b.png'),
        ];

        $this->actingAs($wardAgent)
            ->post('/admin/ec8b', $payload)
            ->assertSessionHasErrors('ward_id');

        $this->assertDatabaseCount('collation_forms', 0);

        $payload['ward_id'] = $this->ward->id;

        $this->actingAs($wardAgent)
            ->post('/admin/ec8b', $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertTrue(CollationForm::query()->where('ward_id', $this->ward->id)->exists());
    }

    public function test_enrollment_requires_placement_for_agent_roles(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::SuperAdmin->value,
            'status' => 'active',
        ]);

        $this->actingAs($actor)->post('/admin/enrollment', [
            'first_name' => 'New',
            'surname' => 'Agent',
            'email' => 'new.agent@example.test',
            'phone' => '08030000000',
            'role' => UserRole::Agent->value,
        ])->assertSessionHasErrors('polling_unit_id');
    }
}
