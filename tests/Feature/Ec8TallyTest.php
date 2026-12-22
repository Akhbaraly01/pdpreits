<?php

namespace Tests\Feature;

use App\Enums\ElectionStatus;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\CollationForm;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\Lga;
use App\Models\Party;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\User;
use App\Models\UserPermission;
use App\Models\Ward;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Ec8TallyTest extends TestCase
{
    use RefreshDatabase;

    private State $state;
    private Lga $lga;
    private Ward $ward;
    private PollingUnit $unit;
    private Election $election;
    private Party $party;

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
        $this->party = Party::factory()->create(['name' => 'Peoples Democratic Party', 'acronym' => 'PDP']);
        ElectionCandidate::factory()->create([
            'election_id' => $this->election->id,
            'party_id' => $this->party->id,
            'state_id' => $this->state->id,
        ]);
    }

    private function puAgent(): User
    {
        return User::factory()->create([
            'role' => UserRole::Agent->value,
            'status' => 'active',
            'state_id' => $this->state->id,
            'lga_id' => $this->lga->id,
            'ward_id' => $this->ward->id,
            'polling_unit_id' => $this->unit->id,
        ]);
    }

    private function superAdmin(): User
    {
        return User::factory()->create(['role' => UserRole::SuperAdmin->value, 'status' => 'active']);
    }

    private function tally(array $overrides = []): array
    {
        return [
            'accredited_voters' => 520,
            'ballot_papers_issued' => 800,
            'unused_ballot_papers' => 375,
            'spoiled_ballot_papers' => 10,
            'rejected_votes' => 5,
            'total_valid_votes' => 410,
            'candidate_votes' => [$this->party->id => 410],
            'presiding_officer_name' => 'Test Presiding Officer',
            'gps_latitude' => 10.31,
            'gps_longitude' => 9.84,
            ...$overrides,
        ];
    }

    private function ec8aPayload(array $overrides = []): array
    {
        return [
            'election_id' => $this->election->id,
            'polling_unit_id' => $this->unit->id,
            ...$this->tally(),
            'evidence_file' => UploadedFile::fake()->image('ec8a.jpg'),
            ...$overrides,
        ];
    }

    public function test_ec8a_persists_full_tally(): void
    {
        $agent = $this->puAgent();

        $this->actingAs($agent)->post('/admin/ec8a', $this->ec8aPayload())
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('collation_forms', [
            'election_id' => $this->election->id,
            'ec8_type' => 'EC8A',
            'accredited_voters' => 520,
            'ballot_papers_issued' => 800,
            'unused_ballot_papers' => 375,
            'spoiled_ballot_papers' => 10,
            'rejected_votes' => 5,
            'total_valid_votes' => 410,
            'presiding_officer_name' => 'Test Presiding Officer',
        ]);

        $form = \App\Models\CollationForm::query()->latest('id')->firstOrFail();
        $this->assertSame([$this->party->id => 410], array_map('intval', $form->candidate_votes));
    }

    public function test_ec8a_rejects_tally_where_votes_do_not_sum_to_valid_total(): void
    {
        $this->actingAs($this->puAgent())->post('/admin/ec8a', $this->ec8aPayload([
            'candidate_votes' => [$this->party->id => 400],
        ]))->assertSessionHasErrors('total_valid_votes');
    }

    public function test_ec8a_rejects_unbalanced_ballot_accounting(): void
    {
        $this->actingAs($this->puAgent())->post('/admin/ec8a', $this->ec8aPayload([
            'ballot_papers_issued' => 700,
        ]))->assertSessionHasErrors('ballot_papers_issued');
    }

    public function test_ec8a_rejects_votes_for_party_not_on_ballot(): void
    {
        $otherParty = Party::factory()->create();

        $this->actingAs($this->puAgent())->post('/admin/ec8a', $this->ec8aPayload([
            'candidate_votes' => [$otherParty->id => 410],
        ]))->assertSessionHasErrors('candidate_votes');
    }

    public function test_ec8_pages_only_offer_elections_for_the_agents_state(): void
    {
        $kanoState = State::factory()->create(['name' => 'Kano', 'code' => 'KN']);
        $kanoElection = Election::factory()->create([
            'name' => 'Kano 2027 Governorship',
            'slug' => 'kano-2027-governorship',
            'status' => ElectionStatus::Live,
            'state_id' => $kanoState->id,
        ]);
        $nationalElection = Election::factory()->create([
            'name' => '2027 Presidential',
            'slug' => 'presidential-2027',
            'status' => ElectionStatus::Live,
            'state_id' => null,
        ]);

        $agent = $this->puAgent();

        $response = $this->actingAs($agent)->get('/admin/ec8a')->assertOk();
        $ids = collect($response->viewData('page')['props']['elections'] ?? [])->pluck('id')->all();

        $this->assertContains($this->election->id, $ids);
        $this->assertContains($nationalElection->id, $ids);
        $this->assertNotContains($kanoElection->id, $ids);
        $this->assertArrayNotHasKey($kanoElection->id, $response->viewData('page')['props']['ballotOptions'] ?? []);
    }

    public function test_ec8a_rejects_election_for_another_state(): void
    {
        $kanoState = State::factory()->create(['name' => 'Kano', 'code' => 'KN']);
        $kanoElection = Election::factory()->create([
            'name' => 'Kano 2027 Governorship',
            'slug' => 'kano-2027-governorship',
            'status' => ElectionStatus::Live,
            'state_id' => $kanoState->id,
        ]);
        $kanoParty = Party::factory()->create();
        ElectionCandidate::factory()->create([
            'election_id' => $kanoElection->id,
            'party_id' => $kanoParty->id,
            'state_id' => $kanoState->id,
        ]);

        $this->actingAs($this->puAgent())->post('/admin/ec8a', $this->ec8aPayload([
            'election_id' => $kanoElection->id,
            'candidate_votes' => [$kanoParty->id => 410],
        ]))->assertSessionHasErrors('election_id');
    }

    public function test_ec8e_national_upload_accepted_for_super_admin_with_tally(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get('/admin/ec8e')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/ec8e'));

        $this->actingAs($admin)->post('/admin/ec8e', [
            'election_id' => $this->election->id,
            'total_states' => 37,
            'states_reported' => 37,
            ...$this->tally(),
            'evidence_file' => UploadedFile::fake()->image('ec8e.jpg'),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('collation_forms', [
            'level' => 'national',
            'ec8_type' => 'EC8E',
            'total_units' => 37,
            'units_reported' => 37,
            'total_valid_votes' => 410,
            'uploaded_by' => $admin->id,
        ]);
    }

    public function test_ec8e_forbidden_for_field_agents(): void
    {
        $this->actingAs($this->puAgent())->get('/admin/ec8e')->assertForbidden();
    }

    public function test_ec8_form_delete_is_permission_gated_and_a_grant_enables_it(): void
    {
        Storage::fake('public');

        $agent = $this->puAgent();
        $this->actingAs($agent)->post('/admin/ec8a', $this->ec8aPayload())
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $form = CollationForm::query()->latest('id')->firstOrFail();
        $formId = $form->id;
        $disk = $form->disk;
        $path = $form->file_path;

        // The uploader cannot remove her own form without submissions.manage.
        $this->actingAs($agent)
            ->delete("/admin/ec8/forms/{$formId}")
            ->assertForbidden();
        $this->assertDatabaseHas('collation_forms', ['id' => $formId]);
        $this->assertTrue(Storage::disk($disk)->exists($path));

        // A super-admin grant of submissions.manage unlocks removal for the
        // same agent (permission-gated, not role-gated).
        UserPermission::create([
            'user_id' => $agent->id,
            'permission' => Permission::SubmissionsManage->value,
            'granted' => true,
        ]);
        $agent->forgetPermissionCache();

        $this->actingAs($agent)
            ->delete("/admin/ec8/forms/{$formId}")
            ->assertRedirect();

        $this->assertDatabaseMissing('collation_forms', ['id' => $formId]);
        $this->assertFalse(Storage::disk($disk)->exists($path));
        $this->assertDatabaseHas('audit_logs', ['action' => 'ec8_form.deleted']);
    }
}
