<?php

namespace Database\Seeders;

use App\Enums\VerificationStatus;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\PollingUnit;
use App\Models\State;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PollingUnitResultSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedResultsForStateElection('EK', '2026-ekiti-governorship-election');
        $this->seedResultsForStateElection('OS', '2026-osun-governorship-election');
    }

    private function seedResultsForStateElection(string $stateCode, string $electionSlug): void
    {
        $election = Election::query()->where('slug', $electionSlug)->firstOrFail();
        $state = State::query()->where('code', $stateCode)->firstOrCreate(
            ['code' => $stateCode],
            ['name' => $stateCode, 'capital' => $stateCode, 'geopolitical_zone' => 'Unknown'],
        );

        $candidates = ElectionCandidate::query()
            ->where('election_id', $election->id)
            ->where(function ($q) use ($state) {
                $q->whereNull('state_id')->orWhere('state_id', $state->id);
            })
            ->with('party')
            ->get();

        if ($candidates->isEmpty()) {
            return;
        }

        $pollingUnits = PollingUnit::query()
            ->whereHas('ward.lga', function ($q) use ($state) {
                $q->where('state_id', $state->id);
            })
            ->get();

        $now = now()->toDateTimeString();
        $records = [];

        foreach ($pollingUnits as $pollingUnit) {
            $totalVoters = $pollingUnit->registered_voters ?? 500;
            $turnout = rand(55, 85) / 100;
            $validVotes = (int) round($totalVoters * $turnout * 0.97);

            $partyVotes = $this->distributeVotes($validVotes, $candidates);

            foreach ($partyVotes as $partyId => $votes) {
                $records[] = [
                    'election_id' => $election->id,
                    'polling_unit_id' => $pollingUnit->id,
                    'party_id' => $partyId,
                    'votes' => $votes,
                    'verification_status' => VerificationStatus::Verified->value,
                    'reported_at' => $now,
                    'is_demo' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            // Insert in chunks of 500
            if (count($records) >= 500) {
                DB::table('polling_unit_results')->insertOrIgnore($records);
                $records = [];
            }
        }

        if (! empty($records)) {
            DB::table('polling_unit_results')->insertOrIgnore($records);
        }
    }

    private function distributeVotes(int $totalVotes, Collection $candidates): array
    {
        $shares = [];
        $candidateArray = $candidates->toArray();
        $count = count($candidateArray);

        // Weighted distribution: first candidate gets most, then decreasing
        $weights = [40, 30, 20, 10];
        $totalWeight = array_sum(array_slice($weights, 0, $count));
        $remaining = $totalVotes;

        for ($i = 0; $i < $count; $i++) {
            $weight = $weights[$i] ?? 5;
            $share = (int) round($totalVotes * ($weight / $totalWeight));
            if ($i === $count - 1) {
                $share = $remaining;
            }
            $shares[$candidateArray[$i]['party_id']] = max(0, $share);
            $remaining -= $share;
        }

        return $shares;
    }
}
