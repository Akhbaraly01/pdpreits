<?php

namespace Database\Seeders;

use App\Enums\ElectionType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\CollationForm;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\Lga;
use App\Models\Party;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Builds a coherent, APM-leading EC8A -> EC8E collation chain for the
 * Presidential election and each state's governorship election. Every
 * summary is the exact sum of its children, so the hierarchy can be
 * drilled top-down or reconciled bottom-up.
 *
 * Idempotent: demo forms for the target elections are replaced on every run.
 */
class ApmCollationSeeder extends Seeder
{
    private const CHUNK = 5000;

    private const PNG_1X1 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    public function run(): void
    {
        if (! config('transparency.demo_mode')) {
            $this->command?->warn('Demo mode is off; skipping ApmCollationSeeder.');

            return;
        }

        $states = State::query()->orderBy('name')->get();

        if ($states->isEmpty()) {
            throw new RuntimeException('No states found in the database. Import the reference geography first.');
        }

        $nationalUploader = User::query()->where('email', 'admin@transparency.local')->first();

        if ($nationalUploader === null) {
            throw new RuntimeException('Run UserSeeder before ApmCollationSeeder.');
        }

        $officers = $this->seedOfficers($states);

        $wards = Ward::query()
            ->whereHas('lga', fn ($q) => $q->whereIn('state_id', $states->pluck('id')))
            ->get(['id', 'lga_id', 'name', 'code'])
            ->keyBy('id');

        $lgas = Lga::query()
            ->whereIn('state_id', $states->pluck('id'))
            ->get(['id', 'state_id', 'name', 'code'])
            ->keyBy('id');

        // Sample a bounded number of polling units per state so the seeder
        // completes quickly while still exercising the full PU -> state -> national
        // rollup chain for every state.
        $samplePerState = 30;
        $unitIdsByState = [];
        foreach ($states as $state) {
            $stateWardIds = $wards
                ->filter(fn (Ward $w) => $lgas->get($w->lga_id)?->state_id === $state->id)
                ->keys()
                ->all();
            if ($stateWardIds === []) {
                continue;
            }
            $sampled = PollingUnit::query()
                ->whereIn('ward_id', $stateWardIds)
                ->orderByRaw('RANDOM()')
                ->limit($samplePerState)
                ->get(['id', 'ward_id', 'name', 'code', 'registered_voters'])
                ->keyBy('id');
            foreach ($sampled->keys() as $uid) {
                $unitIdsByState[$state->id][] = $uid;
            }
        }

        $units = PollingUnit::query()
            ->whereIn('id', array_unique(array_merge(...array_values($unitIdsByState))))
            ->get(['id', 'ward_id', 'name', 'code', 'registered_voters'])
            ->keyBy('id');

        if ($units->isEmpty()) {
            throw new RuntimeException('No polling units found in any state.');
        }

        $presidential = Election::query()
            ->where('type', ElectionType::Presidential->value)
            ->orderByDesc('election_date')
            ->first();

        $stateElections = [];
        foreach ($states as $state) {
            $election = Election::query()
                ->where('state_id', $state->id)
                ->where('type', ElectionType::Governorship->value)
                ->orderByDesc('election_date')
                ->first();

            if ($election === null) {
                $this->command?->warn("No governorship election for {$state->name}; skipping its state chain.");

                continue;
            }

            $stateElections[$state->id] = $election;
        }

        $electionIds = collect([$presidential?->id])
            ->merge(collect($stateElections)->pluck('id'))
            ->filter()
            ->unique()
            ->values();

        if ($electionIds->isEmpty()) {
            throw new RuntimeException('No presidential or demo-state governorship election exists to collate.');
        }

        CollationForm::query()
            ->whereIn('election_id', $electionIds->all())
            ->where('is_demo', true)
            ->delete();

        // Presidential: national chain built from sampled units across all states.
        if ($presidential !== null) {
            $presUnits = new \Illuminate\Database\Eloquent\Collection();
            foreach ($units as $unit) {
                $presUnits->push($unit);
            }
            $this->seedElection($presidential, $presUnits, $wards, $lgas, $officers, $nationalUploader, true);
        }

        // Each state governorship: chain built from that state's sampled units only.
        foreach ($stateElections as $stateId => $election) {
            $stateUnitIds = $unitIdsByState[$stateId] ?? [];
            $stateUnits = new \Illuminate\Database\Eloquent\Collection();
            foreach ($stateUnitIds as $uid) {
                if ($units->has($uid)) {
                    $stateUnits->push($units->get($uid));
                }
            }
            $this->seedElection($election, $stateUnits, $wards, $lgas, $officers, $nationalUploader, false);
        }
    }

