<?php

namespace Tests\Feature;

use App\Enums\ElectionStatus;
use App\Enums\ElectionType;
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
use App\Models\UserPermission;
use App\Models\Ward;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResultSubmissionStateScopeTest extends TestCase
{
    use RefreshDatabase;

    private function state(string $name, string $code): State
    {
        return State::factory()->create(['name' => $name, 'code' => $code]);
    }

    private function pollingUnit(State $state, string $code): PollingUnit
    {
        $lga = Lga::factory()->create(['state_id' => $state->id]);
        $ward = Ward::factory()->create(['lga_id' => $lga->id]);

        return PollingUnit::factory()->create([
            'ward_id' => $ward->id,
            'code' => $code,
        ]);
    }

    private function election(State $state, Party $party): array
    {
        $election = Election::factory()->create([
            'name' => $state->name.' Governorship Election',
            'type' => ElectionType::Governorship,
            'state_id' => $state->id,
            'status' => ElectionStatus::Upcoming,
            'is_demo' => false,
        ]);

        $candidate = ElectionCandidate::factory()->create([
            'election_id' => $election->id,
            'party_id' => $party->id,
            'state_id' => $state->id,
            'is_demo' => false,
        ]);

        return [$election, $candidate];
    }

    private function payload(Election $election, PollingUnit $pu, Party $party, array $overrides = []): array
    {
        return array_replace([
            'election_slug' => $election->slug,
            'polling_unit_code' => $pu->code,
            'registered_voters' => 120,
            'accredited_voters' => 100,
            'ballot_papers_issued' => 110,
            'unused_ballot_papers' => 10,
            'spoiled_ballot_papers' => 5,
            'rejected_votes' => 5,
            'total_valid_votes' => 90,
            'candidate_votes' => [(string) $party->id => 90],
            'presiding_officer_name' => 'Test Presiding Officer',
            'presiding_officer_phone' => '0803 000 0000',
            'result_announced_at' => now()->toIso8601String(),
            'evidence_files' => [UploadedFile::fake()->image('ec8a.png')],
        ], $overrides);
    }

    public function test_governorship_submission_rejects_a_polling_unit_in_another_state(): void
    {
        Storage::fake('local');

        $lagos = $this->state('Lagos', 'LA');
        $abia = $this->state('Abia', 'AB');
        $party = Party::factory()->create(['acronym' => 'APC']);
        [$election] = $this->election($lagos, $party);
        $foreignPu = $this->pollingUnit($abia, 'AB-TEST-001');

        $analyst = User::factory()->create(['role' => UserRole::AnalystAdmin]);

        $this->actingAs($analyst)
            ->post(route('submission.store'), $this->payload($election, $foreignPu, $party))
            ->assertSessionHasErrors('polling_unit_code');

        $this->assertDatabaseCount('result_submissions', 0);
    }

    public function test_governorship_submission_accepts_a_polling_unit_in_the_election_state(): void
    {
        Storage::fake('local');

        $lagos = $this->state('Lagos', 'LA');
        $party = Party::factory()->create(['acronym' => 'APC']);
        [$election] = $this->election($lagos, $party);
        $pu = $this->pollingUnit($lagos, 'LA-TEST-001');

        $analyst = User::factory()->create(['role' => UserRole::AnalystAdmin]);

        $this->actingAs($analyst)
            ->post(route('submission.store'), $this->payload($election, $pu, $party))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseCount('result_submissions', 1);
        $this->assertDatabaseHas('result_submissions', [
            'election_id' => $election->id,
            'polling_unit_id' => $pu->id,
            'registered_voters' => 120,
            'accredited_voters' => 100,
            'ballot_papers_issued' => 110,
            'unused_ballot_papers' => 10,
            'spoiled_ballot_papers' => 5,
            'total_used_ballot_papers' => 100,
            'total_valid_votes' => 90,
            'rejected_votes' => 5,
            'presiding_officer_name' => 'Test Presiding Officer',
            'presiding_officer_phone' => '0803 000 0000',
        ]);
        // Result rows are stamped with the submitting agent's account name.
        $this->assertDatabaseHas('polling_unit_results', [
            'election_id' => $election->id,
            'polling_unit_id' => $pu->id,
            'party_id' => $party->id,
            'votes' => 90,
            'agent_name' => $analyst->fullName(),
        ]);
    }

    public function test_submission_rejects_unbalanced_ballot_accounting(): void
    {
        Storage::fake('local');

        $lagos = $this->state('Lagos', 'LA');
        $party = Party::factory()->create(['acronym' => 'APC']);
        [$election] = $this->election($lagos, $party);
        $pu = $this->pollingUnit($lagos, 'LA-TEST-003');

        $analyst = User::factory()->create(['role' => UserRole::AnalystAdmin]);

        $this->actingAs($analyst)
            ->post(route('submission.store'), $this->payload($election, $pu, $party, [
                'unused_ballot_papers' => 0,
            ]))
            ->assertSessionHasErrors('unused_ballot_papers');

        $this->assertDatabaseCount('result_submissions', 0);
        $this->assertDatabaseCount('polling_unit_results', 0);
    }

    public function test_submission_rejects_votes_cast_above_accreditation(): void
    {
        Storage::fake('local');

        $lagos = $this->state('Lagos', 'LA');
        $party = Party::factory()->create(['acronym' => 'APC']);
        [$election] = $this->election($lagos, $party);
        $pu = $this->pollingUnit($lagos, 'LA-TEST-004');

        $analyst = User::factory()->create(['role' => UserRole::AnalystAdmin]);

        $this->actingAs($analyst)
            ->post(route('submission.store'), $this->payload($election, $pu, $party, [
                'accredited_voters' => 50,
                'registered_voters' => 60,
                'ballot_papers_issued' => 110,
            ]))
            ->assertSessionHasErrors('accredited_voters');

        $this->assertDatabaseCount('result_submissions', 0);
        $this->assertDatabaseCount('polling_unit_results', 0);
    }

    public function test_submission_is_rejected_when_the_election_has_no_published_candidates(): void
    {
        Storage::fake('local');

        $lagos = $this->state('Lagos', 'LA');
        $election = Election::factory()->create([
            'name' => 'Presidential Election',
            'type' => ElectionType::Presidential,
            'state_id' => null,
            'status' => ElectionStatus::Upcoming,
            'is_demo' => false,
        ]);
        $pu = $this->pollingUnit($lagos, 'LA-TEST-002');

        $analyst = User::factory()->create(['role' => UserRole::AnalystAdmin]);

        $this->actingAs($analyst)
            ->post(route('submission.store'), [
                'election_slug' => $election->slug,
                'polling_unit_code' => $pu->code,
                'registered_voters' => 100,
                'accredited_voters' => 100,
                'ballot_papers_issued' => 100,
                'unused_ballot_papers' => 0,
                'spoiled_ballot_papers' => 0,
                'total_valid_votes' => 0,
                'rejected_votes' => 0,
                'candidate_votes' => [],
                'presiding_officer_name' => 'Test Presiding Officer',
                'evidence_files' => [UploadedFile::fake()->image('ec8a.png')],
            ])
            ->assertSessionHasErrors('election_slug');

        $this->assertDatabaseCount('result_submissions', 0);
        $this->assertDatabaseCount('polling_unit_results', 0);
    }

    public function test_candidate_endpoint_ignores_a_conflicting_state_query_for_a_state_scoped_election(): void
    {
        $lagos = $this->state('Lagos', 'LA');
        $abia = $this->state('Abia', 'AB');
        $party = Party::factory()->create(['acronym' => 'APC']);
        [$election, $candidate] = $this->election($lagos, $party);

        $response = $this->getJson(
            route('api.elections.candidates', $election).'?state='.$abia->code
        );

        $response->assertOk()->assertJsonCount(1)->assertJsonFragment([
            'id' => $candidate->id,
            'name' => $candidate->name,
        ]);
    }

    public function test_submission_edit_and_delete_are_permission_gated_not_role_gated(): void
    {
        Storage::fake('local');

        $lagos = $this->state('Lagos', 'LA');
        $party = Party::factory()->create(['acronym' => 'APC']);
        [$election] = $this->election($lagos, $party);
        $pu = $this->pollingUnit($lagos, 'LA-TEST-005');
        $agent = User::factory()->create(['role' => UserRole::Agent]);

        $submission = ResultSubmission::create([
            'election_id' => $election->id,
            'polling_unit_id' => $pu->id,
            'submitted_by' => $agent->id,
            'status' => SubmissionStatus::Pending,
        ]);

        // Without submissions.manage the submitter can neither edit nor
        // delete her own report, whatever her role.
        $this->actingAs($agent)
            ->put(route('submission.update', $submission), ['notes' => 'edited by agent'])
            ->assertForbidden();
        $this->actingAs($agent)
            ->delete(route('submission.destroy', $submission))
            ->assertForbidden();
        $this->assertDatabaseHas('result_submissions', ['id' => $submission->id]);

        // Once a super admin grants submissions.manage, the very same agent
        // can edit and delete: the gate is the permission, not the role.
        UserPermission::create([
            'user_id' => $agent->id,
            'permission' => Permission::SubmissionsManage->value,
            'granted' => true,
        ]);
        $agent->forgetPermissionCache();

        $this->actingAs($agent)
            ->put(route('submission.update', $submission), ['notes' => 'edited by agent'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertDatabaseHas('result_submissions', [
            'id' => $submission->id,
            'notes' => 'edited by agent',
        ]);

        $this->actingAs($agent)
            ->delete(route('submission.destroy', $submission))
            ->assertRedirect(route('submission.index'));
        $this->assertDatabaseMissing('result_submissions', ['id' => $submission->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'submission.deleted']);
    }

    public function test_super_admin_can_delete_a_submission(): void
    {
        Storage::fake('local');

        $lagos = $this->state('Lagos', 'LA');
        $party = Party::factory()->create(['acronym' => 'APC']);
        [$election] = $this->election($lagos, $party);
        $pu = $this->pollingUnit($lagos, 'LA-TEST-006');
        $agent = User::factory()->create(['role' => UserRole::Agent]);

        $submission = ResultSubmission::create([
            'election_id' => $election->id,
            'polling_unit_id' => $pu->id,
            'submitted_by' => $agent->id,
            'status' => SubmissionStatus::Pending,
        ]);

        $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $this->actingAs($admin)
            ->delete(route('submission.destroy', $submission))
            ->assertRedirect(route('submission.index'));
        $this->assertDatabaseMissing('result_submissions', ['id' => $submission->id]);
    }
}

