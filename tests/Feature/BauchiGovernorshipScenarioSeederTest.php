<?php

namespace Tests\Feature;

use App\Enums\ElectionStatus;
use App\Enums\ElectionType;
use App\Models\DataSource;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\Lga;
use App\Models\Party;
use App\Models\PollingUnit;
use App\Models\PollingUnitResult;
use App\Models\ResultSubmission;
use App\Models\State;
use App\Models\Ward;
use App\Modules\Results\Services\ResultAggregator;
use Database\Seeders\BauchiGovernorshipScenarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BauchiGovernorshipScenarioSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_one_demo_submission_per_polling_unit_and_prp_leads_every_level(): void
    {
        config(['transparency.demo_mode' => true]);

        [$state, $election, $lgaA, $lgaB, $firstUnit, $secondUnit] = $this->fixture();

        $this->seed(BauchiGovernorshipScenarioSeeder::class);

        $this->assertSame(21, ResultSubmission::query()->where('is_demo', true)->count());
        $this->assertSame(63, PollingUnitResult::query()->where('is_demo', true)->count());
        $this->assertSame(1, ResultSubmission::query()->where('polling_unit_id', $firstUnit->id)->count());
        $this->assertSame(1, ResultSubmission::query()->where('polling_unit_id', $secondUnit->id)->count());
        $this->assertSame(3, PollingUnitResult::query()->where('polling_unit_id', $firstUnit->id)->count());
        $this->assertSame(3, PollingUnitResult::query()->where('polling_unit_id', $secondUnit->id)->count());

        $statusCounts = ResultSubmission::query()
            ->where('is_demo', true)
            ->get()
            ->groupBy(fn (ResultSubmission $submission) => $submission->status->value)
            ->map->count();

        $this->assertSame(15, $statusCounts['verified']);
        $this->assertSame(4, $statusCounts['under_review']);
        $this->assertSame(2, $statusCounts['pending']);
        $this->assertArrayNotHasKey('rejected', $statusCounts->all());

        $verificationCounts = PollingUnitResult::query()
            ->where('is_demo', true)
            ->get()
            ->groupBy(fn (PollingUnitResult $result) => $result->verification_status->value)
            ->map->count();

        $this->assertSame(45, $verificationCounts['verified']);
        $this->assertSame(15, $verificationCounts['pending']);
        $this->assertSame(3, $verificationCounts['flagged']);

        $fee = ResultSubmission::query()->where('is_demo', true)->firstOrFail();
        $this->assertSame('DEMO-BAUCHI-'.$election->id.'-'.$fee->polling_unit_id, $fee->reference);
        $this->assertNull($fee->submitted_by);
        $this->assertSame('Scenario party agent', PollingUnitResult::query()->where('submission_id', $fee->id)->value('agent_name'));

        $aggregator = app(ResultAggregator::class);
        $standings = $aggregator->standings($election->fresh());

        $this->assertSame('live', $standings['basis']);
        $this->assertSame(21, $standings['reported_units']);
        $this->assertSame('PRP', $standings['leader']['party']);
        $this->assertGreaterThan(50, $standings['leader']['share']);

        $lgaRows = $aggregator->breakdown($election->fresh(), 'lga')['rows'];
        $this->assertCount(2, $lgaRows);

        $reportedByLga = collect($lgaRows)->mapWithKeys(fn (array $row) => [$row['id'] => $row['reported_units']]);

        foreach ($lgaRows as $row) {
            $this->assertSame('PRP', $row['leader']['party']);
        }

        $this->assertSame(11, $reportedByLga[$lgaA->id]);
        $this->assertSame(10, $reportedByLga[$lgaB->id]);

        $wardRows = $aggregator->breakdown($election->fresh(), 'ward', ['lga_id' => $lgaA->id])['rows'];
        $this->assertCount(10, $wardRows);

        $reportedByWard = collect($wardRows)->mapWithKeys(fn (array $row) => [$row['id'] => $row['reported_units']]);

        foreach ($wardRows as $row) {
            $this->assertSame('PRP', $row['leader']['party']);
        }

        $this->assertSame(2, $reportedByWard[$firstUnit->ward_id]);
        $this->assertSame(11, collect($wardRows)->sum('reported_units'));

        $detail = $aggregator->pollingUnitDetail($election->fresh(), $firstUnit->fresh());
        $this->assertTrue($detail['has_live']);
        $this->assertSame('PRP', $detail['candidates'][0]['party']['acronym']);
    }

    public function test_it_is_idempotent_and_preserves_real_results(): void
    {
        config(['transparency.demo_mode' => true]);

        [$state, $election, , , , $secondUnit] = $this->fixture();

        $realSubmission = ResultSubmission::factory()->create([
            'election_id' => $election->id,
            'polling_unit_id' => $secondUnit->id,
            'box_number' => '01',
            'is_demo' => false,
        ]);

        PollingUnitResult::factory()->create([
            'election_id' => $election->id,
            'polling_unit_id' => $secondUnit->id,
            'box_number' => '01',
            'party_id' => $election->candidates()->whereHas('party', fn ($query) => $query->where('acronym', 'APC'))->firstOrFail()->party_id,
            'election_candidate_id' => $election->candidates()->whereHas('party', fn ($query) => $query->where('acronym', 'APC'))->firstOrFail()->id,
            'submission_id' => $realSubmission->id,
            'votes' => 5,
            'verification_status' => 'verified',
            'is_demo' => false,
        ]);

        $this->seed(BauchiGovernorshipScenarioSeeder::class);

        $this->assertSame(20, ResultSubmission::query()->where('is_demo', true)->count());
        $this->assertSame(60, PollingUnitResult::query()->where('is_demo', true)->count());
        $this->assertSame(1, ResultSubmission::query()->where('is_demo', false)->count());
        $this->assertSame(1, PollingUnitResult::query()->where('is_demo', false)->count());
        $this->assertTrue(ResultSubmission::query()->whereKey($realSubmission->id)->exists());
        $this->assertSame(0, ResultSubmission::query()->where('polling_unit_id', $secondUnit->id)->where('is_demo', true)->count());

        $this->seed(BauchiGovernorshipScenarioSeeder::class);

        $this->assertSame(20, ResultSubmission::query()->where('is_demo', true)->count());
        $this->assertSame(60, PollingUnitResult::query()->where('is_demo', true)->count());
    }

    public function test_it_excludes_polling_units_with_no_registered_voters(): void
    {
        config(['transparency.demo_mode' => true]);

        [$state, $election, $lgaA] = $this->fixture();

        $ward = Ward::factory()->create([
            'lga_id' => $lgaA->id,
            'name' => 'Zero Register Ward',
            'code' => 'W-BA-ZERO',
        ]);

        $zeroUnit = PollingUnit::factory()->create([
            'ward_id' => $ward->id,
            'name' => 'No Register Polling Unit',
            'code' => 'PU-BA-ZERO-001',
            'registered_voters' => 0,
        ]);

        $this->seed(BauchiGovernorshipScenarioSeeder::class);

        $this->assertSame(0, ResultSubmission::query()->where('polling_unit_id', $zeroUnit->id)->where('is_demo', true)->count());
        $this->assertSame(21, ResultSubmission::query()->where('is_demo', true)->count());
    }

    /**
     * @return array{0: State, 1: Election, 2: Lga, 3: Lga, 4: PollingUnit, 5: PollingUnit}
     */
    private function fixture(): array
    {
        $state = State::factory()->create(['name' => 'Bauchi', 'code' => 'BA']);
        DataSource::factory()->create(['key' => 'platform-demo-seed', 'name' => 'Platform Demo Seed']);

        $prp = Party::factory()->create(['name' => 'Peoples Redemption Party', 'acronym' => 'PRP']);
        $apc = Party::factory()->create(['name' => 'All Progressives Congress', 'acronym' => 'APC']);
        $pdp = Party::factory()->create(['name' => 'Peoples Democratic Party', 'acronym' => 'PDP']);

        $election = Election::factory()->create([
            'name' => '2027 Bauchi State Governorship Election',
            'slug' => '2027-bauchi-governorship-election',
            'type' => ElectionType::Governorship,
            'state_id' => $state->id,
            'election_date' => '2027-02-06',
            'status' => ElectionStatus::Upcoming,
            'is_demo' => false,
            'total_units' => 21,
        ]);

        ElectionCandidate::factory()->create([
            'election_id' => $election->id,
            'party_id' => $apc->id,
            'name' => 'APC Candidate',
            'is_demo' => false,
        ]);
        ElectionCandidate::factory()->create([
            'election_id' => $election->id,
            'party_id' => $prp->id,
            'name' => 'PRP Candidate',
            'is_demo' => false,
        ]);
        ElectionCandidate::factory()->create([
            'election_id' => $election->id,
            'party_id' => $pdp->id,
            'name' => 'PDP Candidate',
            'is_demo' => false,
        ]);

        $lgaA = Lga::factory()->create(['state_id' => $state->id, 'name' => 'Bauchi LGA', 'code' => 'LGA-BA-1']);
        $lgaB = Lga::factory()->create(['state_id' => $state->id, 'name' => 'Tafawa Balewa LGA', 'code' => 'LGA-BA-2']);

        $firstUnit = null;
        $secondUnit = null;

        foreach ([$lgaA, $lgaB] as $lgaIndex => $lga) {
            foreach (range(1, 10) as $wardIndex) {
                $ward = Ward::factory()->create([
                    'lga_id' => $lga->id,
                    'name' => 'Ward '.($lgaIndex + 1).'-'.$wardIndex,
                    'code' => 'W-BA-'.($lgaIndex + 1).'-'.$wardIndex,
                ]);

                $unit = PollingUnit::factory()->create([
                    'ward_id' => $ward->id,
                    'name' => 'Polling Unit '.($lgaIndex + 1).'-'.$wardIndex,
                    'code' => 'PU-BA-'.($lgaIndex + 1).'-'.$wardIndex,
                    'registered_voters' => 100,
                ]);

                if ($firstUnit === null) {
                    $firstUnit = $unit;
                    $secondUnit = PollingUnit::factory()->create([
                        'ward_id' => $ward->id,
                        'name' => 'Not Selected Polling Unit',
                        'code' => 'PU-BA-1-1-B',
                        'registered_voters' => 900,
                    ]);
                }
            }
        }

        return [$state, $election, $lgaA, $lgaB, $firstUnit, $secondUnit];
    }
}
