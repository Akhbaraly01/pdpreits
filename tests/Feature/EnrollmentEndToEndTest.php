<?php

namespace Tests\Feature;

use App\Enums\ElectionStatus;
use App\Enums\Permission;
use App\Enums\SubmissionStatus;
use App\Enums\UserRole;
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
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The full enrollment promise: an administrator enrolls a person, the
 * system places them in exactly one area with the command chain wired,
 * and that account can then actually do its job — and only its job.
 */
class EnrollmentEndToEndTest extends TestCase
{
    use RefreshDatabase;

    private State $state;

    private Lga $lga;

    private Ward $ward;

    private Ward $otherWard;

    private PollingUnit $ownPu;

    private PollingUnit $foreignPu;

    private Election $election;

    private Party $party;

    private User $wardHead;

    protected function setUp(): void
    {
        parent::setUp();

        $this->state = State::factory()->create(['name' => 'Bauchi', 'code' => 'BA']);
        $this->lga = Lga::factory()->create(['name' => 'Bauchi LGA', 'code' => 'BA-01', 'state_id' => $this->state->id]);
        $this->ward = Ward::factory()->create(['name' => 'Ajingi', 'code' => 'BA-01-W1', 'lga_id' => $this->lga->id]);
        $this->otherWard = Ward::factory()->create(['name' => 'Toro', 'code' => 'BA-01-W2', 'lga_id' => $this->lga->id]);

        $this->ownPu = PollingUnit::factory()->create([
            'name' => 'Ajingi Primary School',
            'code' => 'BA-01-W1-PU1',
            'ward_id' => $this->ward->id,
            'registered_voters' => 500,
        ]);
        $this->foreignPu = PollingUnit::factory()->create([
            'name' => 'Toro Market Square',
            'code' => 'BA-01-W2-PU1',
            'ward_id' => $this->otherWard->id,
            'registered_voters' => 500,
        ]);

        $this->party = Party::factory()->create(['name' => 'Allied Peoples Movement', 'acronym' => 'APM']);
        $this->election = Election::factory()->create([
            'name' => 'Bauchi 2027 Governorship',
            'slug' => 'bauchi-2027-governorship',
            'status' => ElectionStatus::Live,
            'state_id' => $this->state->id,
        ]);
        ElectionCandidate::factory()->create([
            'election_id' => $this->election->id,
            'party_id' => $this->party->id,
            'state_id' => $this->state->id,
        ]);

        $this->wardHead = User::factory()->create([
            'role' => UserRole::SuperAgent->value,
            'status' => 'active',
            'state_id' => $this->state->id,
            'lga_id' => $this->lga->id,
            'ward_id' => $this->ward->id,
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create([
            'role' => UserRole::SuperAdmin->value,
            'status' => 'active',
        ]);
    }

    private function enrollPayload(array $overrides = []): array
    {
        return [
            'first_name' => 'New',
            'surname' => 'Agent',
            'email' => 'new.agent@transparency.local',
            'phone' => '08030000001',
            'role' => UserRole::Agent->value,
            'state_id' => $this->state->id,
            'lga_id' => $this->lga->id,
            'ward_id' => $this->ward->id,
            'polling_unit_id' => $this->ownPu->id,
            'password' => 'AgentPass123',
            ...$overrides,
        ];
    }

    private function submissionPayload(PollingUnit $pu): array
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
            'presiding_officer_name' => 'Test Presiding Officer',
            'result_announced_at' => now()->toIso8601String(),
            'evidence_files' => [UploadedFile::fake()->image('ec8a.png')],
        ];
    }

    public function test_enrolled_pu_agent_is_placed_supervised_and_can_only_work_in_assigned_pu(): void
    {
        Storage::fake('local');

        $this->actingAs($this->admin())
            ->post('/admin/enrollment', $this->enrollPayload())
            ->assertRedirect();

        $agent = User::query()->where('email', 'new.agent@transparency.local')->firstOrFail();
        $this->assertSame($this->state->id, $agent->state_id);
        $this->assertSame($this->lga->id, $agent->lga_id);
        $this->assertSame($this->ward->id, $agent->ward_id);
        $this->assertSame($this->ownPu->id, $agent->polling_unit_id);
        $this->assertSame($this->wardHead->id, $agent->supervisor_id);
        $this->assertTrue(Hash::check('AgentPass123', $agent->password));

        // The enrolled account can sign in (via session) and sees its locked
        // assignment on the submission form.
        $this->actingAs($agent)->get('/submission/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submission/create')
                ->where('assignment.locked', true)
                ->where('assignment.polling_unit_id', $this->ownPu->id),
            );

        // Foreign polling unit: rejected server-side, nothing recorded.
        $this->actingAs($agent)
            ->post(route('submission.store'), $this->submissionPayload($this->foreignPu))
            ->assertSessionHasErrors('polling_unit_code');
        $this->assertDatabaseCount('result_submissions', 0);