    /**
     * @param  Collection<int, State>  $states
     * @return array<int, User>
     */
    private function seedOfficers(Collection $states): array
    {
        $officers = [];

        foreach ($states as $index => $state) {
            $slug = Str::slug($state->name);
            $lga = Lga::query()->where('state_id', $state->id)->orderBy('id')->first();
            $ward = $lga !== null ? Ward::query()->where('lga_id', $lga->id)->orderBy('id')->first() : null;
            $unit = $ward !== null ? PollingUnit::query()->where('ward_id', $ward->id)->orderBy('id')->first() : null;
            $phone = 8031000000 + ($index * 10);

            $officers[$state->id] = $this->officer(
                "{$slug}.state@nigeriansvote.test",
                "{$state->name} State Returning Officer",
                UserRole::StateAdmin,
                $phone,
                $state->id,
            );

            $this->officer("{$slug}.lga@nigeriansvote.test", "{$state->name} LGA Collation Officer", UserRole::LgaAdmin, $phone + 1, $state->id, $lga?->id);
            $this->officer("{$slug}.ward@nigeriansvote.test", "{$state->name} Ward Super Agent", UserRole::SuperAgent, $phone + 2, $state->id, $lga?->id, $ward?->id);
            $this->officer("{$slug}.pu@nigeriansvote.test", "{$state->name} Polling Unit Agent", UserRole::Agent, $phone + 3, $state->id, $lga?->id, $ward?->id, $unit?->id);
        }

        return $officers;
    }

