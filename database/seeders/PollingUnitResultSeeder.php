<?php

namespace Database\Seeders;

use App\Enums\VerificationStatus;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\Party;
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

        // Replace any previously seeded rows for these units so a stale
        // distribution (e.g. first-candidate weighting) cannot linger.
        if ($pollingUnits->isNotEmpty()) {
            DB::table('polling_unit_results')
                ->where('election_id', $election->id)
                ->whereIn('polling_unit_id', $pollingUnits->pluck('id')->all())
                ->delete();
        }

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
                DB::table('polling_unit_results')->insert($records);
                $records = [];
            }
        }

        if (! empty($records)) {
            DB::table('polling_unit_results')->insert($records);
        }
    }

    private function distributeVotes(int $totalVotes, Collection $candidates): array
    {
        $partyIds = $candidates->pluck('party_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        $count = count($partyIds);

        if ($count === 0 || $totalVotes <= 0) {
            return [];
        }

        // APM always leads: award it a strict majority by stable party_id,
        // then split the remainder evenly. (The previous first-candidate
        // weighting handed the lead to whichever party was listed first.)
        $apmPartyId = Party::query()->where('acronym', 'APM')->value('id');
        $apmPartyId = $apmPartyId !== null ? (int) $apmPartyId : null;
        $apmEligible = $apmPartyId !== null && in_array($apmPartyId, $partyIds, true);

        $shares = array_fill_keys($partyIds, 0);
        $remaining = $totalVotes;

        if ($apmEligible) {
            $apmShare = max((int) floor($totalVotes * 0.55), intdiv($totalVotes, 2) + 1);
            $apmShare = min($totalVotes, $apmShare);
            $shares[$apmPartyId] = $apmShare;
            $remaining -= $apmShare;
        }

        $others = array_values(array_filter($partyIds, fn ($id) => $id !== $apmPartyId));
        $otherCount = count($others);

        if ($otherCount > 0) {
            $base = intdiv($remaining, $otherCount);
            $extra = $remaining - ($base * $otherCount);
            foreach ($others as $i => $partyId) {
                $shares[$partyId] = $base + ($i < $extra ? 1 : 0);
            }
        }

        return $shares;
    }
}
