<?php

namespace Tests\Feature;

use App\Enums\ElectionStatus;
use App\Enums\ElectionType;
use App\Enums\VerificationStatus;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\Lga;
use App\Models\Party;
use App\Models\PollingUnit;
use App\Models\PollingUnitResult;
use App\Models\State;
use App\Models\Ward;
use App\Modules\Results\Services\ResultAggregator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ResultAggregatorTest extends TestCase
{
    use RefreshDatabase;

    private function state(string $name, string $code): State
    {
        return State::factory()->create(['name' => $name, 'code' => $code]);
    }

    private function scope(State $state, string $suffix): array
    {
        $lga = Lga::factory()->create([
            'state_id' => $state->id,
            'name' => 'LGA '.$suffix,
            'code' => 'LGA-'.$suffix,
        ]);

        $ward = Ward::factory()->create([
            'lga_id' => $lga->id,
            'name' => 'Ward '.$suffix,
            'code' => 'WARD-'.$suffix,
        ]);

        $pollingUnit = PollingUnit::factory()->create([
            'ward_id' => $ward->id,
            'name' => 'PU '.$suffix,
            'code' => 'PU-'.$suffix,
            'registered_voters' => 100,
        ]);

        return [$lga, $ward, $pollingUnit];
    }

    private function election(State $state, array $candidateSpecs): array
    {
        $election = Election::factory()->create([
            'name' => $state->name.' Governorship Election',
            'slug' => 'test-governorship-'.strtolower($state->code),
            'type' => ElectionType::Governorship,
            'state_id' => $state->id,
            'status' => ElectionStatus::Archived,
            'is_demo' => false,
            'total_units' => 10,
            'registered_voters' => 1000,
            'valid_votes' => null,
        ]);

        $candidates = [];

        foreach ($candidateSpecs as [$acronym, $declaredVotes]) {
            $party = Party::factory()->create([
                'name' => 'Party '.$acronym,
                'acronym' => $acronym,
            ]);

            $candidates[] = ElectionCandidate::factory()->create([
                'election_id' => $election->id,
                'party_id' => $party->id,
                'state_id' => $state->id,
                'name' => $acronym.' Candidate',
                'slug' => strtolower($acronym).'-candidate',
                'declared_votes' => $declaredVotes,
                'is_demo' => false,
            ]);
        }

        return [$election, $candidates];
    }

    private function liveResult(
        Election $election,
        PollingUnit $pollingUnit,
        ElectionCandidate $candidate,
        int $votes,
        VerificationStatus $status,
    ): PollingUnitResult {
        return PollingUnitResult::factory()->create([
            'election_id' => $election->id,
            'polling_unit_id' => $pollingUnit->id,
            'party_id' => $candidate->party_id,
            'election_candidate_id' => $candidate->id,
            'votes' => $votes,
            'verification_status' => $status,
            'is_demo' => false,
        ]);
    }

    public function test_standings_aggregate_live_reports_and_exclude_rejected_votes(): void
    {
        $state = $this->state('Lagos', 'LA');
        [$election, $candidates] = $this->election($state, [['APC', 400], ['PDP', 300]]);
        [, , $firstUnit] = $this->scope($state, 'A');
        [, , $secondUnit] = $this->scope($state, 'B');

        $this->liveResult($election, $firstUnit, $candidates[0], 60, VerificationStatus::Pending);
        $this->liveResult($election, $firstUnit, $candidates[1], 40, VerificationStatus::Verified);
        $this->liveResult($election, $secondUnit, $candidates[0], 999, VerificationStatus::Rejected);

        $standing = app(ResultAggregator::class)->standings($election);

        $this->assertSame('live', $standing['basis']);
        $this->assertTrue($standing['has_live']);
        $this->assertSame(1, $standing['reported_units']);
        $this->assertSame(100, $standing['live_votes']);
        $this->assertSame(700, $standing['declared_votes']);
        $this->assertSame(60, $standing['pending_votes']);
        $this->assertSame(40, $standing['verified_votes']);
        $this->assertSame(0, $standing['flagged_votes']);
        $this->assertSame('APC Candidate', $standing['leader']['name']);
        $this->assertSame(60.0, $standing['leader']['share']);
        $this->assertSame(20, $standing['margin']);
    }

    public function test_scoped_standings_do_not_fabricate_declared_geographic_splits(): void
    {
        $state = $this->state('Lagos', 'LA');
        [$election] = $this->election($state, [['APC', 600], ['PDP', 400]]);

        $aggregator = app(ResultAggregator::class);

        $scoped = $aggregator->scopedStandings($election, ['state_id' => $state->id]);

        $this->assertSame('none', $scoped['basis']);
        $this->assertFalse($scoped['has_live']);
        $this->assertSame(0, $scoped['reported_units']);
        $this->assertSame(1000, $scoped['declared_votes']);
        $this->assertSame(0, $scoped['live_votes']);
        $this->assertNull($scoped['valid_votes']);
        $this->assertNull($scoped['leader']);
        $this->assertNull($scoped['margin']);

        foreach ($scoped['candidates'] as $candidate) {
            $this->assertNull($candidate['votes']);
            $this->assertNull($candidate['share']);
            $this->assertNull($candidate['position']);
        }

        $declared = $aggregator->standings($election);

        $this->assertSame('declared', $declared['basis']);
        $this->assertSame('APC Candidate', $declared['leader']['name']);
        $this->assertSame(60.0, $declared['leader']['share']);
        $this->assertSame(200, $declared['margin']);
    }

    public function test_lga_breakdown_is_scoped_to_the_election_state(): void
    {
        $home = $this->state('Lagos', 'LA');
        $foreign = $this->state('Abia', 'AB');

        [$election] = $this->election($home, [['APC', null]]);

        [$homeLga, , $homeUnit] = $this->scope($home, 'HOME');
        PollingUnit::factory()->create([
            'ward_id' => $homeUnit->ward_id,
            'name' => 'PU HOME 2',
            'code' => 'PU-HOME-2',
            'registered_voters' => 100,
        ]);
        [$foreignLga] = $this->scope($foreign, 'FOREIGN');

        $aggregator = app(ResultAggregator::class);

        $scoped = $aggregator->breakdown($election, 'lga', ['state_id' => $home->id]);

        $this->assertCount(1, $scoped['rows']);
        $this->assertSame($homeLga->name, $scoped['rows'][0]['name']);
        $this->assertSame(2, $scoped['rows'][0]['unit_count']);
        $this->assertSame(200, $scoped['rows'][0]['registered_voters']);
        $this->assertSame(2, $scoped['totals']['unit_count']);
        $this->assertSame(200, $scoped['totals']['registered_voters']);
        $this->assertNotContains($foreignLga->name, array_column($scoped['rows'], 'name'));

        $unscoped = $aggregator->breakdown($election, 'lga');

        $this->assertCount(2, $unscoped['rows']);
        $this->assertSame(3, $unscoped['totals']['unit_count']);
    }

    public function test_polling_unit_detail_reports_live_shares_and_keeps_rejected_rows_visible(): void
    {
        $state = $this->state('Lagos', 'LA');
        [$election, $candidates] = $this->election($state, [
            ['APC', null],
            ['PDP', null],
            ['LP', null],
            ['NNPP', null],
            ['SDP', null],
        ]);
        [, , $pollingUnit] = $this->scope($state, 'DETAIL');

        $this->liveResult($election, $pollingUnit, $candidates[0], 210, VerificationStatus::Pending);
        $this->liveResult($election, $pollingUnit, $candidates[1], 150, VerificationStatus::Pending);
        $this->liveResult($election, $pollingUnit, $candidates[2], 40, VerificationStatus::Verified);
        $this->liveResult($election, $pollingUnit, $candidates[3], 2, VerificationStatus::Flagged);
        $this->liveResult($election, $pollingUnit, $candidates[4], 99, VerificationStatus::Rejected);

        $detail = app(ResultAggregator::class)->pollingUnitDetail($election, $pollingUnit);

        $this->assertSame('live', $detail['basis']);
        $this->assertSame(1, $detail['reported_units']);
        $this->assertSame(402, $detail['live_votes']);
        $this->assertSame(402, $detail['votes']);
        $this->assertSame(99, $detail['rejected_votes']);
        $this->assertSame(360, $detail['pending_votes']);
        $this->assertSame(40, $detail['verified_votes']);
        $this->assertSame(2, $detail['flagged_votes']);

        $byName = collect($detail['candidates'])->keyBy('name');

        $this->assertSame(52.24, $byName['APC Candidate']['share']);
        $this->assertSame(37.31, $byName['PDP Candidate']['share']);
        $this->assertSame(9.95, $byName['LP Candidate']['share']);
        $this->assertSame(0.5, $byName['NNPP Candidate']['share']);
        $this->assertSame(0.0, $byName['SDP Candidate']['share']);
        $this->assertSame(210, $detail['candidates'][0]['live_votes']);

        $this->assertCount(5, $detail['results']);
        $rejected = collect($detail['results'])->firstWhere('candidate_id', $candidates[4]->id);
        $this->assertTrue($rejected['is_rejected']);
    }

    public function test_election_page_leader_share_falls_back_to_declared_candidate_totals(): void
    {
        $state = $this->state('Lagos', 'LA');
        [$election] = $this->election($state, [['APC', 600], ['PDP', 400]]);

        $this->get(route('elections.show', $election))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('elections/show')
                ->where('election.leader.name', 'APC Candidate')
                ->where('election.leader.votes', 600)
                ->where('election.leader.share', 60)
                ->where('election.margin', 200));
    }
}