    private function officer(
        string $email,
        string $name,
        UserRole $role,
        int $phone,
        ?int $stateId,
        ?int $lgaId = null,
        ?int $wardId = null,
        ?int $pollingUnitId = null,
    ): User {
        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => Hash::make('demo123456'),
                'role' => $role,
                'status' => UserStatus::Active,
                'email_verified_at' => now(),
            ],
        );

        $user->forceFill([
            'phone' => '+234'.$phone,
            'state_id' => $stateId,
            'lga_id' => $lgaId,
            'ward_id' => $wardId,
            'polling_unit_id' => $pollingUnitId,
        ])->save();

        return $user;
    }

    /**
     * @param  Collection<int, PollingUnit>  $units
     * @param  Collection<int, Ward>  $wards
     * @param  Collection<int, Lga>  $lgas
     * @param  array<int, User>  $officers
     */
    private function seedElection(
        Election $election,
        Collection $units,
        Collection $wards,
        Collection $lgas,
        array $officers,
        User $nationalUploader,
        bool $includeNational,
    ): void {
        $parties = $this->partiesFor($election);
        $proof = [];

        foreach (['EC8A', 'EC8B', 'EC8C', 'EC8D', 'EC8E'] as $type) {
            $proof[$type] = $this->proofFor($type);
        }

        $wardTotals = $units->countBy('ward_id');

        $wardAgg = [];
        $rows = [];

        foreach ($units as $unit) {
            $ward = $wards->get($unit->ward_id);
            if ($ward === null) {
                continue;
            }

            $lga = $lgas->get($ward->lga_id);
            if ($lga === null) {
                continue;
            }

            $registered = (int) ($unit->registered_voters ?? 0);
            $turnout = 0.55 + ((($unit->id % 7) - 3) / 100);
            $jitter = ((($unit->id % 9) - 4) / 200);

            $votes = [];
            foreach ($parties as $index => $party) {
                $share = $party['share'] + ($index === 0 ? $jitter : -$jitter / 2);
                $votes[$party['id']] = (int) floor($registered * $turnout * max(0.02, $share));
            }

            $valid = array_sum($votes);
            $rejected = (int) floor($registered * 0.01);
            $accredited = $valid + $rejected;
            $spoiled = 2;
            $unused = 5;
            $issued = $accredited + $spoiled + $unused;

            $rows[] = $this->formRow(
                $election,
                'polling_unit',
                'EC8A',
                ['state_id' => $lga->state_id, 'lga_id' => $lga->id, 'ward_id' => $ward->id, 'polling_unit_id' => $unit->id],
                $unit->name,
                $votes,
                $valid,
                $accredited,
                $issued,
                $rejected,
                $spoiled,
                $unused,
                1,
                1,
                $officers[$lga->state_id]->id ?? $nationalUploader->id,
                $proof['EC8A'],
            );

            $wardAgg[$ward->id] ??= $this->blankAgg();
            $this->addAgg($wardAgg[$ward->id], $votes, $valid, $accredited, $issued, $rejected, $spoiled, $unused);

            if (count($rows) >= self::CHUNK) {
                CollationForm::query()->insert($rows);
                $rows = [];
            }
        }

        if ($rows !== []) {
            CollationForm::query()->insert($rows);
        }

        $lgaAgg = [];
        $stateAgg = [];
        $nationalAgg = $this->blankAgg();
        $bRows = [];

        foreach ($wardAgg as $wardId => $agg) {
            $ward = $wards->get($wardId);
            if ($ward === null) {
                continue;
            }

            $lga = $lgas->get($ward->lga_id);
            if ($lga === null) {
                continue;
            }

            $bRows[] = $this->summaryRow(
                $election,
                'ward',
                'EC8B',
                ['state_id' => $lga->state_id, 'lga_id' => $lga->id, 'ward_id' => $ward->id],
                $ward->name,
                $agg,
                (int) $wardTotals->get($wardId, $agg['units']),
                $officers[$lga->state_id]->id ?? $nationalUploader->id,
                $proof['EC8B'],
            );

            $lgaAgg[$lga->id] ??= $this->blankAgg();
            $this->mergeAgg($lgaAgg[$lga->id], $agg);

            $stateAgg[$lga->state_id] ??= $this->blankAgg();
            $this->mergeAgg($stateAgg[$lga->state_id], $agg);

            $this->mergeAgg($nationalAgg, $agg);
        }

        $this->insertChunks($bRows);

        $cRows = [];
        $lgaTotals = [];
        foreach ($wardAgg as $wardId => $agg) {
            $ward = $wards->get($wardId);
            $lga = $ward !== null ? $lgas->get($ward->lga_id) : null;
            if ($lga !== null) {
                $lgaTotals[$lga->id] = ($lgaTotals[$lga->id] ?? 0) + (int) $wardTotals->get($wardId, $agg['units']);
            }
        }

        foreach ($lgaAgg as $lgaId => $agg) {
            $lga = $lgas->get($lgaId);
            if ($lga === null) {
                continue;
            }

            $cRows[] = $this->summaryRow(
                $election,
                'lga',
                'EC8C',
                ['state_id' => $lga->state_id, 'lga_id' => $lga->id],
                $lga->name,
                $agg,
                (int) ($lgaTotals[$lgaId] ?? $agg['units']),
                $officers[$lga->state_id]->id ?? $nationalUploader->id,
                $proof['EC8C'],
            );
        }

        $this->insertChunks($cRows);

        $stateTotals = [];
        foreach ($lgaAgg as $lgaId => $agg) {
            $lga = $lgas->get($lgaId);
            if ($lga !== null) {
                $stateTotals[$lga->state_id] = ($stateTotals[$lga->state_id] ?? 0) + (int) ($lgaTotals[$lgaId] ?? $agg['units']);
            }
        }

        $dRows = [];
        foreach ($stateAgg as $stateId => $agg) {
            $state = State::query()->find($stateId);
            if ($state === null) {
                continue;
            }

            $dRows[] = $this->summaryRow(
                $election,
                'state',
                'EC8D',
                ['state_id' => $stateId],
                $state->name,
                $agg,
                (int) ($stateTotals[$stateId] ?? $agg['units']),
                $officers[$stateId]->id ?? $nationalUploader->id,
                $proof['EC8D'],
            );
        }

        $this->insertChunks($dRows);

        if ($includeNational) {
            $nationalUnits = array_sum($stateTotals);

            $this->insertChunks([$this->summaryRow(
                $election,
                'national',
                'EC8E',
                [],
                'National (all states)',
                $nationalAgg,
                $nationalUnits > 0 ? $nationalUnits : $nationalAgg['units'],
                $nationalUploader->id,
                $proof['EC8E'],
            )]);
        }
    }

    /**
     * APM first, then the next two ballot parties, with shares that keep
     * APM ahead at every aggregation level.
     *
     * @return array<int, array{id: int, share: float}>
     */
    private function partiesFor(Election $election): array
    {
        $ids = ElectionCandidate::query()
            ->where('election_id', $election->id)
            ->orderBy('id')
            ->pluck('party_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $apmId = Party::query()->where('acronym', 'APC')->value('id');

        if ($apmId === null) {
            throw new RuntimeException('The APM party row is missing.');
        }

        $apmId = (int) $apmId;
        $ids = array_values(array_unique(array_merge([$apmId], $ids)));
        $ids = array_slice($ids, 0, 3);

        $shares = match (count($ids)) {
            1 => [0.70],
            2 => [0.58, 0.30],
            default => [0.52, 0.28, 0.12],
        };

        return array_map(
            fn (int $id, int $index) => ['id' => $id, 'share' => $shares[$index]],
            $ids,
            array_keys($ids),
        );
    }

    /**
     * @param  array<string, int|null>  $scope
     * @param  array<int, int>  $votes
     * @param  array{file_path: string, original_name: string, mime_type: string, size_bytes: int, sha256: string}  $proof
     * @return array<string, mixed>
     */
    private function formRow(
        Election $election,
        string $level,
        string $type,
        array $scope,
        string $name,
        array $votes,
        int $valid,
        int $accredited,
        int $issued,
        int $rejected,
        int $spoiled,
        int $unused,
        int $totalUnits,
        int $unitsReported,
        int $uploaderId,
        array $proof,
    ): array {
        return [
            'election_id' => $election->id,
            'level' => $level,
            'ec8_type' => $type,
            'state_id' => $scope['state_id'] ?? null,
            'lga_id' => $scope['lga_id'] ?? null,
            'ward_id' => $scope['ward_id'] ?? null,
            'polling_unit_id' => $scope['polling_unit_id'] ?? null,
            'scope_name' => $name,
            'uploaded_by' => $uploaderId,
            'disk' => 'public',
            'file_path' => $proof['file_path'],
            'original_name' => $proof['original_name'],
            'mime_type' => $proof['mime_type'],
            'size_bytes' => $proof['size_bytes'],
            'sha256' => $proof['sha256'],
            'candidate_votes' => json_encode($votes),
            'candidate_agents' => json_encode([]),
            'accredited_voters' => $accredited,
            'ballot_papers_issued' => $issued,
            'unused_ballot_papers' => $unused,
            'spoiled_ballot_papers' => $spoiled,
            'rejected_votes' => $rejected,
            'total_valid_votes' => $valid,
            'total_units' => $totalUnits,
            'units_reported' => $unitsReported,
            'presiding_officer_name' => $level === 'polling_unit' ? 'Demo Presiding Officer' : 'Demo Collation Officer',
            'notes' => 'Demo collation chain generated by ApmCollationSeeder.',
            'reported_at' => now(),
            'is_demo' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * @param  array<string, int|null>  $scope
     * @param  array<string, mixed>  $agg
     * @param  array{file_path: string, original_name: string, mime_type: string, size_bytes: int, sha256: string}  $proof
     * @return array<string, mixed>
     */
    private function summaryRow(
        Election $election,
        string $level,
        string $type,
        array $scope,
        string $name,
        array $agg,
        int $totalUnits,
        int $uploaderId,
        array $proof,
    ): array {
        return $this->formRow(
            $election,
            $level,
            $type,
            $scope,
            $name,
            $agg['votes'],
            (int) $agg['valid'],
            (int) $agg['accredited'],
            (int) $agg['issued'],
            (int) $agg['rejected'],
            (int) $agg['spoiled'],
            (int) $agg['unused'],
            $totalUnits,
            (int) $agg['units'],
            $uploaderId,
            $proof,
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function insertChunks(array $rows): void
    {
        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            CollationForm::query()->insert($chunk);
        }
    }

    /**
     * @return array{votes: array<int, int>, valid: int, accredited: int, issued: int, rejected: int, spoiled: int, unused: int, units: int}
     */
    private function blankAgg(): array
    {
        return [
            'votes' => [],
            'valid' => 0,
            'accredited' => 0,
            'issued' => 0,
            'rejected' => 0,
            'spoiled' => 0,
            'unused' => 0,
            'units' => 0,
        ];
    }

    /**
     * @param  array<string, mixed>  $agg
     * @param  array<int, int>  $votes
     */
    private function addAgg(array &$agg, array $votes, int $valid, int $accredited, int $issued, int $rejected, int $spoiled, int $unused): void
    {
        $agg['units']++;
        $agg['valid'] += $valid;
        $agg['accredited'] += $accredited;
        $agg['issued'] += $issued;
        $agg['rejected'] += $rejected;
        $agg['spoiled'] += $spoiled;
        $agg['unused'] += $unused;

        foreach ($votes as $partyId => $count) {
            $agg['votes'][$partyId] = ($agg['votes'][$partyId] ?? 0) + $count;
        }
    }

    /**
     * @param  array<string, mixed>  $target
     * @param  array<string, mixed>  $source
     */
    private function mergeAgg(array &$target, array $source): void
    {
        $target['units'] += $source['units'];
        $target['valid'] += $source['valid'];
        $target['accredited'] += $source['accredited'];
        $target['issued'] += $source['issued'];
        $target['rejected'] += $source['rejected'];
        $target['spoiled'] += $source['spoiled'];
        $target['unused'] += $source['unused'];

        foreach ($source['votes'] as $partyId => $count) {
            $target['votes'][$partyId] = ($target['votes'][$partyId] ?? 0) + $count;
        }
    }

    /**
     * @return array{file_path: string, original_name: string, mime_type: string, size_bytes: int, sha256: string}
     */
    private function proofFor(string $type): array
    {
        $path = 'demo/ec8/'.strtolower($type).'.png';
        $bytes = base64_decode(self::PNG_1X1, true);

        if ($bytes === false) {
            throw new RuntimeException('The demo proof image could not be decoded.');
        }

        Storage::disk('public')->put($path, $bytes);

        return [
            'file_path' => $path,
            'original_name' => strtolower($type).'-demo-proof.png',
            'mime_type' => 'image/png',
            'size_bytes' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
        ];
    }
}
