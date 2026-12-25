<?php

namespace Database\Seeders;

use App\Enums\ElectionType;
use App\Enums\SubmissionStatus;
use App\Enums\VerificationStatus;
use App\Models\DataSource;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\Party;
use App\Models\PollingUnit;
use App\Models\PollingUnitBox;
use App\Models\PollingUnitResult;
use App\Models\ResultSubmission;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoResultSeeder extends Seeder
{
    private const BOX_NUMBER = '01';
    private const CHUNK = 1000;

    public function run(): void
    {
        if (! filter_var(config('transparency.demo_mode'), FILTER_VALIDATE_BOOL)) {
            $this->command?->warn('Demo mode is disabled; demo results were not seeded.');
            return;
        }

        $sourceId = DataSource::query()->where('key', 'platform-demo-seed')->value('id');
        if ($sourceId === null) {
            throw new RuntimeException('Missing platform-demo-seed data source. Run DataSourceSeeder first.');
        }

        // Optional targeted re-seed: DEMO_SEED_SLUGS=slug1,slug2 limits this
        // run to those elections (used to repair individual elections
        // without re-seeding the whole country).
        $onlySlugs = array_values(array_filter(array_map('trim', explode(',', (string) env('DEMO_SEED_SLUGS', '')))));

        $presidential = Election::query()
            ->where('type', ElectionType::Presidential->value)
            ->whereDate('election_date', '2027-01-16')
            ->when($onlySlugs !== [] && ! in_array('2027-presidential-election', $onlySlugs, true), fn ($q) => $q->whereRaw('1 = 0'))
            ->with(['candidates' => fn ($q) => $q->orderBy('id')])
            ->first();

        $governorships = Election::query()
            ->where('type', ElectionType::Governorship->value)
            ->whereYear('election_date', 2027)
            ->whereNotNull('state_id')
            ->when($onlySlugs !== [], fn ($q) => $q->whereIn('slug', $onlySlugs))
            ->with(['candidates' => fn ($q) => $q->orderBy('id'), 'state'])
            ->orderBy('state_id')
            ->get();

        // Legislative races (senate / house / state assembly) are seeded the
        // same way as the presidential race: a 30-PU sample per state via
        // seedState(), so APC leads every seeded election type.
        $legislativeTypes = [ElectionType::Senatorial->value, ElectionType::HouseOfRepresentatives->value, ElectionType::StateAssembly->value];
        $legislatives = Election::query()
            ->whereIn('type', $legislativeTypes)
            ->whereYear('election_date', 2027)
            ->whereNotNull('state_id')
            ->when($onlySlugs !== [], fn ($q) => $q->whereIn('slug', $onlySlugs))
            ->with(['candidates' => fn ($q) => $q->orderBy('id'), 'state'])
            ->orderBy('state_id')
            ->get();

        if ($onlySlugs === [] || in_array('2027-presidential-election', $onlySlugs, true)) {
            if ($presidential === null || $presidential->candidates->isEmpty()) {
                throw new RuntimeException('Missing the 2027 presidential election or its candidates.');
            }
        }

        if ($governorships->isEmpty() && $legislatives->isEmpty() && $presidential === null) {
            throw new RuntimeException('Missing the 2027 governorship elections.');
        }

        PollingUnitBox::query()->where('is_demo', true)->delete();

        $targets = collect();

        foreach ($governorships as $election) {
            if ($election->state_id === null) {
                continue;
            }
            $targets->push([
                'election' => $election,
                'state_id' => (int) $election->state_id,
            ]);
        }

        foreach ($legislatives as $election) {
            if ($election->state_id === null) {
                continue;
            }
            $targets->push([
                'election' => $election,
                'state_id' => (int) $election->state_id,
            ]);
        }

        if ($presidential !== null) {
            foreach (\App\Models\State::query()->pluck('code') as $stateCode) {
                $state = \App\Models\State::query()->where('code', $stateCode)->first();
                if ($state === null) {
                    continue;
                }
                $targets->push([
                    'election' => $presidential,
                    'state_id' => (int) $state->id,
                ]);
            }
        }

        $submitted = 0;
        $results = 0;

        foreach ($targets->groupBy(fn (array $target) => $target['election']->id) as $group) {
            $election = $group->first()['election'];
            $this->command?->info(sprintf('Seeding demo results: %s', $election->name));

            DB::transaction(function () use ($election, $group, $sourceId, &$submitted, &$results): void {
                $this->clearDemoRows([$election->id]);

                foreach ($group as $target) {
                    [$s, $r] = $this->seedState($election, $target['state_id'], $sourceId);
                    $submitted += $s;
                    $results += $r;
                }
            });
        }

        $this->command?->info(sprintf(
            'Seeded demo uploads for %d submissions, %d result rows.',
            $submitted,
            $results,
        ));
    }

    private function seedState(Election $election, ?int $stateIdOverride, int $sourceId): array
    {
        $candidates = $election->candidates->values();
        $count = $candidates->count();
        if ($count === 0) {
            return [0, 0];
        }

        // Boost by stable party_id, never by acronym relation or position:
        // candidate re-imports can reorder candidates, which previously
        // handed the 52% majority share to whichever party sat at the
        // APM candidate's old index (PRP in the first governorship batch).
        $apmPartyId = Party::query()->where('acronym', 'APC')->value('id');
        $apmIndex = $apmPartyId !== null
            ? $candidates->search(fn ($c) => (int) $c->party_id === (int) $apmPartyId)
            : false;

        // Test-data only (demo_mode + is_demo): a few INEC ballots have no
        // APM candidate at all (e.g. Kebbi/Ogun governorships). Add a clearly
        // labelled demo APM contestant so pre-election verification can show
        // APM leading every seeded election. Remove all is_demo data before
        // the real election.
        if ($apmIndex === false && $apmPartyId !== null) {
            ElectionCandidate::query()->create([
                'election_id' => $election->id,
                'party_id' => $apmPartyId,
                'state_id' => $election->state_id,
                'name' => 'All Progressives Congress Candidate (Demo)',
                'slug' => 'apc-demo-candidate-'.$election->id,
                'is_demo' => true,
            ]);
            $candidates = $election->candidates()->orderBy('id')->get()->values();
            $count = $candidates->count();
            $apmIndex = $candidates->search(fn ($c) => (int) $c->party_id === (int) $apmPartyId);
        }

        if ($apmIndex === false) {
            throw new RuntimeException("Election {$election->id} has no APM candidate to seed as the leader.");
        }

        $stateId = $stateIdOverride ?? $election->state_id;
        if ($stateId === null) {
            return [0, 0];
        }

        $submitted = 0;
        $results = 0;
        $now = now();

        $puQuery = PollingUnit::query()
            ->whereHas('ward.lga', fn ($q) => $q->where('state_id', $stateId))
            // Never overwrite real (non-demo) results: only seed PUs that have
            // no result rows yet for this election.
            ->whereDoesntHave('results', fn ($q) => $q->where('election_id', $election->id));

        // Presidential and legislative demo results are sampled across every
        // state (30 units each) so the national chain completes quickly while
        // still showing APC leading from polling unit to national view.
        $electionType = $election->type instanceof \BackedEnum ? $election->type->value : $election->type;
        $sampledTypes = [ElectionType::Presidential->value, ElectionType::Senatorial->value, ElectionType::HouseOfRepresentatives->value, ElectionType::StateAssembly->value];
        if (in_array($electionType, $sampledTypes, true)) {
            $sampledIds = (clone $puQuery)->orderBy('id')->limit(30)->pluck('id');
            $puQuery->whereIn('id', $sampledIds);
        }

        $puQuery
                ->chunkById(self::CHUNK, function ($pus) use ($election, $candidates, $count, $apmIndex, $sourceId, $now, &$submitted, &$results): void {
                $submissionData = [];
                $submissionRefs = [];
                $puMeta = [];

                foreach ($pus as $pu) {
                    $registered = (int) ($pu->registered_voters ?? 500);
                    $accredited = max(10, (int) round($registered * 0.65));
                    $rejected = (int) floor($accredited * 0.02);
                    $valid = $accredited - $rejected;
                    $reportedAt = $now->copy()->subSeconds((($pu->id * 37) + ($election->id * 11)) % (86400 * 7) + 60);
                    $reference = 'DEMO-' . $election->id . '-' . $pu->id;

                    $submissionData[] = [
                        'reference' => $reference,
                        'election_id' => $election->id,
                        'polling_unit_id' => $pu->id,
                        'box_number' => self::BOX_NUMBER,
                        'status' => SubmissionStatus::Verified->value,
                        'device_id' => 'DEMO-' . $pu->code . '-01',
                        'registered_voters' => $registered,
                        'accredited_voters' => $accredited,
                        'ballot_papers_issued' => $accredited,
                        'unused_ballot_papers' => 0,
                        'spoiled_ballot_papers' => $rejected,
                        'total_used_ballot_papers' => $accredited,
                        'total_valid_votes' => $valid,
                        'rejected_votes' => $rejected,
                        'presiding_officer_name' => 'Demo Presiding Officer',
                        'result_announced_at' => $reportedAt,
                        'reported_at' => $reportedAt,
                        'notes' => 'Synthetic demonstration upload. Not an official INEC result.',
                        'data_source_id' => $sourceId,
                        'is_demo' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    $submissionRefs[$pu->id] = $reference;
                    $puMeta[$pu->id] = [
                        'election_id' => $election->id,
                        'polling_unit_id' => $pu->id,
                        'valid' => $valid,
                        'reportedAt' => $reportedAt,
                        'candidates' => $candidates,
                        'count' => $count,
                        'apmIndex' => $apmIndex,
                    ];
                }

                DB::table('result_submissions')->insert($submissionData);
                $submitted += count($submissionData);

                $submissionIds = DB::table('result_submissions')
                    ->whereIn('reference', array_values($submissionRefs))
                    ->pluck('id', 'reference')
                    ->all();

                $resultRows = [];
                foreach ($pus as $pu) {
                    $ref = $submissionRefs[$pu->id] ?? null;
                    $subId = $submissionIds[$ref] ?? null;
                    if ($subId === null) {
                        continue;
                    }

                    $meta = $puMeta[$pu->id];
                    $votes = $this->splitVotes($meta['valid'], $meta['count'], $meta['apmIndex']);

                    // One row per party: some legislative ballots list the same
                    // party twice (two candidates), and the unique constraint is
                    // per (election, polling unit, box, party).
                    $writtenParties = [];
                    foreach ($meta['candidates'] as $candidateIndex => $candidate) {
                        if (isset($writtenParties[$candidate->party_id])) {
                            continue;
                        }
                        $writtenParties[$candidate->party_id] = true;

                        $resultRows[] = [
                            'election_id' => $meta['election_id'],
                            'polling_unit_id' => $meta['polling_unit_id'],
                            'box_number' => self::BOX_NUMBER,
                            'party_id' => $candidate->party_id,
                            'election_candidate_id' => $candidate->id,
                            'submission_id' => $subId,
                            'votes' => $votes[$candidateIndex],
                            'agent_name' => 'Demo party agent',
                            'verification_status' => VerificationStatus::Verified->value,
                            'reported_at' => $meta['reportedAt'],
                            'data_source_id' => $sourceId,
                            'is_demo' => true,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];

                        if (count($resultRows) >= self::CHUNK) {
                            DB::table('polling_unit_results')->insert($resultRows);
                            $results += count($resultRows);
                            $resultRows = [];
                        }
                    }
                }

                if (count($resultRows) > 0) {
                    DB::table('polling_unit_results')->insert($resultRows);
                    $results += count($resultRows);
                }
            }, 'id');

        return [$submitted, $results];
    }

    private function clearDemoRows(array $electionIds): void
    {
        PollingUnitResult::query()
            ->whereIn('election_id', $electionIds)
            ->where('is_demo', true)
            ->delete();

        ResultSubmission::query()
            ->whereIn('election_id', $electionIds)
            ->where('is_demo', true)
            ->delete();
    }

    /**
     * @return array<int, int>
     */
    private function splitVotes(int $total, int $count, int|false $apmIndex): array
    {
        if ($count === 0) {
            return [];
        }

        if ($apmIndex === false) {
            throw new RuntimeException('Cannot seed demo results without a APM candidate to lead.');
        }

        $votes = array_fill(0, $count, 0);
        $apmShare = (int) floor($total * 0.52);
        $votes[$apmIndex] = $apmShare;
        $remaining = $total - $apmShare;

        $others = $count - 1;
        if ($others > 0) {
            $base = (int) floor($remaining / $others);
            $extra = $remaining - ($base * $others);
            $j = 0;
            for ($i = 0; $i < $count; $i++) {
                if ($apmIndex !== false && $i === $apmIndex) {
                    continue;
                }
                $votes[$i] = $base + ($j < $extra ? 1 : 0);
                $j++;
            }
        }

        return $votes;
    }
}
