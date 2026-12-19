<?php

namespace Tests\Feature;

use App\Enums\ElectionStatus;
use App\Enums\Permission;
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
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AgentTierWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private State $state;
    private Lga $lga;
    private Ward $ward;
    private PollingUnit $unit;
    private Election $election;

    protected function setUp(): void
    {
        parent::setUp();

        $this->state = State::factory()->create(['name' => 'Bauchi', 'code' => 'BA']);
        $this->lga = Lga::factory()->create(['name' => 'Bauchi LGA', 'code' => 'BA-02', 'state_id' => $this->state->id]);
        $this->ward = Ward::factory()->create(['name' => 'Ajingi', 'code' => 'BA-02-W1', 'lga_id' => $this->lga->id]);
        $this->unit = PollingUnit::factory()->create([
            'name' => 'Ajingi Primary School',
            'code' => 'BA-02-W1-PU1',
            'ward_id' => $this->ward->id,
            'registered_voters' => 800,
        ]);

        $this->election = Election::factory()->create([
            'name' => 'Bauchi 2027 Governorship',
            'slug' => 'bauchi-2027-governorship',
            'status' => ElectionStatus::Live,
            'state_id' => $this->state->id,
        ]);
        $party = Party::factory()->create(['name' => 'Peoples Redemption Party', 'acronym' => 'PRP']);
        ElectionCandidate::factory()->create([
            'election_id' => $this->election->id,
            'party_id' => $party->id,
            'state_id' => $this->state->id,
        ]);
    }

    private function agent(UserRole $role, array $placement = []): User
    {
        return User::factory()->create([
            'role' => $role->value,
            'status' => 'active',
            'state_id' => $this->state->id,
            ...$placement,
        ]);
    }

    private function puAgent(): User
    {
        return $this->agent(UserRole::Agent, [
            'lga_id' => $this->lga->id,
            'ward_id' => $this->ward->id,
            'polling_unit_id' => $this->unit->id,
        ]);
    }

    private function wardAgent(): User
    {
        return $this->agent(UserRole::SuperAgent, [
            'lga_id' => $this->lga->id,
            'ward_id' => $this->ward->id,
        ]);
    }

    private function lgaAgent(): User
    {
        return $this->agent(UserRole::LgaAdmin, [
            'lga_id' => $this->lga->id,
        ]);
    }

    private function stateAgent(): User
    {
        return $this->agent(UserRole::StateAdmin);
    }

    private function evidence(): UploadedFile
    {
        return UploadedFile::fake()->image('ec8.jpg');
    }

    /** Balanced EC8 tally for the Bauchi election (PRP ballot). */
    private function tally(int $valid = 410): array
    {
        $candidate = ElectionCandidate::query()->where('election_id', $this->election->id)->firstOrFail();
        $rejected = 5;
        $spoiled = 10;
        $used = $valid + $rejected + $spoiled;

        return [
            'accredited_voters' => 520,
            'ballot_papers_issued' => $used + 375,
            'unused_ballot_papers' => 375,
            'spoiled_ballot_papers' => $spoiled,
            'rejected_votes' => $rejected,
            'total_valid_votes' => $valid,
            'candidate_votes' => [$candidate->party_id => $valid],
            'candidate_agents' => [],
            'presiding_officer_name' => 'Test Presiding Officer',
        ];
    }

    /* ------------------------------------------------------------------ */
    /* EC8 forms: page prefill/lock + upload acceptance/rejection         */
    /* ------------------------------------------------------------------ */

    public function test_pu_agent_ec8a_prefilled_locked_and_upload_accepted(): void
    {
        $agent = $this->puAgent();

        $this->actingAs($agent)->get('/admin/ec8a')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/ec8a')
                ->where('assignment.level', 'polling_unit')
                ->where('assignment.locked', true)
                ->where('assignment.polling_unit_id', $this->unit->id),
            );

        $this->actingAs($agent)->post('/admin/ec8a', [
            'election_id' => $this->election->id,
            'polling_unit_id' => $this->unit->id,
            'notes' => 'Signed form attached.',
            ...$this->tally(),
            'evidence_file' => $this->evidence(),
        ])->assertRedirect();

        $this->assertDatabaseHas('collation_forms', [
            'election_id' => $this->election->id,
            'level' => 'polling_unit',
            'ec8_type' => 'EC8A',
            'polling_unit_id' => $this->unit->id,
            'uploaded_by' => $agent->id,
            'notes' => 'Signed form attached.',
        ]);
    }

    public function test_ward_agent_ec8b_prefilled_locked_and_upload_accepted(): void
    {
        $agent = $this->wardAgent();

        $this->actingAs($agent)->get('/admin/ec8b')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/ec8b')
                ->where('assignment.level', 'ward')
                ->where('assignment.locked', true)
                ->where('assignment.ward_id', $this->ward->id),
            );

        $this->actingAs($agent)->post('/admin/ec8b', [
            'election_id' => $this->election->id,
            'lga_id' => $this->lga->id,
            'ward_id' => $this->ward->id,
            'total_polling_units' => 9,
            'polling_units_reported' => 9,
            ...$this->tally(),
            'evidence_file' => $this->evidence(),
        ])->assertRedirect();

        $this->assertDatabaseHas('collation_forms', [
            'level' => 'ward',
            'ec8_type' => 'EC8B',
            'ward_id' => $this->ward->id,
            'total_units' => 9,
            'units_reported' => 9,
        ]);
    }

    public function test_lga_agent_ec8c_prefilled_locked_and_upload_accepted(): void
    {
        $agent = $this->lgaAgent();

        $this->actingAs($agent)->get('/admin/ec8c')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/ec8c')
                ->where('assignment.level', 'lga')
                ->where('assignment.locked', true)
                ->where('assignment.lga_id', $this->lga->id),
            );

        $this->actingAs($agent)->post('/admin/ec8c', [
            'election_id' => $this->election->id,
            'lga_id' => $this->lga->id,
            'total_wards' => 11,
            'wards_reported' => 10,
            ...$this->tally(),
            'evidence_file' => $this->evidence(),
        ])->assertRedirect();

        $this->assertDatabaseHas('collation_forms', [
            'level' => 'lga',
            'ec8_type' => 'EC8C',
            'lga_id' => $this->lga->id,
            'total_units' => 11,
            'units_reported' => 10,
        ]);
    }

    public function test_state_agent_ec8d_prefilled_locked_and_upload_accepted(): void
    {
        $agent = $this->stateAgent();

        $this->actingAs($agent)->get('/admin/ec8d')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/ec8d')
                ->where('assignment.level', 'state')
                ->where('assignment.locked', true)
                ->where('assignment.state_id', $this->state->id),
            );

        $this->actingAs($agent)->post('/admin/ec8d', [
            'election_id' => $this->election->id,
            'state_id' => $this->state->id,
            'total_lgas' => 20,
            'lgas_reported' => 18,
            ...$this->tally(),
            'evidence_file' => $this->evidence(),
        ])->assertRedirect();

        $this->assertDatabaseHas('collation_forms', [
            'level' => 'state',
            'ec8_type' => 'EC8D',
            'state_id' => $this->state->id,
            'total_units' => 20,
            'units_reported' => 18,
        ]);
    }

    public function test_each_tier_cannot_upload_outside_its_area(): void
    {
        $foreignState = State::factory()->create(['name' => 'Kano', 'code' => 'KN']);
        $foreignLga = Lga::factory()->create(['state_id' => $foreignState->id]);
        $foreignWard = Ward::factory()->create(['lga_id' => $foreignLga->id]);
        $foreignUnit = PollingUnit::factory()->create(['ward_id' => $foreignWard->id]);

        // PU agent -> other unit
        $this->actingAs($this->puAgent())->post('/admin/ec8a', [
            'election_id' => $this->election->id,
            'polling_unit_id' => $foreignUnit->id,
            ...$this->tally(),
            'evidence_file' => $this->evidence(),
        ])->assertSessionHasErrors('polling_unit_id');

        // Ward agent -> foreign ward
        $this->actingAs($this->wardAgent())->post('/admin/ec8b', [
            'election_id' => $this->election->id,
            'lga_id' => $foreignLga->id,
            'ward_id' => $foreignWard->id,
            'total_polling_units' => 1,
            'polling_units_reported' => 1,
            ...$this->tally(),
            'evidence_file' => $this->evidence(),
        ])->assertSessionHasErrors('ward_id');

        // LGA agent -> foreign LGA
        $this->actingAs($this->lgaAgent())->post('/admin/ec8c', [
            'election_id' => $this->election->id,
            'lga_id' => $foreignLga->id,
            'total_wards' => 1,
            'wards_reported' => 1,
            ...$this->tally(),
            'evidence_file' => $this->evidence(),
        ])->assertSessionHasErrors('lga_id');

        // State agent -> foreign state
        $this->actingAs($this->stateAgent())->post('/admin/ec8d', [
            'election_id' => $this->election->id,
            'state_id' => $foreignState->id,
            'total_lgas' => 1,
            'lgas_reported' => 1,
            ...$this->tally(),
            'evidence_file' => $this->evidence(),
        ])->assertSessionHasErrors('state_id');
    }

    /* ------------------------------------------------------------------ */
    /* Result submission: PU agent auto-counts; others stay pending        */
    /* ------------------------------------------------------------------ */

    private function submissionPayload(array $overrides = []): array
    {
        $candidate = ElectionCandidate::query()->where('election_id', $this->election->id)->firstOrFail();

        return [
            'election_slug' => $this->election->slug,
            'polling_unit_code' => $this->unit->code,
            'box_number' => '01',
            'registered_voters' => 800,
            'accredited_voters' => 520,
            'ballot_papers_issued' => 800,
            'unused_ballot_papers' => 375,
            'spoiled_ballot_papers' => 10,
            'rejected_votes' => 5,
            'presiding_officer_name' => 'Test Presiding Officer',
            'candidate_votes' => [$candidate->party_id => 410],
            'candidate_agents' => [],
            'evidence_files' => [UploadedFile::fake()->image('signed-ec8a.jpg')],
            ...$overrides,
        ];
    }

    public function test_pu_agent_signed_submission_auto_verifies_and_counts(): void
    {
        $agent = $this->puAgent();

        $response = $this->actingAs($agent)->post('/submission', $this->submissionPayload());
        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        $submission = ResultSubmission::query()->where('submitted_by', $agent->id)->firstOrFail();
        $this->assertSame(SubmissionStatus::Verified, $submission->status);
        $this->assertDatabaseHas('polling_unit_results', [
            'submission_id' => $submission->id,
            'polling_unit_id' => $this->unit->id,
            'verification_status' => 'verified',
            'votes' => 410,
        ]);
    }

    public function test_ward_agent_submission_for_assigned_ward_unit_auto_counts(): void
    {
        $agent = $this->wardAgent();

        $response = $this->actingAs($agent)->post('/submission', $this->submissionPayload());
        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        $submission = ResultSubmission::query()->where('submitted_by', $agent->id)->firstOrFail();
        $this->assertSame(SubmissionStatus::Verified, $submission->status);
    }

    public function test_pu_agent_cannot_submit_for_foreign_unit(): void
    {
        $agent = $this->puAgent();
        $kanoState = State::factory()->create(['name' => 'Kano', 'code' => 'KN']);
        $kanoLga = Lga::factory()->create(['state_id' => $kanoState->id]);
        $kanoWard = Ward::factory()->create(['lga_id' => $kanoLga->id]);
        $kanoUnit = PollingUnit::factory()->create(['ward_id' => $kanoWard->id, 'registered_voters' => 800]);

        $this->actingAs($agent)->post('/submission', $this->submissionPayload([
            'polling_unit_code' => $kanoUnit->code,
        ]))->assertSessionHasErrors();

        $this->assertDatabaseMissing('result_submissions', ['polling_unit_id' => $kanoUnit->id]);
    }

    /* ------------------------------------------------------------------ */
    /* Permissions per tier                                                */
    /* ------------------------------------------------------------------ */

    public function test_tier_permissions_match_role_definitions(): void
    {
        $pu = $this->puAgent();
        $this->assertTrue($pu->hasPermission(Permission::SubmissionsCreate->value));
        $this->assertTrue($pu->hasPermission(Permission::PollingUnitResultsUploadEc8a->value));
        $this->assertFalse($pu->hasPermission(Permission::SubmissionsVerify->value));
        $this->assertFalse($pu->hasPermission(Permission::WardSummaryUploadEc8b->value));

        $ward = $this->wardAgent();
        $this->assertTrue($ward->hasPermission(Permission::WardSummaryUploadEc8b->value));
        $this->assertTrue($ward->hasPermission(Permission::PollingUnitResultsUploadEc8a->value));
        $this->assertFalse($ward->hasPermission(Permission::LgaSummaryUploadEc8c->value));
        $this->assertFalse($ward->hasPermission(Permission::StateSummaryUploadEc8d->value));

        $lga = $this->lgaAgent();
        $this->assertTrue($lga->hasPermission(Permission::LgaSummaryUploadEc8c->value));
        $this->assertFalse($lga->hasPermission(Permission::StateSummaryUploadEc8d->value));

        $state = $this->stateAgent();
        $this->assertTrue($state->hasPermission(Permission::StateSummaryUploadEc8d->value));
        $this->assertFalse($state->hasPermission(Permission::LgaSummaryUploadEc8c->value));
    }

    public function test_each_tier_landing_page_is_its_work_page(): void
    {
        $this->assertSame('/submission/create', UserRole::Agent->landingPath());
        $this->assertSame('/submission/create', UserRole::SuperAgent->landingPath());
        $this->assertSame('/admin/lgas', UserRole::LgaAdmin->landingPath());
        $this->assertSame('/admin/states', UserRole::StateAdmin->landingPath());
    }
}
