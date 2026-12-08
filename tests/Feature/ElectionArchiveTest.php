<?php

namespace Tests\Feature;

use App\Enums\ElectionStatus;
use App\Models\DataSource;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\Party;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ElectionArchiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_archive_lists_elections_with_status_counts(): void
    {
        Election::factory()->archived()->create([
            'name' => 'Archived race',
            'slug' => 'archived-race',
            'election_date' => '2023-02-25',
            'is_demo' => true,
        ]);

        Election::factory()->create([
            'name' => 'Upcoming race',
            'slug' => 'upcoming-race',
            'status' => ElectionStatus::Upcoming,
            'election_date' => '2027-02-06',
            'is_demo' => true,
        ]);

        $this->get(route('elections.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('elections/index')
                ->where('filter', 'all')
                ->where('counts.total', 2)
                ->where('counts.upcoming', 1)
                ->where('counts.archived', 1)
                ->has('elections.data', 2)
                ->where('elections.data.0.slug', 'upcoming-race')
                ->where('elections.data.1.slug', 'archived-race')
                ->where('elections.total', 2));
    }

    public function test_archive_filters_by_status(): void
    {
        Election::factory()->archived()->create([
            'slug' => 'archived-race',
            'election_date' => '2023-02-25',
            'is_demo' => true,
        ]);

        Election::factory()->create([
            'slug' => 'upcoming-race',
            'status' => ElectionStatus::Upcoming,
            'election_date' => '2027-02-06',
            'is_demo' => true,
        ]);

        $this->get(route('elections.index', ['status' => 'archived']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filter', 'archived')
                ->where('counts.total', 2)
                ->has('elections.data', 1)
                ->where('elections.data.0.slug', 'archived-race')
                ->where('elections.total', 1));
    }

    public function test_unknown_status_filter_falls_back_to_all(): void
    {
        Election::factory()->archived()->create(['slug' => 'only-race', 'is_demo' => true]);

        $this->get(route('elections.index', ['status' => 'bogus']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filter', 'all')
                ->has('elections.data', 1));
    }

    public function test_detail_lists_candidates_in_vote_order_with_share_and_source(): void
    {
        $source = DataSource::factory()->official()->create(['name' => 'Official dataset']);

        $election = Election::factory()->archived()->create([
            'name' => 'Test presidential race',
            'slug' => 'test-presidential',
            'valid_votes' => 1000,
            'registered_voters' => 2000,
            'accredited_voters' => 500,
            'total_units' => 100,
            'reporting_units' => 50,
            'data_source_id' => $source->id,
            'is_demo' => true,
        ]);

        $alphaParty = Party::factory()->create(['name' => 'Alpha Party', 'acronym' => 'ALP', 'color' => '#123456']);
        $betaParty = Party::factory()->create(['name' => 'Beta Party', 'acronym' => 'BET', 'color' => '#654321']);

        ElectionCandidate::factory()->for($election)->for($alphaParty)->withVotes(600)->create([
            'name' => 'Alpha Candidate',
            'results_source_id' => $source->id,
            'is_demo' => true,
        ]);

        ElectionCandidate::factory()->for($election)->for($betaParty)->withVotes(400)->create([
            'name' => 'Beta Candidate',
            'results_source_id' => $source->id,
            'is_demo' => true,
        ]);

        ElectionCandidate::factory()->for($election)->for($betaParty)->create([
            'name' => 'Zero Candidate',
            'declared_votes' => null,
            'is_demo' => true,
        ]);

        $this->get(route('elections.show', $election->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('elections/show')
                ->where('election.slug', 'test-presidential')
                ->where('election.leader.name', 'Alpha Candidate')
                ->where('election.leader.party', 'ALP')
                ->where('election.leader.votes', 600)
                ->where('election.leader.share', 60)
                ->where('election.margin', 200)
                ->where('election.metrics.turnout', 25)
                ->where('election.metrics.reporting', 50)
                ->has('candidates', 3)
                ->where('candidates.0.name', 'Alpha Candidate')
                ->where('candidates.0.position', 1)
                ->where('candidates.0.party.acronym', 'ALP')
                ->where('candidates.0.source.name', 'Official dataset')
                ->where('candidates.1.name', 'Beta Candidate')
                ->where('candidates.1.position', 2)
                ->where('candidates.2.name', 'Zero Candidate')
                ->where('candidates.2.position', null)
                ->where('source.reliability_label', 'Official source'));
    }

    public function test_detail_without_imported_results_returns_empty_standings(): void
    {
        $election = Election::factory()->create([
            'slug' => 'upcoming-race',
            'status' => ElectionStatus::Upcoming,
            'is_demo' => true,
        ]);

        $this->get(route('elections.show', $election->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('candidates', 0)
                ->where('election.leader', null)
                ->where('election.margin', null));
    }

    public function test_demo_records_are_hidden_when_demo_mode_is_off(): void
    {
        config()->set('transparency.demo_mode', false);

        Election::factory()->archived()->create([
            'slug' => 'real-race',
            'election_date' => '2023-02-25',
            'is_demo' => false,
        ]);

        Election::factory()->archived()->create([
            'slug' => 'demo-race',
            'election_date' => '2023-02-26',
            'is_demo' => true,
        ]);

        $this->get(route('elections.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('counts.total', 1)
                ->has('elections.data', 1)
                ->where('elections.data.0.slug', 'real-race')
                ->where('elections.total', 1));

        $this->get(route('elections.show', 'real-race'))->assertOk();
        $this->get(route('elections.show', 'demo-race'))->assertNotFound();
    }

    public function test_home_features_the_latest_declared_election(): void
    {
        $older = Election::factory()->archived()->create([
            'name' => 'Older race',
            'slug' => 'older-race',
            'election_date' => '2023-02-25',
            'valid_votes' => 1000,
            'is_demo' => true,
        ]);

        $newer = Election::factory()->archived()->create([
            'name' => 'Newer race',
            'slug' => 'newer-race',
            'election_date' => '2025-02-25',
            'valid_votes' => 2000,
            'is_demo' => true,
        ]);

        ElectionCandidate::factory()->for($older)->withVotes(600)->create(['is_demo' => true]);
        ElectionCandidate::factory()->for($newer)->withVotes(1500)->create(['name' => 'Latest winner', 'is_demo' => true]);


        $this->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('home')
                ->where('presidency.election.slug', 'newer-race')
                ->has('presidency.standings', 1)
                ->where('presidency.standings.0.name', 'Latest winner')
                ->where('presidency.standings.0.share', 75)
                ->where('archive.total', 2)
                ->where('archive.archived', 2));
    }
}

