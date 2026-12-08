<?php

namespace App\Console\Commands;

use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\PollingUnitResult;
use Illuminate\Console\Command;

class BackfillResultCandidateIds extends Command
{
    protected $signature = 'results:backfill-candidate-ids {--chunk=500}';

    protected $description = 'Attach existing polling-unit result rows to their election candidate records';

    public function handle(): int
    {
        $chunk = max(50, (int) $this->option('chunk'));
        $updated = 0;

        PollingUnitResult::query()
            ->whereNull('election_candidate_id')
            ->select(['id', 'election_id', 'party_id'])
            ->chunkById($chunk, function ($results) use (&$updated): void {
                $electionStates = Election::query()
                    ->whereIn('id', $results->pluck('election_id')->unique()->all())
                    ->pluck('state_id', 'id');

                $candidates = ElectionCandidate::query()
                    ->whereIn('election_id', $results->pluck('election_id')->unique()->all())
                    ->get(['id', 'election_id', 'party_id', 'state_id'])
                    ->keyBy(fn (ElectionCandidate $candidate) => $candidate->election_id.':'.$candidate->party_id);

                foreach ($results as $result) {
                    $candidate = $candidates->get($result->election_id.':'.$result->party_id);

                    if (! $candidate) {
                        continue;
                    }

                    $electionState = $electionStates->get($result->election_id);

                    if ($electionState !== null && $candidate->state_id !== null && (int) $candidate->state_id !== (int) $electionState) {
                        continue;
                    }

                    $result->forceFill(['election_candidate_id' => $candidate->id])->saveQuietly();
                    $updated++;
                }
            });

        $this->info("Attached {$updated} polling-unit result rows to election candidates.");

        return self::SUCCESS;
    }
}
