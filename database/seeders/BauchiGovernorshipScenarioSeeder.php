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
use App\Models\PollingUnitResult;
use App\Models\ResultSubmission;
use App\Models\State;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class BauchiGovernorshipScenarioSeeder extends Seeder
{
    private const STATE_CODE = 'BA';

    private const ELECTION_SLUG = '2027-bauchi-governorship-election';

    private const BOX_NUMBER = '01';

    private const CHUNK = 1000;

    private const APM_ACRONYM = 'APC';

    public function run(): void
    {
        $state = State::query()->where('code', self::STATE_CODE)->first();

        if ($state === null) {
            throw new RuntimeException('Missing Bauchi State. Import the reference geography first.');
        }

        $election = Election::query()
            ->where('slug', self::ELECTION_SLUG)
            ->where('state_id', $state->id)
            ->where('type', ElectionType::Governorship->value)
            ->first();

        if ($election === null) {
            throw new RuntimeException('Missing the 2027 Bauchi governorship election.');
        }

        $sourceId = DataSource::query()->where('key', 'platform-demo-seed')->value('id');

        if ($sourceId === null) {
            throw new RuntimeException('Missing platform-demo-seed data source. Run DataSourceSeeder first.');
        }

        $candidates = $election->candidates()
            ->with('party')
            ->orderBy('id')
            ->get();

        if ($candidates->count() < 2) {
            throw new RuntimeException('The Bauchi governorship election needs at least two candidates.');
        }

        // Boost by stable party_id, not by acronym relation or position,
        // so candidate re-ordering can never hand the majority to another party.
        $apmPartyId = Party::query()->where('acronym', self::APM_ACRONYM)->value('id');
        $apmIndex = $apmPartyId !== null
            ? $candidates->search(fn ($candidate) => (int) $candidate->party_id === (int) $apmPartyId)
            : false;

        if ($apmIndex === false) {
            throw new RuntimeException('The Bauchi governorship election has no APM candidate.');
        }

        $units = PollingUnit::query()
            ->inState($state->id)
            ->where('registered_voters', '>', 0)
            ->orderBy('id')
            ->get();

        if ($units->isEmpty()) {
            throw new RuntimeException('Bauchi has no polling units to seed.');
        }

        // Polling units that have already sent a real box-01 result keep that
        // real submission; demo rows must not duplicate or overwrite them.
        $realSendingUnitIds = PollingUnitResult::query()
            ->where('election_id', $election->id)
            ->where('box_number', self::BOX_NUMBER)
            ->where('is_demo', false)
            ->pluck('polling_unit_id')
            ->all();

        if ($realSendingUnitIds !== []) {
            $units = $units
                ->reject(fn (PollingUnit $unit): bool => in_array($unit->id, $realSendingUnitIds, true))
                ->values();
        }

        if ($units->isEmpty()) {
            $this->command?->warn('Bauchi scenario not seeded: every polling unit already has a real box-01 result.');

            return;
        }

        $alreadySeeded = ResultSubmission::query()
            ->where('election_id', $election->id)
            ->where('is_demo', true)
            ->where('reference', 'like', 'DEMO-BAUCHI-'.$election->id.'-%')
            ->count();

        if ($alreadySeeded === $units->count()) {
            $this->command?->info(sprintf(
                'Bauchi scenario already seeded for %d eligible polling units; skipping.',
                $units->count(),
            ));

            return;
        }

            DB::transaction(function () use ($election, $units, $candidates, $apmIndex, $sourceId): void {
            $this->clearDemoRows($election->id);

            [$submitted, $results] = $this->seedUnits(
                $election,
                $units,
                $candidates->values(),
                $apmIndex,
                $sourceId,
            );

            $this->command?->info(sprintf(
                'Seeded Bauchi scenario: %d submissions and %d result rows across %d of %d polling units.',
                $submitted,
                $results,
                $units->count(),
                (int) ($election->total_units ?? 0),
            ));
        });
    }

    /**
     * @param  Collection<int, PollingUnit>  $units
     * @param  Collection<int, ElectionCandidate>  $candidates
     * @return array{0: int, 1: int}
     */
    private function seedUnits(
        Election $election,
        $units,
        $candidates,
        int $apmIndex,
        int $sourceId,
    ): array {
        $now = now();
        $candidateCount = $candidates->count();
        $submissionRows = [];
        $metaByReference = [];

        foreach ($units as $index => $unit) {
            [$submissionStatus, $verificationStatus] = $this->statusesFor($index);
            $registered = (int) $unit->registered_voters;
            $accredited = min($registered, (int) round($registered * 0.65));
            $rejected = (int) floor($accredited * 0.02);
            $valid = $accredited - $rejected;
            $reportedAt = $now->copy()->subMinutes(15 + (($index * 37) % 720));
            $reference = sprintf('DEMO-BAUCHI-%d-%d', $election->id, $unit->id);

            $submissionRows[] = [
                'reference' => $reference,
                'election_id' => $election->id,
                'polling_unit_id' => $unit->id,
                'box_number' => self::BOX_NUMBER,
                'submitted_by' => null,
                'status' => $submissionStatus->value,
                'gps_latitude' => $unit->latitude,
                'gps_longitude' => $unit->longitude,
                'device_id' => 'SCENARIO-'.$unit->code.'-01',
                'registered_voters' => $registered,
                'accredited_voters' => $accredited,
                'ballot_papers_issued' => $accredited,
                'unused_ballot_papers' => 0,
                'spoiled_ballot_papers' => $rejected,
                'total_used_ballot_papers' => $accredited,
                'total_valid_votes' => $valid,
                'rejected_votes' => $rejected,
                'presiding_officer_name' => 'Scenario Presiding Officer',
                'result_announced_at' => $reportedAt->copy()->subMinutes(8),
                'notes' => 'Synthetic demonstration upload for the Bauchi governorship scenario. Not an official INEC result.',
                'reported_at' => $reportedAt,
                'data_source_id' => $sourceId,
                'is_demo' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $metaByReference[$reference] = [
                'polling_unit_id' => $unit->id,
                'valid' => $valid,
                'reported_at' => $reportedAt,
                'verification_status' => $verificationStatus,
                'index' => $index,
            ];
        }

        foreach (array_chunk($submissionRows, self::CHUNK) as $chunk) {
            DB::table('result_submissions')->insert($chunk);
        }

        $submissionIds = DB::table('result_submissions')
            ->whereIn('reference', array_keys($metaByReference))
            ->pluck('id', 'reference')
            ->all();

        $resultRows = [];
        $results = 0;

        foreach ($metaByReference as $reference => $meta) {
            $submissionId = $submissionIds[$reference] ?? null;

            if ($submissionId === null) {
                continue;
            }

            $votes = $this->splitVotes(
                $meta['valid'],
                $candidateCount,
                $apmIndex,
                50 + ($meta['index'] % 5),
            );

            foreach ($candidates as $candidateIndex => $candidate) {
                $resultRows[] = [
                    'election_id' => $election->id,
                    'polling_unit_id' => $meta['polling_unit_id'],
                    'box_number' => self::BOX_NUMBER,
                    'party_id' => $candidate->party_id,
                    'election_candidate_id' => $candidate->id,
                    'submission_id' => $submissionId,
                    'votes' => $votes[$candidateIndex],
                    'agent_name' => 'Scenario party agent',
                    'verification_status' => $meta['verification_status']->value,
                    'reported_at' => $meta['reported_at'],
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

        return [count($submissionRows), $results];
    }

    /**
     * @return array{0: SubmissionStatus, 1: VerificationStatus}
     */
    private function statusesFor(int $index): array
    {
        $slot = $index % 20;

        return match (true) {
            $slot < 14 => [SubmissionStatus::Verified, VerificationStatus::Verified],
            $slot < 17 => [SubmissionStatus::UnderReview, VerificationStatus::Pending],
            $slot < 19 => [SubmissionStatus::Pending, VerificationStatus::Pending],
            default => [SubmissionStatus::UnderReview, VerificationStatus::Flagged],
        };
    }

    private function clearDemoRows(int $electionId): void
    {
        PollingUnitResult::query()
            ->where('election_id', $electionId)
            ->where('is_demo', true)
            ->delete();

        ResultSubmission::query()
            ->where('election_id', $electionId)
            ->where('is_demo', true)
            ->delete();
    }

    /**
     * @return array<int, int>
     */
    private function splitVotes(int $total, int $count, int $apmIndex, int $apmPercent): array
    {
        if ($count === 0) {
            return [];
        }

        $votes = array_fill(0, $count, 0);
        $apmShare = (int) floor($total * $apmPercent / 100);

        if ($total > 0) {
            // Guarantee a strict APM majority even in very small polling units.
            $apmShare = max($apmShare, intdiv($total, 2) + 1);
        }

        $apmShare = min($total, $apmShare);
        $votes[$apmIndex] = $apmShare;
        $remaining = $total - $apmShare;

        $others = $count - 1;
        if ($others > 0) {
            $base = (int) floor($remaining / $others);
            $extra = $remaining - ($base * $others);
            $offset = 0;

            for ($i = 0; $i < $count; $i++) {
                if ($i === $apmIndex) {
                    continue;
                }

                $votes[$i] = $base + ($offset < $extra ? 1 : 0);
                $offset++;
            }
        }

        return $votes;
    }
}
