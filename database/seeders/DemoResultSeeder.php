<?php

namespace Database\Seeders;

use App\Enums\ElectionType;
use App\Enums\SubmissionStatus;
use App\Enums\VerificationStatus;
use App\Models\DataSource;
use App\Models\Election;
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

        $presidential = Election::query()
            ->where('type', ElectionType::Presidential->value)
            ->whereDate('election_date', '2027-01-16')
            ->with(['candidates' => fn ($q) => $q->orderBy('id')])
            ->first();

        $governorships = Election::query()
            ->where('type', ElectionType::Governorship->value)
            ->whereYear('election_date', 2027)
            ->whereNotNull('state_id')
            ->with(['candidates' => fn ($q) => $q->orderBy('id'), 'state'])
            ->orderBy('state_id')
            ->get();

        if ($presidential === null || $presidential->candidates->isEmpty()) {
            throw new RuntimeException('Missing the 2027 presidential election or its candidates.');
        }

        if ($governorships->isEmpty()) {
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

        foreach (['LA', 'KN', 'RI', 'EN', 'KD', 'FC'] as $stateCode) {
            $state = \App\Models\State::query()->where('code', $stateCode)->first();
            if ($state === null) {
                continue;
            }
            $targets->push([
                'election' => $presidential,
                'state_id' => (int) $state->id,
            ]);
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

        $prpIndex = $candidates->search(fn ($c) => $c->party->acronym === 'PRP');

        $stateId = $stateIdOverride ?? $election->state_id;
        if ($stateId === null) {
            return [0, 0];
        }

        $submitted = 0;
        $results = 0;
        $now = now();

        PollingUnit::query()
            ->whereHas('ward.lga', fn ($q) => $q->where('state_id', $stateId))
            ->chunkById(self::CHUNK, function ($pus) use ($election, $candidates, $count, $prpIndex, $sourceId, $now, &$submitted, &$results): void {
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
                        'prpIndex' => $prpIndex,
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
                    $votes = $this->splitVotes($meta['valid'], $meta['count'], $meta['prpIndex']);

                    foreach ($meta['candidates'] as $candidateIndex => $candidate) {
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
    private function splitVotes(int $total, int $count, int|false $prpIndex): array
    {
        if ($count === 0) {
            return [];
        }

        $votes = array_fill(0, $count, 0);

        if ($prpIndex !== false) {
            $prpShare = (int) floor($total * 0.52);
            $votes[$prpIndex] = $prpShare;
            $remaining = $total - $prpShare;
        } else {
            $remaining = $total;
        }

        $others = $count - ($prpIndex !== false ? 1 : 0);
        if ($others > 0) {
            $base = (int) floor($remaining / $others);
            $extra = $remaining - ($base * $others);
            $j = 0;
            for ($i = 0; $i < $count; $i++) {
                if ($prpIndex !== false && $i === $prpIndex) {
                    continue;
                }
                $votes[$i] = $base + ($j < $extra ? 1 : 0);
                $j++;
            }
        }

        return $votes;
    }
}
