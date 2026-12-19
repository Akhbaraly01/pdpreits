<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Election;
use App\Models\Lga;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Ec8AssignmentTest extends TestCase
{
    use RefreshDatabase;

    private function geography(): array
    {
        $state = State::factory()->create(['name' => 'Bauchi', 'code' => 'BA']);
        $lga = Lga::factory()->create(['name' => 'Bauchi', 'code' => 'BA-02', 'state_id' => $state->id]);
        $ward = Ward::factory()->create(['name' => 'Ajingi', 'code' => 'BA-02-W1', 'lga_id' => $lga->id]);
        $unit = PollingUnit::factory()->create([
            'name' => 'Ajingi Primary School',
            'code' => 'BA-02-W1-PU1',
            'ward_id' => $ward->id,
        ]);

        return [$state, $lga, $ward, $unit];
    }

    private function agentAtPollingUnit(PollingUnit $unit): User
    {
        $ward = $unit->ward;
        $lga = $ward->lga;

        return User::factory()->create([
            'role' => UserRole::SuperAgent->value,
            'status' => 'active',
            'state_id' => $lga->state_id,
            'lga_id' => $lga->id,
            'ward_id' => $ward->id,
            'polling_unit_id' => $unit->id,
        ]);
    }

    private function wardAgentAt(Ward $ward): User
    {
        $lga = $ward->lga;

        return User::factory()->create([
            'role' => UserRole::SuperAgent->value,
            'status' => 'active',
            'state_id' => $lga->state_id,
            'lga_id' => $lga->id,
            'ward_id' => $ward->id,
        ]);
    }

    /** Balanced EC8 tally; creates a ballot candidate when the election has none. */
    private function tallyFor(Election $election, int $valid = 410): array
    {
        $candidate = \App\Models\ElectionCandidate::query()->where('election_id', $election->id)->first();
        if ($candidate === null) {
            $party = \App\Models\Party::factory()->create();
            $candidate = \App\Models\ElectionCandidate::factory()->create([
                'election_id' => $election->id,
                'party_id' => $party->id,
                'state_id' => $election->state_id,
            ]);
        }

        $rejected = 5;
        $spoiled = 10;

        return [
            'accredited_voters' => 520,
            'ballot_papers_issued' => $valid + $rejected + $spoiled + 375,
            'unused_ballot_papers' => 375,
            'spoiled_ballot_papers' => $spoiled,
            'rejected_votes' => $rejected,
            'total_valid_votes' => $valid,
            'candidate_votes' => [$candidate->party_id => $valid],
        ];
    }

    public function test_ec8a_page_prefills_and_locks_assigned_polling_unit(): void
    {
        [, , , $unit] = $this->geography();
        $agent = $this->agentAtPollingUnit($unit);
        $agent->forceFill(['role' => UserRole::Agent->value])->save();

        $this->actingAs($agent)->get('/admin/ec8a')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/ec8a')
                ->where('assignment.level', 'polling_unit')
                ->where('assignment.locked', true)
                ->where('assignment.state_name', 'Bauchi')
                ->where('assignment.lga_name', 'Bauchi')
                ->where('assignment.ward_name', 'Ajingi')
                ->where('assignment.polling_unit_id', $unit->id),
            );
    }

    public function test_ec8a_upload_rejects_unassigned_polling_unit_for_agent(): void
    {
        [, , , $unit] = $this->geography();
        $election = Election::factory()->create();
        $agent = $this->agentAtPollingUnit($unit);

        $otherState = State::factory()->create(['name' => 'Kano', 'code' => 'KN']);
        $otherLga = Lga::factory()->create(['state_id' => $otherState->id]);
        $otherWard = Ward::factory()->create(['lga_id' => $otherLga->id]);
        $otherUnit = PollingUnit::factory()->create(['ward_id' => $otherWard->id]);

        $this->actingAs($agent)->post('/admin/ec8a', [
            'election_id' => $election->id,
            'polling_unit_id' => $otherUnit->id,
            ...$this->tallyFor($election),
            'evidence_file' => UploadedFile::fake()->image('ec8a.jpg'),
        ])->assertSessionHasErrors('polling_unit_id');
    }

    public function test_ec8a_upload_rejects_disallowed_mime_type(): void
    {
        [, , , $unit] = $this->geography();
        $election = Election::factory()->create();
        $agent = $this->agentAtPollingUnit($unit);

        $this->actingAs($agent)->post('/admin/ec8a', [
            'election_id' => $election->id,
            'polling_unit_id' => $unit->id,
            'evidence_file' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
        ])->assertSessionHasErrors('evidence_file');
    }

    public function test_ec8b_requires_ward_to_belong_to_lga_and_reported_not_above_total(): void
    {
        [$state, $lga, $ward] = $this->geography();
        $election = Election::factory()->create();
        $agent = $this->agentAtPollingUnit(PollingUnit::factory()->create(['ward_id' => $ward->id]));

        $otherLga = Lga::factory()->create(['state_id' => $state->id]);

        $this->actingAs($agent)->post('/admin/ec8b', [
            'election_id' => $election->id,
            'lga_id' => $otherLga->id,
            'ward_id' => $ward->id,
            'total_polling_units' => 5,
            'polling_units_reported' => 5,
            ...$this->tallyFor($election),
            'evidence_file' => UploadedFile::fake()->image('ec8b.jpg'),
        ])->assertSessionHasErrors('ward_id');

        $this->actingAs($agent)->post('/admin/ec8b', [
            'election_id' => $election->id,
            'lga_id' => $lga->id,
            'ward_id' => $ward->id,
            'total_polling_units' => 2,
            'polling_units_reported' => 9,
            'evidence_file' => UploadedFile::fake()->image('ec8b.jpg'),
        ])->assertSessionHasErrors('polling_units_reported');
    }

    public function test_ec8b_persists_totals_notes_and_file_metadata(): void
    {
        [$state, $lga, $ward, $unit] = $this->geography();
        $election = Election::factory()->create();
        $agent = $this->wardAgentAt($ward);

        $response = $this->actingAs($agent)->post('/admin/ec8b', [
            'election_id' => $election->id,
            'lga_id' => $lga->id,
            'ward_id' => $ward->id,
            'total_polling_units' => 12,
            'polling_units_reported' => 10,
            'notes' => 'Two units unreachable.',
            ...$this->tallyFor($election),
            'evidence_file' => UploadedFile::fake()->image('ec8b.jpg'),
        ]);
        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        $this->assertDatabaseHas('collation_forms', [
            'election_id' => $election->id,
            'level' => 'ward',
            'ec8_type' => 'EC8B',
            'ward_id' => $ward->id,
            'total_units' => 12,
            'units_reported' => 10,
            'total_valid_votes' => 410,
            'ballot_papers_issued' => 800,
            'notes' => 'Two units unreachable.',
            'uploaded_by' => $agent->id,
        ]);
    }

    public function test_ec8c_and_ec8d_counts_cannot_exceed_totals(): void
    {
        [$state, $lga, $ward, $unit] = $this->geography();
        $election = Election::factory()->create();
        $agent = $this->agentAtPollingUnit($unit);

        $lgaAgent = User::factory()->create([
            'role' => UserRole::LgaAdmin->value,
            'status' => 'active',
            'state_id' => $state->id,
            'lga_id' => $lga->id,
        ]);

        $this->actingAs($lgaAgent)->post('/admin/ec8c', [
            'election_id' => $election->id,
            'lga_id' => $lga->id,
            'total_wards' => 1,
            'wards_reported' => 4,
            'evidence_file' => UploadedFile::fake()->image('ec8c.jpg'),
        ])->assertSessionHasErrors('wards_reported');

        $stateAgent = User::factory()->create([
            'role' => UserRole::StateAdmin->value,
            'status' => 'active',
            'state_id' => $state->id,
        ]);

        $this->actingAs($stateAgent)->post('/admin/ec8d', [
            'election_id' => $election->id,
            'state_id' => $state->id,
            'total_lgas' => 2,
            'lgas_reported' => 7,
            'evidence_file' => UploadedFile::fake()->image('ec8d.jpg'),
        ])->assertSessionHasErrors('lgas_reported');
    }

    public function test_parties_page_receives_filters_and_searches(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin->value, 'status' => 'active']);
        \App\Models\Party::factory()->create(['name' => 'Alpha Party', 'acronym' => 'ALP']);
        \App\Models\Party::factory()->create(['name' => 'Beta Party', 'acronym' => 'BTP']);

        $this->actingAs($superAdmin)->get('/admin/parties?search=alp')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/parties')
                ->where('filters.search', 'alp')
                ->has('parties.data', 1),
            );
    }
}
