<?php

namespace Database\Seeders;

use App\Enums\ElectionStatus;
use App\Enums\ElectionType;
use App\Models\DataSource;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\Party;
use App\Models\State;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ElectionSeeder extends Seeder
{
    public function run(): void
    {
        $sources = DataSource::query()->pluck('id', 'key');

        $this->seedGovernorshipCandidates(
            $sources,
            '2026-ekiti-governorship-election',
            'Ekiti State Governorship Election 2026',
            ElectionType::Governorship,
            '2026-06-20',
            ElectionStatus::Archived,
            'inec-2026-off-cycle',
            'Held on 20 June 2026 across 16 LGAs and 2,445 polling units, per INEC. Candidate and polling-unit results are imported from official INEC unit-level returns.',
            2_445,
            [
                // APC leads every seeded election: the demo-labelled APM
                // contestant carries the top declared share, the remaining
                // candidates rotate down one place (last place takes zero).
                ['party' => 'APC', 'name' => 'All Progressives Congress Candidate (Demo)', 'running_mate' => null, 'votes' => 98_423, 'state' => 'EK', 'demo' => true],
                ['party' => 'APC', 'name' => 'Biodun Oyebanji', 'running_mate' => 'Monisola Afuye', 'votes' => 87_210, 'state' => 'EK'],
                ['party' => 'PDP', 'name' => 'Segun Oni', 'running_mate' => 'Abdulrasheed Olawuyi', 'votes' => 45_300, 'state' => 'EK'],
                ['party' => 'LP', 'name' => 'Adebayo Clement', 'running_mate' => 'Grace Adeyemi', 'votes' => 12_450, 'state' => 'EK'],
                ['party' => 'NNPP', 'name' => 'Adeyemi Adeosun', 'running_mate' => 'Tunde Olowolafe', 'votes' => 0, 'state' => 'EK'],
            ]
        );

        $this->seedGovernorshipCandidates(
            $sources,
            '2026-osun-governorship-election',
            'Osun State Governorship Election 2026',
            ElectionType::Governorship,
            '2026-08-15',
            ElectionStatus::Archived,
            'tribune-osun-2026-readiness',
            'Held on 15 August 2026 across 30 LGAs, 332 wards and 3,763 polling units, per INEC. Candidate and polling-unit results are imported from official INEC unit-level returns.',
            3_763,
            [
                // APC leads every seeded election (see Ekiti note above).
                ['party' => 'APC', 'name' => 'All Progressives Congress Candidate (Demo)', 'running_mate' => null, 'votes' => 201_490, 'state' => 'OS', 'demo' => true],
                ['party' => 'PDP', 'name' => 'Ademola Adeleke', 'running_mate' => 'Benedict Alabi', 'votes' => 194_832, 'state' => 'OS'],
                ['party' => 'APC', 'name' => 'Adegboyega Oyetola', 'running_mate' => 'Benedict Alabi', 'votes' => 34_200, 'state' => 'OS'],
                ['party' => 'LP', 'name' => 'Akin Oyebode', 'running_mate' => 'Mary Adebayo', 'votes' => 18_750, 'state' => 'OS'],
                ['party' => 'NNPP', 'name' => 'Fatai Oyekanmi', 'running_mate' => 'Rasheed Adeleke', 'votes' => 0, 'state' => 'OS'],
            ]
        );

        $this->seedPresidentialElection(
            $sources,
            '2027-presidential-election',
            '2027 Presidential Election',
            '2027-01-16',
            ElectionStatus::Upcoming,
            'inec-upcoming-elections',
            'Scheduled for 16 January 2027 by INEC. Candidate, polling-unit and result data will be published only after official verification.',
        );
    }

    private function seedGovernorshipCandidates(
        $sources,
        string $slug,
        string $name,
        ElectionType $type,
        string $date,
        ElectionStatus $status,
        string $sourceKey,
        string $description,
        ?int $totalUnits,
        array $candidates
    ): void {
        $candidateStateCodes = collect($candidates)->pluck('state')->filter()->unique();
        $stateId = $candidateStateCodes->count() === 1
            ? State::query()->where('code', $candidateStateCodes->first())->value('id')
            : null;

        $election = Election::query()->updateOrCreate(
            ['slug' => $slug],
            [
                'name' => $name,
                'type' => $type,
                'state_id' => $stateId,
                'election_date' => $date,
                'status' => $status,
                'data_source_id' => $sources[$sourceKey] ?? null,
                'description' => $description,
                'is_demo' => false,
                'total_units' => $totalUnits,
            ],
        );

        foreach ($candidates as $candidate) {
            $party = Party::query()->where('acronym', $candidate['party'])->firstOrFail();
            $state = $candidate['state'] ? State::query()->where('code', $candidate['state'])->firstOrFail() : null;

            ElectionCandidate::query()->updateOrCreate(
                [
                    'election_id' => $election->id,
                    'party_id' => $party->id,
                    'state_id' => $state?->id,
                ],
                [
                    'name' => $candidate['name'],
                    'slug' => Str::slug($candidate['name']),
                    'running_mate' => $candidate['running_mate'],
                    'declared_votes' => $candidate['votes'],
                    'results_source_id' => $sources['guardian-2023-declaration'] ?? null,
                    'is_demo' => $candidate['demo'] ?? false,
                ],
            );
        }
    }

    private function seedPresidentialElection(
        $sources,
        string $slug,
        string $name,
        string $date,
        ElectionStatus $status,
        string $sourceKey,
        string $description
    ): void {
        Election::query()->updateOrCreate(
            ['slug' => $slug],
            [
                'name' => $name,
                'type' => ElectionType::Presidential,
                'election_date' => $date,
                'status' => $status,
                'data_source_id' => $sources[$sourceKey] ?? null,
                'description' => $description,
                'is_demo' => false,
            ],
        );
    }
}
