<?php

namespace Database\Seeders;

use App\Models\DataSource;
use Illuminate\Database\Seeder;

class DataSourceSeeder extends Seeder
{
    public function run(): void
    {
        $sources = [
            [
                'key' => 'inec-irev-2023-presidential',
                'name' => 'INEC IReV — 2023 Presidential Election',
                'publisher' => 'Independent National Electoral Commission',
                'url' => 'https://irev.inecnigeria.org/pres/elections/63f8f25b594e164f8146a213?type=pres',
                'published_at' => '2023-02-25',
                'reliability' => 'official',
                'notes' => 'Official result-viewing portal. Lists 176,846 polling units and 167,443 uploaded results (94.68%) at retrieval.',
            ],
            [
                'key' => 'inec-upcoming-elections',
                'name' => 'INEC — Upcoming elections timetable',
                'publisher' => 'Independent National Electoral Commission',
                'url' => 'https://wp1.inecnigeria.org/upcoming-elections/',
                'published_at' => null,
                'reliability' => 'official',
                'notes' => 'Lists Ekiti governorship (20 June 2026), Osun governorship (15 August 2026), and the 2027 general elections (16 January and 6 February 2027).',
            ],
            [
                'key' => 'inec-2026-off-cycle',
                'name' => 'INEC — 2026 Off-Cycle Election Update',
                'publisher' => 'Independent National Electoral Commission',
                'url' => 'https://inecnigeria.org/elections/off-cycle-2026',
                'published_at' => null,
                'reliability' => 'official',
                'notes' => 'Official statutory publications and notices for the Ekiti and Osun 2026 governorship elections, including 2,445 polling units in Ekiti.',
            ],
            [
                'key' => 'inec-2023-report',
                'name' => 'INEC Report of the 2023 General Election (Annexure 2)',
                'publisher' => 'Independent National Electoral Commission',
                'url' => 'https://collata.ng/history/president-2023/insights',
                'published_at' => '2023-03-01',
                'reliability' => 'verified',
                'notes' => 'Secondary citation of INEC Annexure 2: 24,965,218 votes cast of 93,469,008 registered voters (26.7% turnout); 24,025,940 valid votes.',
            ],
            [
                'key' => 'guardian-2023-declaration',
                'name' => 'INEC declares Bola Tinubu winner of 2023 presidential election',
                'publisher' => 'The Guardian Nigeria',
                'url' => 'https://guardian.ng/news/inec-declares-bola-tinubu-winner-of-2023-presidential-election/',
                'published_at' => '2023-03-01',
                'reliability' => 'verified',
                'notes' => 'Reports the declared totals: Tinubu 8,794,726; Atiku 6,984,520; Obi 6,101,533; Kwankwaso 1,496,687.',
            ],
            [
                'key' => 'bbc-2023-results',
                'name' => 'Nigeria election results 2023',
                'publisher' => 'BBC News',
                'url' => 'https://www.bbc.co.uk/news/resources/idt-9ff664e9-8cf9-4948-93e5-3268debcee1b',
                'published_at' => '2023-03-01',
                'reliability' => 'verified',
                'notes' => 'Reports candidate shares and the 25% in two-thirds of states plus FCT first-round requirement.',
            ],
            [
                'key' => 'tribune-osun-2026-readiness',
                'name' => 'INEC expresses readiness for Osun gov’ship election',
                'publisher' => 'Nigerian Tribune',
                'url' => 'https://tribuneonlineng.com/inec-expresses-readiness-for-osun-govship-election/',
                'published_at' => '2026-08-01',
                'reliability' => 'verified',
                'notes' => 'Cites INEC: 30 LGAs, 332 registration areas and 3,763 polling units for the 15 August 2026 Osun governorship election.',
            ],
            [
                'key' => 'inec-2027-governorship-final-candidates',
                'name' => 'INEC 2027 Governorship Final List of Candidates',
                'publisher' => 'Independent National Electoral Commission',
                'url' => 'https://www.inecnigeria.org/press/updated-final-list-of-candidates-for-2027-governorship-election',
                'published_at' => null,
                'retrieved_at' => '2026-12-06 03:13:56',
                'checksum' => 'f8ddf30e4c374cc4ac5c27e3daf1357ca0f9df6dc83af669496e63fea593d1e3',
                'reliability' => 'official',
                'notes' => 'Verified against the 28 official state PDFs: 446 official rows, 445 importable candidates, 4 unverified extras excluded, 1 Kano NDC placeholder excluded, 1 Plateau name correction, and 1 Delta YP-to-YPP alias. See data/inec-final-lists/verification-report.json.',
            ],
            [
                'key' => 'apm-2027-candidates',
                'name' => 'APM 2027 Candidate and Race Dataset',
                'publisher' => 'APM Realtime Election Intelligence Tracking System',
                'url' => null,
                'published_at' => null,
                'retrieved_at' => '2026-12-06 00:24:41',
                'checksum' => 'a6660197a625b611436d3ee22e06a0afab9bc958ab46a2939e3afb4cdf8359fa',
                'reliability' => 'unverified',
                'notes' => 'Candidate and race records curated by APM REITS. APM REITS is independent of INEC and every party; INEC declares the official result. Senate, House of Representatives and State Assembly records are not verified against INEC final lists.',
            ],
            [
                'key' => 'inec-states-and-fct',
                'name' => 'INEC — 36 States and the Federal Capital Territory',
                'publisher' => 'Independent National Electoral Commission',
                'url' => 'https://inecnigeria.org/',
                'published_at' => null,
                'reliability' => 'official',
                'notes' => 'Official state and FCT identity used to anchor the hierarchy. The 46 Ekiti and Osun LGAs referenced in the 2026 off-cycle notices are also attributed to this reference.',
            ],
            [
                'key' => 'apm-geography-capture',
                'name' => 'APM Ward and Polling Unit Geography Capture',
                'publisher' => 'APM Realtime Election Intelligence Tracking System',
                'url' => null,
                'published_at' => null,
                'reliability' => 'unverified',
                'notes' => 'Ward and polling-unit geography curated by APM REITS. The polling-unit count matches the official INEC 2023 IReV inventory (176,846), but APM REITS is independent of INEC and these rows are not an official 2027 voter register.',
            ],
            [
                'key' => 'platform-demo-seed',
                'name' => 'APM REITS demonstration seed',
                'publisher' => 'APM Realtime Election Intelligence Tracking System',
                'url' => null,
                'published_at' => null,
                'reliability' => 'unverified',
                'notes' => 'Deterministic synthetic polling-unit submissions and results used only for demonstrations. Every row is marked is_demo=true and is hidden unless APP_DEMO_MODE is enabled. These are not real votes and never declare a winner.',
            ],
            [
                'key' => 'platform-user-upload',
                'name' => 'APM REITS user-submitted result',
                'publisher' => 'APM Realtime Election Intelligence Tracking System',
                'url' => null,
                'published_at' => null,
                'reliability' => 'community',
                'notes' => 'A result submission uploaded by an authenticated accredited observer. The submitting user, polling unit, box and evidence files identify its provenance; verification status is tracked separately.',
            ],
        ];

        foreach ($sources as $source) {
            DataSource::query()->updateOrCreate(
                ['key' => $source['key']],
                $source + ['retrieved_at' => now()],
            );
        }
    }
}