        // Assigned polling unit: accepted and auto-verified for counting.
        $this->actingAs($agent)
            ->post(route('submission.store'), $this->submissionPayload($this->ownPu))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $submission = ResultSubmission::query()->firstOrFail();
        $this->assertSame(SubmissionStatus::Verified, $submission->status);
        $this->assertDatabaseHas('polling_unit_results', [
            'submission_id' => $submission->id,
            'party_id' => $this->party->id,
            'verification_status' => 'verified',
        ]);

        // EC8A console is likewise prefilled/locked to the assignment.
        $this->actingAs($agent)->get('/admin/ec8a')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('assignment.locked', true)
                ->where('assignment.polling_unit_id', $this->ownPu->id),
            );
    }

    public function test_agent_enrolled_with_only_polling_unit_gets_full_chain_filled(): void
    {
        $this->actingAs($this->admin())
            ->post('/admin/enrollment', $this->enrollPayload([
                'email' => 'partial.chain@transparency.local',
                'state_id' => null,
                'lga_id' => null,
                'ward_id' => null,
            ]))
            ->assertRedirect();

        $agent = User::query()->where('email', 'partial.chain@transparency.local')->firstOrFail();
        $this->assertSame($this->ward->id, $agent->ward_id);
        $this->assertSame($this->lga->id, $agent->lga_id);
        $this->assertSame($this->state->id, $agent->state_id);
        $this->assertSame($this->wardHead->id, $agent->supervisor_id);
    }

    public function test_party_admin_requires_state_placement(): void
    {
        $this->actingAs($this->admin())
            ->post('/admin/enrollment', $this->enrollPayload([
                'email' => 'party.no-state@transparency.local',
                'role' => UserRole::PartyAdmin->value,
                'state_id' => null,
                'lga_id' => null,
                'ward_id' => null,
                'polling_unit_id' => null,
            ]))
            ->assertSessionHasErrors('state_id');
        $this->assertDatabaseMissing('users', ['email' => 'party.no-state@transparency.local']);

        $this->actingAs($this->admin())
            ->post('/admin/enrollment', $this->enrollPayload([
                'email' => 'party.placed@transparency.local',
                'role' => UserRole::PartyAdmin->value,
                'lga_id' => null,
                'ward_id' => null,
                'polling_unit_id' => null,
            ]))
            ->assertRedirect();
        $this->assertDatabaseHas('users', [
            'email' => 'party.placed@transparency.local',
            'role' => UserRole::PartyAdmin->value,
            'state_id' => $this->state->id,
        ]);
    }

    public function test_delegated_state_head_cannot_wire_a_foreign_supervisor(): void
    {
        $foreignState = State::factory()->create(['name' => 'Kano', 'code' => 'KN']);
        $foreignHead = User::factory()->create([
            'role' => UserRole::SuperAgent->value,
            'status' => 'active',
            'state_id' => $foreignState->id,
        ]);

        $head = User::factory()->create([
            'role' => UserRole::StateAdmin->value,
            'status' => 'active',
            'state_id' => $this->state->id,
        ]);
        $head->permissions()->create(['permission' => Permission::TeamManage->value, 'granted' => true]);
        $head->forgetPermissionCache();

        $this->actingAs($head->fresh())
            ->post('/admin/enrollment', $this->enrollPayload([
                'email' => 'foreign.supervisor@transparency.local',
                'supervisor_id' => $foreignHead->id,
            ]))
            ->assertSessionHasErrors('supervisor_id');
        $this->assertDatabaseMissing('users', ['email' => 'foreign.supervisor@transparency.local']);
    }

    public function test_update_reassignment_rewires_supervisor_to_new_ward_head(): void
    {
        $otherHead = User::factory()->create([
            'role' => UserRole::SuperAgent->value,
            'status' => 'active',
            'state_id' => $this->state->id,
            'lga_id' => $this->lga->id,
            'ward_id' => $this->otherWard->id,
        ]);

        $agent = User::factory()->create([
            'role' => UserRole::Agent->value,
            'status' => 'active',
            'first_name' => 'Moving',
            'surname' => 'Agent',
            'phone' => '08030000002',
            'state_id' => $this->state->id,
            'lga_id' => $this->lga->id,
            'ward_id' => $this->ward->id,
            'polling_unit_id' => $this->ownPu->id,
            'supervisor_id' => $this->wardHead->id,
        ]);

        $this->actingAs($this->admin())
            ->put("/admin/enrollment/{$agent->id}", $this->enrollPayload([
                'email' => $agent->email,
                'ward_id' => $this->otherWard->id,
                'polling_unit_id' => $this->foreignPu->id,
                'supervisor_id' => null,
            ]))
            ->assertRedirect();

        $agent->refresh();
        $this->assertSame($this->otherWard->id, $agent->ward_id);
        $this->assertSame($this->foreignPu->id, $agent->polling_unit_id);
        $this->assertSame($otherHead->id, $agent->supervisor_id);
    }
}
