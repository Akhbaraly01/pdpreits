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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ImportInec2027Candidates extends Command
{
    protected $signature = 'inec:import-2027-candidates
        {--path= : Path to the verified candidates-2027-official.json dataset}
        {--fresh : Remove fake 2027 governorship elections and purge imported result rows}
        {--dry-run : Validate and report without writing}';

    protected $description = 'Import the verified 2027 INEC governorship candidates for the 28 scheduled states.';

    private const STATE_CODE_ALIASES = [
        'KB' => 'KE',
        'RV' => 'RI',
    ];

    private const PARTY_DETAILS = [
        'APP' => ['name' => 'Action Peoples Party', 'color' => '#FF1493'],
        'BP' => ['name' => 'Boot Party', 'color' => '#0000FF'],
        'DLA' => ['name' => 'Democratic Leadership Alliance', 'color' => '#4B0082'],
        'NDC' => ['name' => 'Nigeria Democratic Congress', 'color' => '#FF6347'],
        'NDP' => ['name' => 'National Democratic Party', 'color' => '#888888'],
        'NRM' => ['name' => 'National Rescue Movement', 'color' => '#008000'],
        'PRP' => ['name' => 'Peoples Redemption Party', 'color' => '#dc2626'],
        'ZLP' => ['name' => 'Zenith Labour Party', 'color' => '#9400D3'],
    ];

    public function handle(): int
    {
        $path = $this->option('path') ?: (is_file(base_path('data/inec-final-lists/candidates-2027-official.json'))
            ? base_path('data/inec-final-lists/candidates-2027-official.json')
            : base_path('../data/inec-final-lists/candidates-2027-official.json'));
        $path = realpath($path) ?: $path;

        $this->info("Dataset: {$path}");

        try {
            $dataset = $this->loadDataset($path);
            $plan = $this->buildPlan($dataset, $path);
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->table(['Item', 'Count'], [
            ['Official states', count($plan['states'])],
            ['Importable candidates', $plan['candidate_count']],
            ['Parties in dataset', count($plan['party_acronyms'])],
            ['Existing parties', count($plan['party_acronyms']) - count($plan['missing_parties'])],
            ['Parties to create', count($plan['missing_parties'])],
            ['Fake 2027 governorship elections outside official 28', $plan['fake_elections']->count()],
        ]);

        if ($plan['missing_parties'] !== []) {
            $this->line('Missing parties: '.implode(', ', $plan['missing_parties']));
        }

        if ($this->option('dry-run')) {
            $this->warn('Dry run: no rows written.');

            return self::SUCCESS;
        }

        try {
            DB::transaction(function () use ($plan, $path): void {
                $source = $this->upsertSource($path);
                $parties = $this->ensureParties($plan['party_acronyms']);

                if ($this->option('fresh')) {
                    $this->removeFakeElections($plan['official_slugs']);
                    $this->purgeImportedResults($plan['official_slugs']);
                }

                foreach ($plan['states'] as $entry) {
                    $election = $this->upsertElection($entry, $source);
                    $this->upsertCandidates($election, $entry, $parties);
                }
            });
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        return $this->verify($plan) ? self::SUCCESS : self::FAILURE;
    }

    private function loadDataset(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException("Dataset not found or not readable: {$path}");
        }

        $dataset = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($dataset) || ! isset($dataset['governorship']) || ! is_array($dataset['governorship'])) {
            throw new RuntimeException('Dataset is missing the governorship object.');
        }

        return $dataset;
    }

    private function buildPlan(array $dataset, string $path): array
    {
        $report = $this->loadReport($path);
        $localStates = State::query()->get()->keyBy(fn (State $state): string => Str::lower(trim($state->name)));

        $states = [];
        $officialSlugs = [];
        $partyAcronyms = [];
        $partyCounts = [];
        $candidateCount = 0;
        $errors = [];

        foreach ($dataset['governorship'] as $key => $stateData) {
            if (! is_array($stateData)) {
                $errors[] = "State entry {$key} is not an object.";
                continue;
            }

            $stateName = Str::squish((string) ($stateData['state_name'] ?? ''));
            $curatedCode = strtoupper(trim((string) ($stateData['state_code'] ?? $key)));
            $localState = $localStates->get(Str::lower($stateName));

            if (! $localState) {
                $errors[] = "No local state matches curated state '{$stateName}' ({$curatedCode}).";
                continue;
            }

            $expectedCode = self::STATE_CODE_ALIASES[$curatedCode] ?? $curatedCode;
            if ($localState->code !== $expectedCode) {
                $errors[] = "State code mismatch for {$stateName}: curated {$curatedCode}, local {$localState->code}.";
                continue;
            }

            $slug = '2027-'.Str::slug($localState->name).'-governorship-election';
            if (isset($officialSlugs[$slug])) {
                $errors[] = "Duplicate official election slug: {$slug}.";
                continue;
            }
            $officialSlugs[$slug] = $localState->id;

            $candidates = $stateData['candidates'] ?? null;
            if (! is_array($candidates) || $candidates === []) {
                $errors[] = "No candidates for {$stateName}.";
                continue;
            }

            $statePartyAcronyms = [];
            foreach ($candidates as $index => $candidate) {
                if (! is_array($candidate)) {
                    $errors[] = "Candidate {$index} for {$stateName} is not an object.";
                    continue;
                }

                $name = Str::squish((string) ($candidate['full_name'] ?? ''));
                $acronym = strtoupper(trim((string) ($candidate['party'] ?? '')));

                if ($name === '') {
                    $errors[] = "Candidate {$index} for {$stateName} has no full_name.";
                }
                if ($acronym === '') {
                    $errors[] = "Candidate {$index} for {$stateName} has no party.";
                }
                if ($name !== '' && $acronym !== '' && isset($statePartyAcronyms[$acronym])) {
                    $errors[] = "Duplicate party {$acronym} for {$stateName}.";
                }

                if ($name !== '' && $acronym !== '') {
                    $statePartyAcronyms[$acronym] = true;
                    $partyAcronyms[$acronym] = true;
                    $partyCounts[$acronym] = ($partyCounts[$acronym] ?? 0) + 1;
                    $candidateCount++;
                }
            }

            $states[] = [
                'state' => $localState,
                'data' => $stateData,
                'candidates' => $candidates,
                'slug' => $slug,
                'party_acronyms' => array_keys($statePartyAcronyms),
            ];
        }

        if (count($states) !== 28) {
            $errors[] = 'Expected 28 official governorship states, found '.count($states).'.';
        }
        if ($candidateCount !== 445) {
            $errors[] = 'Expected 445 importable candidates, found '.$candidateCount.'.';
        }
        if ($report !== null) {
            if (($report['all_official_rows_accounted_for'] ?? false) !== true) {
                $errors[] = 'verification-report.json does not confirm all official rows are accounted for.';
            }
            if (($report['importable_candidates'] ?? null) !== $candidateCount) {
                $errors[] = 'verification-report.json importable_candidates does not match the dataset.';
            }
            if (($report['states'] ?? null) !== count($states)) {
                $errors[] = 'verification-report.json state count does not match the dataset.';
            }
        }

        $existingParties = Party::query()->pluck('acronym')->map(fn ($acronym): string => strtoupper((string) $acronym))->all();
        $missingParties = array_values(array_diff(array_keys($partyAcronyms), $existingParties));
        $unknownParties = array_values(array_diff($missingParties, array_keys(self::PARTY_DETAILS)));

        if ($unknownParties !== []) {
            $errors[] = 'No verified metadata for parties: '.implode(', ', $unknownParties).'.';
        }
        if (in_array('YP', array_keys($partyAcronyms), true)) {
            $errors[] = 'Dataset contains a YP party; the official alias must be mapped to YPP.';
        }

        sort($missingParties);

        $fakeElections = Election::query()
            ->where('type', ElectionType::Governorship->value)
            ->whereBetween('election_date', ['2027-01-01', '2027-12-31'])
            ->whereNotIn('slug', array_keys($officialSlugs))
            ->orderBy('slug')
            ->get();

        if ($errors !== []) {
            throw new RuntimeException("Validation failed:\n - ".implode("\n - ", $errors));
        }

        return [
            'states' => $states,
            'official_slugs' => $officialSlugs,
            'party_acronyms' => array_keys($partyAcronyms),
            'party_counts' => $partyCounts,
            'missing_parties' => $missingParties,
            'candidate_count' => $candidateCount,
            'fake_elections' => $fakeElections,
        ];
    }

    private function loadReport(string $path): ?array
    {
        $reportPath = dirname($path).DIRECTORY_SEPARATOR.'verification-report.json';

        if (! is_file($reportPath) || ! is_readable($reportPath)) {
            $this->warn('verification-report.json not found; continuing without report cross-check.');

            return null;
        }

        $report = json_decode(file_get_contents($reportPath), true, 512, JSON_THROW_ON_ERROR);

        return is_array($report) ? $report : null;
    }

    private function upsertSource(string $path): DataSource
    {
        return DataSource::query()->updateOrCreate(
            ['key' => 'inec-2027-governorship-final-candidates'],
            [
                'name' => 'INEC 2027 Governorship Final List of Candidates',
                'publisher' => 'Independent National Electoral Commission',
                'url' => 'https://www.inecnigeria.org/press/updated-final-list-of-candidates-for-2027-governorship-election',
                'retrieved_at' => now(),
                'checksum' => hash_file('sha256', $path),
                'reliability' => SourceReliability::Official,
                'notes' => 'Verified against the 28 official state PDFs: 446 official rows, 445 importable candidates, 4 unverified extras excluded, 1 Kano NDC placeholder excluded, 1 Plateau name correction, and 1 Delta YP-to-YPP alias. See data/inec-final-lists/verification-report.json.',
            ],
        );
    }

    private function ensureParties(array $acronyms): array
    {
        $parties = Party::query()->get()->keyBy(fn (Party $party): string => strtoupper($party->acronym));
        $created = [];

        foreach ($acronyms as $acronym) {
            if ($parties->has($acronym)) {
                continue;
            }

            $details = self::PARTY_DETAILS[$acronym] ?? null;
            if ($details === null) {
                throw new RuntimeException("No verified metadata for party {$acronym}.");
            }

            $parties->put($acronym, Party::query()->create([
                'name' => $details['name'],
                'acronym' => $acronym,
                'color' => $details['color'],
                'is_active' => true,
            ]));
            $created[] = $acronym;
        }

        if ($created !== []) {
            $this->line('Created parties: '.implode(', ', $created));
        }

        return $parties->all();
    }

    private function removeFakeElections(array $officialSlugs): void
    {
        $fakeElections = Election::query()
            ->where('type', ElectionType::Governorship->value)
            ->whereBetween('election_date', ['2027-01-01', '2027-12-31'])
            ->whereNotIn('slug', array_keys($officialSlugs))
            ->get();

        foreach ($fakeElections as $election) {
            $this->line('Deleting fake election: '.$election->slug);
            $election->delete();
        }
    }

    private function purgeImportedResults(array $officialSlugs): void
    {
        $electionIds = Election::query()
            ->whereIn('slug', array_keys($officialSlugs))
            ->pluck('id')
            ->all();

        if ($electionIds === []) {
            return;
        }

        $results = DB::table('polling_unit_results')->whereIn('election_id', $electionIds)->delete();
        $submissions = DB::table('result_submissions')->whereIn('election_id', $electionIds)->delete();

        if (Schema::hasTable('inec_results_snapshots')) {
            DB::table('inec_results_snapshots')->whereIn('election_id', $electionIds)->delete();
        }

        $this->line("Purged imported result rows: {$results} polling-unit results, {$submissions} submissions.");
    }

    private function upsertElection(array $entry, DataSource $source): Election
    {
        $state = $entry['state'];

        return Election::query()->updateOrCreate(
            ['slug' => $entry['slug']],
            [
                'name' => $state->name.' State Governorship Election 2027',
                'type' => ElectionType::Governorship,
                'state_id' => $state->id,
                'election_date' => '2027-02-06',
                'status' => ElectionStatus::Upcoming,
                'data_source_id' => $source->id,
                'description' => 'Scheduled for 6 February 2027. Candidates verified against the official INEC final list for '.$state->name.' State.',
                'is_demo' => false,
            ],
        );
    }

    private function upsertCandidates(Election $election, array $entry, array $parties): void
    {
        $state = $entry['state'];
        $officialPartyIds = [];

        foreach ($entry['candidates'] as $candidate) {
            $acronym = strtoupper(trim((string) $candidate['party']));
            $party = $parties[$acronym] ?? null;

            if (! $party) {
                throw new RuntimeException("Party {$acronym} is missing after creation.");
            }

            $name = Str::squish((string) $candidate['full_name']);
            $runningMate = Str::squish((string) ($candidate['running_mate'] ?? ''));
            $officialPartyIds[] = $party->id;

            ElectionCandidate::query()->updateOrCreate(
                [
                    'election_id' => $election->id,
                    'party_id' => $party->id,
                    'state_id' => $state->id,
                ],
                [
                    'name' => $name,
                    'slug' => Str::slug($name).'-'.$state->code.'-'.$acronym,
                    'running_mate' => $runningMate !== '' ? $runningMate : null,
                    'declared_votes' => null,
                    'results_source_id' => null,
                    'is_demo' => false,
                ],
            );
        }

        $officialPartyIds = array_values(array_unique($officialPartyIds));
        ElectionCandidate::query()
            ->where('election_id', $election->id)
            ->whereNotIn('party_id', $officialPartyIds)
            ->delete();
    }

    private function verify(array $plan): bool
    {
        $slugs = array_keys($plan['official_slugs']);
        $elections = Election::query()->whereIn('slug', $slugs)->get()->keyBy('slug');
        $electionIds = $elections->pluck('id')->all();
        $errors = [];

        if ($elections->count() !== 28) {
            $errors[] = 'Expected 28 imported elections, found '.$elections->count().'.';
        }

        foreach ($plan['states'] as $entry) {
            $election = $elections->get($entry['slug']);
            $expected = count($entry['candidates']);

            if (! $election) {
                $errors[] = 'Missing election '.$entry['slug'].'.';
                continue;
            }

            if ($election->election_date?->toDateString() !== '2027-02-06') {
                $errors[] = 'Wrong date for '.$entry['slug'].': '.$election->election_date;
            }
            if ($election->status !== ElectionStatus::Upcoming) {
                $errors[] = 'Wrong status for '.$entry['slug'].'.';
            }
            if ($election->state_id !== $entry['state']->id) {
                $errors[] = 'Wrong state for '.$entry['slug'].'.';
            }
            if ($election->is_demo) {
                $errors[] = 'Election marked demo: '.$entry['slug'].'.';
            }

            $actual = ElectionCandidate::query()->where('election_id', $election->id)->count();
            if ($actual !== $expected) {
                $errors[] = "Candidate count for {$entry['slug']}: expected {$expected}, found {$actual}.";
            }
        }

        $candidateCount = ElectionCandidate::query()->whereIn('election_id', $electionIds)->count();
        if ($candidateCount !== 445) {
            $errors[] = 'Expected 445 imported candidates, found '.$candidateCount.'.';
        }

        $declared = ElectionCandidate::query()->whereIn('election_id', $electionIds)->whereNotNull('declared_votes')->count();
        if ($declared !== 0) {
            $errors[] = 'Imported candidates have declared_votes set: '.$declared.'.';
        }

        $dbPartyCounts = DB::table('election_candidates')
            ->join('parties', 'parties.id', '=', 'election_candidates.party_id')
            ->whereIn('election_candidates.election_id', $electionIds)
            ->select('parties.acronym', DB::raw('count(*) as total'))
            ->groupBy('parties.acronym')
            ->pluck('total', 'acronym')
            ->map(fn ($total): int => (int) $total)
            ->all();

        ksort($dbPartyCounts);
        $expectedPartyCounts = $plan['party_counts'];
        ksort($expectedPartyCounts);

        if ($dbPartyCounts !== $expectedPartyCounts) {
            $errors[] = 'Party distribution does not match the curated dataset.';
        }

        if (Party::query()->where('acronym', 'YP')->exists()) {
            $errors[] = 'A YP party exists; it must be YPP.';
        }

        $remainingFake = Election::query()
            ->where('type', ElectionType::Governorship->value)
            ->whereBetween('election_date', ['2027-01-01', '2027-12-31'])
            ->whereNotIn('slug', $slugs)
            ->count();

        if ($remainingFake !== 0) {
            $errors[] = 'Fake 2027 governorship elections remain: '.$remainingFake.'. Run with --fresh.';
        }

        $this->newLine();
        $this->table(['State', 'Code', 'Candidates'], collect($plan['states'])->map(fn (array $entry): array => [
            $entry['state']->name,
            $entry['state']->code,
            ElectionCandidate::query()->where('election_id', $elections->get($entry['slug'])?->id)->count(),
        ])->all());

        $this->table(['Check', 'Value'], [
            ['Official elections', $elections->count()],
            ['Imported candidates', $candidateCount],
            ['Parties', count($dbPartyCounts)],
            ['Candidates with declared votes', $declared],
            ['Remaining fake 2027 governorship elections', $remainingFake],
        ]);

        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->error($error);
            }

            return false;
        }

        $this->info('Import verified: 28 official elections, 445 candidates, no declared votes, no fake 2027 governorship elections.');

        return true;
    }
}
