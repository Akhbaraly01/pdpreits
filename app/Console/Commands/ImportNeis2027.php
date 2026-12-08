<?php

namespace App\Console\Commands;

use App\Enums\ElectionStatus;
use App\Enums\ElectionType;
use App\Enums\SourceReliability;
use App\Models\DataSource;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\Party;
use App\Models\State;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ImportNeis2027 extends Command
{
    protected $signature = 'elections:import-neis-2027
        {--path= : Directory containing candidates-2027.json, races-13.json and races-14.json}
        {--dry-run : Validate and report without writing}';

    protected $description = 'Import the 2027 Senate, House of Representatives and State Assembly races and candidates from the NEIS capture.';

    private const EXPECTED_NEW_ELECTIONS = 1460;

    private const EXPECTED_NEW_RACE_CANDIDATES = 14897;

    private const EXPECTED_TOTAL_CANDIDATES = 15368;

    private const EXPECTED_TOTAL_ELECTIONS = 1491;

    private const EXPECTED_PRESIDENTIAL_CANDIDATES = 18;

    private const STATE_CODE_ALIASES = [
        'KB' => 'KE',
        'RV' => 'RI',
    ];

    private const PARTY_ALIASES = [
        'YP' => 'YPP',
    ];

    private const PARTY_NAMES = [
        'A' => 'Accord',
        'AA' => 'Action Alliance',
        'AAC' => 'African Action Congress',
        'ADC' => 'African Democratic Congress',
        'ADP' => 'Action Democratic Party',
        'APC' => 'All Progressives Congress',
        'APGA' => 'All Progressives Grand Alliance',
        'APM' => 'Allied Peoples Movement',
        'APP' => 'Action Peoples Party',
        'BP' => 'Boot Party',
        'DLA' => 'Democratic Leadership Alliance',
        'LP' => 'Labour Party',
        'NDC' => 'Nigeria Democratic Congress',
        'NDP' => 'National Democratic Party',
        'NNPP' => 'New Nigeria Peoples Party',
        'NRM' => 'National Rescue Movement',
        'PDP' => 'Peoples Democratic Party',
        'PRP' => 'Peoples Redemption Party',
        'SDP' => 'Social Democratic Party',
        'YPP' => 'Young Progressives Party',
        'ZLP' => 'Zenith Labour Party',
    ];

    public function handle(): int
    {
        $directory = $this->option('path') ?: base_path('../data/neis-capture');
        $directory = realpath($directory) ?: $directory;

        $this->info("NEIS capture: {$directory}");

        try {
            $plan = $this->buildPlan($directory);
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->table(['Item', 'Count'], [
            ['New elections', count($plan['new_entries'])],
            ['New race candidates', $plan['new_candidate_count']],
            ['Presidential candidates', count($plan['presidential_candidates'])],
            ['Governorship elections to backfill', count($plan['governorships'])],
            ['Parties in dataset', count($plan['party_acronyms'])],
            ['Parties to create', count($plan['missing_parties'])],
        ]);

        if ($plan['missing_parties'] !== []) {
            $this->line('Missing parties: '.implode(', ', $plan['missing_parties']));
        }

        if ($this->option('dry-run')) {
            $this->warn('Dry run: no rows written.');

            return self::SUCCESS;
        }

        try {
            DB::transaction(function () use ($plan, $directory): void {
                $source = $this->upsertSource($directory, $plan['captured_at']);
                $parties = $this->ensureParties($plan['party_acronyms']);

                $this->importPresidential($plan, $source, $parties);
                $this->backfillGovernorships($plan, $source);
                $this->importRaces($plan, $source, $parties);
            });
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        return $this->verify($plan) ? self::SUCCESS : self::FAILURE;
    }

    private function buildPlan(string $directory): array
    {
        $candidatesPath = $this->path($directory, 'candidates-2027.json');
        $races13Path = $this->path($directory, 'races-13.json');
        $races14Path = $this->path($directory, 'races-14.json');

        $candidates = $this->decode($candidatesPath);
        $races13 = $this->decode($races13Path);
        $races14 = $this->decode($races14Path);

        $races = collect($races13['data']['races'] ?? [])
            ->merge($races14['data']['races'] ?? [])
            ->keyBy('id');

        $states = State::query()->get()->keyBy(fn (State $state): string => strtoupper($state->code));

        $errors = [];
        $partyAcronyms = [];
        $newEntries = [];
        $newCandidateCount = 0;
        $seenCandidateIds = [];

        $sections = [
            'senatorial' => ['races' => 'senate_races', 'type' => ElectionType::Senatorial],
            'hor' => ['races' => 'house_of_representatives_races', 'type' => ElectionType::HouseOfRepresentatives],
            'assembly' => ['races' => 'state_assembly_races', 'type' => ElectionType::StateAssembly],
        ];

        foreach ($sections as $raceType => $section) {
            $raceCandidates = $candidates[$section['races']] ?? null;

            if (! is_array($raceCandidates)) {
                $errors[] = "Candidate dataset is missing {$section['races']}.";
                continue;
            }

            foreach ($raceCandidates as $raceId => $entry) {
                $raceId = (int) $raceId;
                $meta = $races->get($raceId);

                if (! $meta) {
                    $errors[] = "Race {$raceId} is missing metadata.";
                    continue;
                }

                if (($meta['race_type'] ?? null) !== $raceType) {
                    $errors[] = "Race {$raceId} has unexpected type ".($meta['race_type'] ?? 'null').'.';
                    continue;
                }

                $stateCode = $this->stateCode((string) ($entry['state_code'] ?? $meta['state_code'] ?? ''));
                $state = $states->get($stateCode);

                if (! $state) {
                    $errors[] = "Race {$raceId} has unknown state code {$stateCode}.";
                    continue;
                }

                $candidateList = $this->filterPlaceholders($entry['candidates'] ?? [], $errors, $raceId);

                if ($candidateList === []) {
                    $errors[] = "Race {$raceId} has no importable candidates.";
                    continue;
                }

                foreach ($candidateList as $candidate) {
                    $candidateId = (int) ($candidate['candidate_id'] ?? 0);
                    $acronym = $this->partyAcronym((string) ($candidate['party'] ?? ''));

                    if ($candidateId <= 0) {
                        $errors[] = "Race {$raceId} has a candidate without candidate_id.";
                        continue;
                    }

                    if (isset($seenCandidateIds[$candidateId])) {
                        $errors[] = "Candidate {$candidateId} appears more than once in race {$raceId}.";
                        continue;
                    }

                    if ($acronym === '') {
                        $errors[] = "Candidate {$candidateId} in race {$raceId} has no party.";
                        continue;
                    }

                    $seenCandidateIds[$candidateId] = true;
                    $partyAcronyms[$acronym] = true;
                }

                $label = $this->formatLabel((string) ($entry['race_label'] ?? $meta['label'] ?? ''));
                $districtName = $this->districtName($raceType, $entry, $meta);

                $newEntries[] = [
                    'race_id' => $raceId,
                    'race_type' => $raceType,
                    'type' => $section['type'],
                    'label' => $label,
                    'state' => $state,
                    'state_code' => $stateCode,
                    'district_name' => $districtName,
                    'senatorial_district_id' => $meta['senatorial_district_id'] ?? null,
                    'federal_constituency_id' => $meta['federal_constituency_id'] ?? null,
                    'state_constituency_id' => $meta['state_constituency_id'] ?? null,
                    'election_date' => (string) ($meta['election_date'] ?? ''),
                    'total_units' => (int) ($meta['total_pu'] ?? 0),
                    'candidates' => $candidateList,
                ];

                $newCandidateCount += count($candidateList);
            }
        }

        $presidentialCandidates = $this->filterPlaceholders($candidates['presidential_candidates'] ?? [], $errors, 1504);

        foreach ($presidentialCandidates as $candidate) {
            $acronym = $this->partyAcronym((string) ($candidate['party'] ?? ''));

            if ($acronym !== '') {
                $partyAcronyms[$acronym] = true;
            }
        }

        $governorships = [];

        foreach ($candidates['governorship'] ?? [] as $stateCode => $entry) {
            $raceId = (int) ($entry['race_id'] ?? 0);
            $stateCode = $this->stateCode((string) ($entry['state_code'] ?? $stateCode));
            $state = $states->get($stateCode);
            $meta = $races->get($raceId);

            if (! $state || ! $meta) {
                $errors[] = "Governorship entry {$stateCode} is missing state or race metadata.";
                continue;
            }

            $governorships[] = [
                'race_id' => $raceId,
                'state' => $state,
                'state_code' => $stateCode,
                'label' => $this->formatLabel((string) ($entry['race_label'] ?? $meta['label'] ?? '')),
                'election_date' => (string) ($meta['election_date'] ?? $entry['election_date'] ?? ''),
                'total_units' => (int) ($meta['total_pu'] ?? 0),
            ];
        }

        if (count($newEntries) !== self::EXPECTED_NEW_ELECTIONS) {
            $errors[] = 'Expected '.self::EXPECTED_NEW_ELECTIONS.' new elections, found '.count($newEntries).'.';
        }

        if ($newCandidateCount !== self::EXPECTED_NEW_RACE_CANDIDATES) {
            $errors[] = 'Expected '.self::EXPECTED_NEW_RACE_CANDIDATES.' new race candidates, found '.$newCandidateCount.'.';
        }

        if (count($presidentialCandidates) !== self::EXPECTED_PRESIDENTIAL_CANDIDATES) {
            $errors[] = 'Expected '.self::EXPECTED_PRESIDENTIAL_CANDIDATES.' importable presidential candidates, found '.count($presidentialCandidates).'.';
        }

        if (count($governorships) !== 28) {
            $errors[] = 'Expected 28 governorship races, found '.count($governorships).'.';
        }

        $existingParties = Party::query()->pluck('acronym')->map(fn ($acronym): string => strtoupper((string) $acronym))->all();
        $missingParties = array_values(array_diff(array_keys($partyAcronyms), $existingParties));
        $unknownParties = array_values(array_diff($missingParties, array_keys(self::PARTY_NAMES)));

        if ($unknownParties !== []) {
            $errors[] = 'No party metadata for: '.implode(', ', $unknownParties).'.';
        }

        sort($missingParties);

        if ($errors !== []) {
            throw new RuntimeException("Validation failed:\n - ".implode("\n - ", $errors));
        }

        return [
            'captured_at' => (string) ($candidates['captured_at'] ?? ''),
            'party_acronyms' => array_keys($partyAcronyms),
            'missing_parties' => $missingParties,
            'new_entries' => $newEntries,
            'new_candidate_count' => $newCandidateCount,
            'presidential_candidates' => $presidentialCandidates,
            'governorships' => $governorships,
        ];
    }

    private function path(string $directory, string $file): string
    {
        $path = $directory.DIRECTORY_SEPARATOR.$file;

        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException("Dataset not found or not readable: {$path}");
        }

        return $path;
    }

    private function decode(string $path): array
    {
        $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($data)) {
            throw new RuntimeException("Dataset is not a JSON object: {$path}");
        }

        return $data;
    }

    private function filterPlaceholders(array $candidates, array &$errors, int $raceId): array
    {
        $filtered = [];

        foreach ($candidates as $candidate) {
            if (! is_array($candidate)) {
                $errors[] = "Race {$raceId} contains a non-object candidate.";
                continue;
            }

            $name = Str::squish((string) ($candidate['full_name'] ?? ''));
            $quality = (string) ($candidate['data_quality'] ?? '');

            if ($name === '') {
                $errors[] = "Race {$raceId} contains a candidate without a name.";
                continue;
            }

            if ($quality === 'placeholder_pending_court_order' || Str::lower($name) === 'pending court order') {
                continue;
            }

            $filtered[] = $candidate + ['full_name' => $name];
        }

        return $filtered;
    }

    private function stateCode(string $code): string
    {
        $code = strtoupper(trim($code));

        return self::STATE_CODE_ALIASES[$code] ?? $code;
    }

    private function partyAcronym(string $acronym): string
    {
        $acronym = strtoupper(trim($acronym));

        return self::PARTY_ALIASES[$acronym] ?? $acronym;
    }

    private function formatLabel(string $label): string
    {
        $label = Str::squish($label);

        if ($label !== '' && mb_strtoupper($label) === $label) {
            $label = Str::title(mb_strtolower($label));
            $label = str_replace('Fct', 'FCT', $label);
        }

        return $label;
    }

    private function districtName(string $raceType, array $entry, array $meta): ?string
    {
        $name = match ($raceType) {
            'senatorial' => $meta['district_name'] ?? null,
            'hor' => $meta['fed_const_name'] ?? null,
            'assembly' => $meta['state_const_name'] ?? null,
            default => null,
        };

        $name = $name ?: ($entry['race_label'] ?? $meta['label'] ?? null);

        return $name ? $this->formatLabel((string) $name) : null;
    }

    private function upsertSource(string $directory, string $capturedAt): DataSource
    {
        $checksum = hash_file('sha256', $this->path($directory, 'candidates-2027.json'));

        return DataSource::query()->updateOrCreate(
            ['key' => 'neis-2027-candidates'],
            [
                'name' => 'NEIS 2027 Candidate and Race Dataset',
                'publisher' => 'Nigeria Election Intelligence System (NEIS)',
                'url' => 'https://neis.ng/',
                'retrieved_at' => $capturedAt !== '' ? Carbon::parse($capturedAt) : now(),
                'checksum' => $checksum,
                'reliability' => SourceReliability::Unverified,
                'notes' => 'Candidate and race records captured from the public NEIS API. NEIS is independent of INEC and every party; INEC declares the official result. Senate, House of Representatives and State Assembly records are not verified against INEC final lists.',
            ],
        );
    }

    private function ensureParties(array $acronyms): array
    {
        $parties = Party::query()->get()->keyBy(fn (Party $party): string => strtoupper((string) $party->acronym));
        $created = [];

        foreach ($acronyms as $acronym) {
            if ($parties->has($acronym)) {
                continue;
            }

            $name = self::PARTY_NAMES[$acronym] ?? null;

            if ($name === null) {
                throw new RuntimeException("No party metadata for {$acronym}.");
            }

            $parties->put($acronym, Party::query()->create([
                'name' => $name,
                'acronym' => $acronym,
                'color' => '#64748b',
                'is_active' => true,
            ]));
            $created[] = $acronym;
        }

        if ($created !== []) {
            $this->line('Created parties: '.implode(', ', $created));
        }

        return $parties->all();
    }

    private function importPresidential(array $plan, DataSource $source, array $parties): void
    {
        $election = Election::query()->where('slug', '2027-presidential-election')->first();

        if (! $election) {
            $election = Election::query()->create([
                'name' => '2027 Presidential Election',
                'slug' => '2027-presidential-election',
                'type' => ElectionType::Presidential,
                'election_date' => '2027-01-16',
                'status' => ElectionStatus::Upcoming,
                'data_source_id' => $source->id,
                'description' => 'Scheduled for 16 January 2027 by INEC. Candidate records were captured from the public NEIS API and are not verified against INEC final lists.',
                'is_demo' => false,
            ]);
        }

        $election->forceFill([
            'neis_race_id' => 1504,
            'total_units' => 176846,
        ])->save();

        $this->upsertCandidates($election, null, $plan['presidential_candidates'], $source, $parties);
    }

    private function backfillGovernorships(array $plan, DataSource $source): void
    {
        foreach ($plan['governorships'] as $entry) {
            $election = Election::query()
                ->where('type', ElectionType::Governorship->value)
                ->where('state_id', $entry['state']->id)
                ->whereDate('election_date', '2027-02-06')
                ->first();

            if (! $election) {
                $election = Election::query()->create([
                    'name' => $entry['state']->name.' State Governorship Election 2027',
                    'slug' => '2027-'.Str::slug($entry['state']->name).'-governorship-election',
                    'type' => ElectionType::Governorship,
                    'state_id' => $entry['state']->id,
                    'election_date' => $entry['election_date'],
                    'status' => ElectionStatus::Upcoming,
                    'data_source_id' => $source->id,
                    'description' => 'Scheduled for 6 February 2027. Candidate list imported from the verified INEC final list.',
                    'is_demo' => false,
                    'total_units' => $entry['total_units'],
                ]);
            }

            $election->forceFill([
                'neis_race_id' => $entry['race_id'],
            ])->save();
        }
    }

    private function importRaces(array $plan, DataSource $source, array $parties): void
    {
        foreach ($plan['new_entries'] as $entry) {
            $election = Election::query()->updateOrCreate(
                ['neis_race_id' => $entry['race_id']],
                [
                    'name' => $entry['label'],
                    'slug' => Str::limit(Str::slug($entry['label'].' '.$entry['state_code'].' '.$entry['race_id']), 120, ''),
                    'type' => $entry['type'],
                    'state_id' => $entry['state']->id,
                    'election_date' => $entry['election_date'],
                    'status' => ElectionStatus::Upcoming,
                    'data_source_id' => $source->id,
                    'description' => 'Scheduled for '.Carbon::parse($entry['election_date'])->format('j F Y').'. Candidate records were captured from the public NEIS API and are not verified against INEC final lists. Results will be published only after official verification.',
                    'is_demo' => false,
                    'district_name' => $entry['district_name'],
                    'neis_senatorial_district_id' => $entry['senatorial_district_id'],
                    'neis_federal_constituency_id' => $entry['federal_constituency_id'],
                    'neis_state_constituency_id' => $entry['state_constituency_id'],
                    'total_units' => $entry['total_units'],
                ],
            );

            $this->upsertCandidates($election, $entry['state']->id, $entry['candidates'], $source, $parties);
        }
    }

    private function upsertCandidates(Election $election, ?int $stateId, array $candidates, DataSource $source, array $parties): void
    {
        $rows = [];
        $now = now();

        foreach ($candidates as $candidate) {
            $candidateId = (int) $candidate['candidate_id'];
            $acronym = $this->partyAcronym((string) $candidate['party']);
            $party = $parties[$acronym] ?? null;

            if (! $party) {
                throw new RuntimeException("Party {$acronym} is missing after creation.");
            }

            $name = Str::squish((string) $candidate['full_name']);
            $runningMate = Str::squish((string) ($candidate['running_mate'] ?? ''));

            $rows[] = [
                'election_id' => $election->id,
                'external_id' => (string) $candidateId,
                'party_id' => $party->id,
                'state_id' => $stateId,
                'name' => $name,
                'slug' => Str::limit(Str::slug($name.' '.$candidateId), 160, ''),
                'running_mate' => $runningMate !== '' ? $runningMate : null,
                'photo_path' => null,
                'bio' => null,
                'declared_votes' => null,
                'results_source_id' => $source->id,
                'is_demo' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            ElectionCandidate::query()->upsert(
                $chunk,
                ['election_id', 'external_id'],
                ['party_id', 'state_id', 'name', 'slug', 'running_mate', 'photo_path', 'bio', 'declared_votes', 'results_source_id', 'is_demo', 'updated_at'],
            );
        }
    }

    private function verify(array $plan): bool
    {
        $raceIds = array_column($plan['new_entries'], 'race_id');
        $governorshipIds = array_column($plan['governorships'], 'race_id');

        $newElections = Election::query()->whereIn('neis_race_id', $raceIds)->get();
        $newElectionIds = $newElections->pluck('id')->all();
        $presidential = Election::query()->where('neis_race_id', 1504)->first();
        $governorships = Election::query()->whereIn('neis_race_id', $governorshipIds)->count();

        $errors = [];

        if ($newElections->count() !== self::EXPECTED_NEW_ELECTIONS) {
            $errors[] = 'Expected '.self::EXPECTED_NEW_ELECTIONS.' imported elections, found '.$newElections->count().'.';
        }

        $candidateCounts = ElectionCandidate::query()
            ->whereIn('election_id', $newElectionIds)
            ->whereNotNull('external_id')
            ->selectRaw('count(*) as total')
            ->value('total');

        if ((int) $candidateCounts !== self::EXPECTED_NEW_RACE_CANDIDATES) {
            $errors[] = 'Expected '.self::EXPECTED_NEW_RACE_CANDIDATES.' imported race candidates, found '.$candidateCounts.'.';
        }

        $totalCandidates = ElectionCandidate::query()->count();

        if ($totalCandidates !== self::EXPECTED_TOTAL_CANDIDATES) {
            $errors[] = 'Expected '.self::EXPECTED_TOTAL_CANDIDATES.' total candidates, found '.$totalCandidates.'.';
        }

        $totalElections = Election::query()->count();

        if ($totalElections !== self::EXPECTED_TOTAL_ELECTIONS) {
            $errors[] = 'Expected '.self::EXPECTED_TOTAL_ELECTIONS.' total elections, found '.$totalElections.'.';
        }

        if ($governorships !== 28) {
            $errors[] = "Expected 28 governorship backfills, found {$governorships}.";
        }

        if (! $presidential) {
            $errors[] = 'Presidential 2027 election is missing.';
        }

        $presidentialCandidates = $presidential
            ? ElectionCandidate::query()->where('election_id', $presidential->id)->whereNotNull('external_id')->count()
            : 0;

        if ($presidentialCandidates !== self::EXPECTED_PRESIDENTIAL_CANDIDATES) {
            $errors[] = 'Expected '.self::EXPECTED_PRESIDENTIAL_CANDIDATES." presidential candidates, found {$presidentialCandidates}.";
        }

        $typeCounts = $newElections->groupBy(fn (Election $election): string => $election->type->value)->map->count();
        $typeCandidateCounts = ElectionCandidate::query()
            ->whereIn('election_id', $newElectionIds)
            ->whereNotNull('external_id')
            ->join('elections', 'elections.id', '=', 'election_candidates.election_id')
            ->selectRaw('elections.type, count(*) as total')
            ->groupBy('elections.type')
            ->pluck('total', 'type')
            ->map(fn ($total): int => (int) $total)
            ->all();

        $expectedTypeCounts = [
            'senatorial' => [109, 1305],
            'house_of_representatives' => [360, 3572],
            'state_assembly' => [991, 10020],
        ];

        foreach ($expectedTypeCounts as $type => [$elections, $candidates]) {
            if (($typeCounts[$type] ?? 0) !== $elections) {
                $errors[] = "Expected {$elections} {$type} elections, found ".($typeCounts[$type] ?? 0).'.';
            }

            if (($typeCandidateCounts[$type] ?? 0) !== $candidates) {
                $errors[] = "Expected {$candidates} {$type} candidates, found ".($typeCandidateCounts[$type] ?? 0).'.';
            }
        }

        $declared = ElectionCandidate::query()
            ->whereIn('election_id', $newElectionIds)
            ->whereNotNull('declared_votes')
            ->count();

        if ($declared !== 0) {
            $errors[] = "Imported candidates have declared votes set: {$declared}.";
        }

        $placeholder = ElectionCandidate::query()
            ->whereIn('election_id', array_merge($newElectionIds, $presidential ? [$presidential->id] : []))
            ->where('name', 'Pending Court Order')
            ->count();

        if ($placeholder !== 0) {
            $errors[] = "Placeholder candidates remain: {$placeholder}.";
        }

        $duplicatePartyGroups = DB::table('election_candidates')
            ->whereIn('election_id', $newElectionIds)
            ->selectRaw('election_id, party_id, count(*) as total')
            ->groupBy('election_id', 'party_id')
            ->havingRaw('count(*) > 1')
            ->get()
            ->count();

        $this->table(['Type', 'Elections', 'Candidates'], collect($expectedTypeCounts)->map(
            fn (array $expected, string $type): array => [$type, $typeCounts[$type] ?? 0, $typeCandidateCounts[$type] ?? 0]
        )->values()->all());

        $this->table(['Check', 'Value'], [
            ['New elections', $newElections->count()],
            ['New race candidates', (int) $candidateCounts],
            ['Presidential candidates', $presidentialCandidates],
            ['Total elections', $totalElections],
            ['Total candidates', $totalCandidates],
            ['Governorship elections backfilled', $governorships],
            ['Duplicate party groups preserved', $duplicatePartyGroups],
            ['Candidates with declared votes', $declared],
        ]);

        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->error($error);
            }

            return false;
        }

        $this->info('Import verified: 1,460 new elections, 14,897 new race candidates, 18 presidential candidates, 28 governorship backfills.');

        return true;
    }
}
