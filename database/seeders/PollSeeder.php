<?php

namespace Database\Seeders;

use App\Enums\PollStatus;
use App\Models\Poll;
use App\Models\PollOption;
use Illuminate\Database\Seeder;

/**
 * Demo civic opinion poll (REQ-POLL-01). A sounding only — never linked
 * to any election standings or aggregation.
 */
class PollSeeder extends Seeder
{
    public function run(): void
    {
        $poll = Poll::query()->updateOrCreate(
            ['slug' => 'apm-reits-coverage-priorities'],
            [
                'title' => 'Which election-coverage improvement matters most?',
                'description' => 'APM REITS is a demo opinion poll: tell us where realtime election tracking should improve first. Results update live and are labelled as opinion — never as election results.',
                'methodology_url' => '/faq',
                'status' => PollStatus::Open->value,
                'starts_at' => null,
                'ends_at' => null,
                'is_demo' => true,
            ],
        );

        $options = [
            'Faster polling-unit reporting',
            'Stronger collation transparency',
            'Better voter education',
            'Faster evidence verification',
        ];

        foreach ($options as $index => $label) {
            PollOption::query()->firstOrCreate(
                ['poll_id' => $poll->id, 'label' => $label],
                ['sort_order' => $index, 'candidate_name' => null, 'party_id' => null],
            );
        }
    }
}
