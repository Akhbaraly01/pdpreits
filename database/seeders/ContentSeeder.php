<?php

namespace Database\Seeders;

use App\Enums\PollStatus;
use App\Models\Faq;
use App\Models\MediaCitation;
use App\Models\Poll;
use App\Models\PollOption;
use App\Models\Setting;
use Illuminate\Database\Seeder;

class ContentSeeder extends Seeder
{
    public function run(): void
    {
        $citations = [
            [
                'outlet' => 'Independent National Electoral Commission',
                'title' => 'IReV portal — 2023 Presidential Election',
                'url' => 'https://irev.inecnigeria.org/pres/elections/63f8f25b594e164f8146a213?type=pres',
                'published_at' => '2023-02-25',
                'excerpt' => 'Official polling-unit result viewing portal for the 2023 presidential election.',
                'sort_order' => 1,
            ],
            [
                'outlet' => 'Independent National Electoral Commission',
                'title' => 'Upcoming elections timetable',
                'url' => 'https://wp1.inecnigeria.org/upcoming-elections/',
                'published_at' => null,
                'excerpt' => 'Ekiti 2026, Osun 2026 and the 2027 general election dates.',
                'sort_order' => 2,
            ],
            [
                'outlet' => 'The Guardian Nigeria',
                'title' => 'INEC declares Bola Tinubu winner of 2023 presidential election',
                'url' => 'https://guardian.ng/news/inec-declares-bola-tinubu-winner-of-2023-presidential-election/',
                'published_at' => '2023-03-01',
                'excerpt' => 'Declared national vote totals for the four leading candidates.',
                'sort_order' => 3,
            ],
            [
                'outlet' => 'BBC News',
                'title' => 'Nigeria election results 2023',
                'url' => 'https://www.bbc.co.uk/news/resources/idt-9ff664e9-8cf9-4948-93e5-3268debcee1b',
                'published_at' => '2023-03-01',
                'excerpt' => 'Candidate vote shares and the constitutional first-round threshold.',
                'sort_order' => 4,
            ],
            [
                'outlet' => 'Reuters',
                'title' => "Final results of Nigeria's presidential election",
                'url' => 'https://www.reuters.com/world/africa/results-so-far-nigerias-presidential-election-2023-02-26/',
                'published_at' => '2023-03-01',
                'excerpt' => 'Independent reporting on the final INEC tallies.',
                'sort_order' => 5,
            ],
            [
                'outlet' => 'Collata',
                'title' => 'Presidential 2023: Insights',
                'url' => 'https://collata.ng/history/president-2023/insights',
                'published_at' => '2024-12-13',
                'excerpt' => 'Cited INEC Annexure 2 turnout figures: 24,965,218 votes cast of 93,469,008 registered voters.',
                'sort_order' => 6,
            ],
            [
                'outlet' => 'Nigerian Tribune',
                'title' => 'INEC expresses readiness for Osun gov’ship election',
                'url' => 'https://tribuneonlineng.com/inec-expresses-readiness-for-osun-govship-election/',
                'published_at' => '2026-08-01',
                'excerpt' => 'INEC confirms 30 LGAs, 332 wards and 3,763 polling units for Osun 2026.',
                'sort_order' => 7,
            ],
        ];

        foreach ($citations as $citation) {
            MediaCitation::query()->updateOrCreate(
                ['url' => $citation['url']],
                $citation + ['is_active' => true],
            );
        }

        $faqs = [
            [
                'category' => 'Data and verification',
                'question' => 'Are these official INEC results?',
                'answer' => 'No. This platform aggregates polling-unit reports, publishes its verification checks and links directly to official sources. INEC is the only body that can declare official election results, and its published figures take precedence over anything shown here.',
                'sort_order' => 1,
            ],
            [
                'category' => 'Data and verification',
                'question' => 'How are polling-unit reports verified?',
                'answer' => 'Every submission is checked for arithmetic consistency, party and unit identity, evidence integrity, duplicate reporting and provenance. Reports that fail a check remain visible with their status and are not counted as verified results.',
                'sort_order' => 2,
            ],
            [
                'category' => 'Data and verification',
                'question' => 'What does the 25% threshold mean?',
                'answer' => 'To win a presidential election in the first round, a candidate needs the highest number of votes nationwide and at least 25% of the votes cast in two-thirds of the 36 states and the Federal Capital Territory.',
                'sort_order' => 3,
            ],
            [
                'category' => 'Independence',
                'question' => 'Is this platform affiliated with INEC or a political party?',
                'answer' => 'No. It is an independent civic technology project. It does not accept instructions from INEC, any party or any candidate on how results are displayed or verified.',
                'sort_order' => 4,
            ],
            [
                'category' => 'Corrections',
                'question' => 'What happens when a published figure is wrong?',
                'answer' => 'Corrections are versioned and audited. The original evidence is retained, the change is attributed to a reviewer, and the public correction log records what changed and why. Material errors are disclosed rather than silently overwritten.',
                'sort_order' => 5,
            ],
            [
                'category' => 'Civic polls',
                'question' => 'Are civic polls scientific surveys?',
                'answer' => 'No. Civic polls are informal, self-selected opinion exercises. They are labelled separately from official results, never presented as vote counts, and are not used to project any election outcome.',
                'sort_order' => 6,
            ],
            [
                'category' => 'Funding',
                'question' => 'How is the platform funded?',
                'answer' => 'Through disclosed donations and pledges. The funding ledger records contributions, and donation data is kept separate from result data so no funder can influence verification.',
                'sort_order' => 7,
            ],
            [
                'category' => 'Privacy',
                'question' => 'What personal data is collected from volunteers and donors?',
                'answer' => 'Only what is needed to operate the service: contact details for volunteers, pledge records for donors, and minimal technical data for security. Precise location is collected only with explicit consent. Personal data is never sold.',
                'sort_order' => 8,
            ],
        ];

        foreach ($faqs as $faq) {
            Faq::query()->updateOrCreate(
                ['question' => $faq['question']],
                $faq + ['is_active' => true],
            );
        }

        Setting::set('brand.name', 'Transparency');
        Setting::set('brand.tagline', 'Independent election intelligence for Nigeria');
        Setting::set('support.email', config('transparency.support_email', 'support@localhost.test'));
        Setting::set('donations.mode', 'pledge');
        Setting::set('donations.enabled', true);
        Setting::set('polls.require_fingerprint', true);
        Setting::set('verification.min_checks', 5);

        $poll = Poll::query()->updateOrCreate(
            ['slug' => '2027-priorities'],
            [
                'title' => 'What should decide your vote in 2027?',
                'description' => 'An informal civic poll. It is not a scientific survey, not a projection and not an election result.',
                'methodology_url' => '/methodology#civic-polls',
                'status' => PollStatus::Open,
                'starts_at' => now(),
                'ends_at' => now()->addDays(90),
                'is_demo' => true,
            ],
        );

        $options = [
            'Economy and jobs',
            'Security and safety',
            'Education',
            'Health care',
            'Electricity and infrastructure',
            'Corruption and accountability',
        ];

        foreach ($options as $index => $label) {
            PollOption::query()->updateOrCreate(
                ['poll_id' => $poll->id, 'label' => $label],
                ['sort_order' => $index + 1],
            );
        }
    }
}
