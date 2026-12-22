<?php

namespace Tests\Feature;

use App\Enums\DonationStatus;
use App\Enums\ElectionStatus;
use App\Models\CandidatePhoto;
use App\Models\Donation;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\Party;
use App\Models\Poll;
use App\Models\PollOption;
use App\Models\PollVote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PlannedFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private function openPoll(): Poll
    {
        $poll = Poll::create([
            'title' => 'Coverage priorities',
            'slug' => 'coverage-priorities',
            'description' => 'Demo poll.',
            'status' => 'open',
            'is_demo' => true,
        ]);
        PollOption::create(['poll_id' => $poll->id, 'label' => 'Faster reporting', 'sort_order' => 0]);
        PollOption::create(['poll_id' => $poll->id, 'label' => 'Better transparency', 'sort_order' => 1]);

        return $poll->fresh();
    }

    public function test_civic_poll_page_lists_poll_and_records_one_vote_per_device(): void
    {
        $poll = $this->openPoll();
        $option = $poll->options()->firstOrFail();

        $this->get('/civicpolls')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('civicpolls')
                ->where('polls.0.title', 'Coverage priorities')
                ->where('polls.0.accepting_votes', true),
            );

        $this->post("/civicpolls/{$poll->slug}/vote", ['poll_option_id' => $option->id])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame(1, PollVote::query()->where('poll_id', $poll->id)->count());

        // Second vote from the same session is rejected.
        $this->post("/civicpolls/{$poll->slug}/vote", ['poll_option_id' => $option->id])
            ->assertSessionHasErrors('poll_option_id');
        $this->assertSame(1, PollVote::query()->where('poll_id', $poll->id)->count());
    }

    public function test_closed_poll_rejects_votes(): void
    {
        $poll = Poll::create([
            'title' => 'Closed poll',
            'slug' => 'closed-poll',
            'status' => 'closed',
            'is_demo' => true,
        ]);
        $option = PollOption::create(['poll_id' => $poll->id, 'label' => 'Only option', 'sort_order' => 0]);

        $this->post("/civicpolls/{$poll->slug}/vote", ['poll_option_id' => $option->id])
            ->assertSessionHasErrors('poll_option_id');
        $this->assertSame(0, PollVote::query()->count());
    }

    public function test_election_export_csv_and_json_carry_standings_with_provenance(): void
    {
        $election = Election::factory()->create([
            'status' => ElectionStatus::Declared,
            'slug' => 'export-test-election',
        ]);
        $apm = Party::factory()->create(['name' => 'Allied Peoples Movement', 'acronym' => 'APM']);
        $apc = Party::factory()->create(['name' => 'All Progressives Congress', 'acronym' => 'APC']);
        ElectionCandidate::factory()->create([
            'election_id' => $election->id,
            'party_id' => $apm->id,
            'name' => 'APM Flag Bearer',
            'declared_votes' => 1000,
        ]);
        ElectionCandidate::factory()->create([
            'election_id' => $election->id,
            'party_id' => $apc->id,
            'name' => 'APC Flag Bearer',
            'declared_votes' => 500,
        ]);

        $csv = $this->get("/elections/{$election->slug}/export.csv")->assertOk();
        $csv->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $body = $csv->streamedContent();
        $this->assertStringContainsString('APM Flag Bearer', $body);
        $this->assertStringContainsString('position,candidate', $body);

        $json = $this->get("/elections/{$election->slug}/export.json")->assertOk();
        $json->assertJsonPath('basis', 'declared')
            ->assertJsonPath('leader.name', 'APM Flag Bearer')
            ->assertJsonPath('candidates.0.name', 'APM Flag Bearer')
            ->assertJsonPath('citation', fn (string $citation) => str_contains($citation, 'APM Realtime Election Intelligence Tracking System'));
    }

    public function test_for_media_simulate_and_candidate_photos_pages_render(): void
    {
        $election = Election::factory()->create(['status' => ElectionStatus::Live, 'slug' => 'media-test-election']);

        $this->get('/for-media')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('for-media')->where('elections.0.slug', 'media-test-election'));

        $this->get('/simulate')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('simulate'));

        $this->get('/candidate-photos')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('candidate-photos')
                ->where('photos', [])
                ->where('candidates_with_photos', 0),
            );

        $candidate = ElectionCandidate::factory()->create(['election_id' => $election->id]);
        CandidatePhoto::create([
            'election_candidate_id' => $candidate->id,
            'path' => 'https://example.org/photos/candidate.jpg',
            'credit' => 'Test Photographer',
            'license' => 'CC BY 4.0',
            'source_url' => 'https://example.org/source',
            'is_approved' => true,
        ]);

        $this->get('/candidate-photos')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('photos.0.credit', 'Test Photographer')
                ->where('candidates_with_photos', 1),
            );
    }

    public function test_donation_pledge_is_recorded_without_charge_and_listed_transparently(): void
    {
        $this->post('/donate', [
            'donor_name' => 'Ada Lovelace',
            'email' => 'ada@example.org',
            'amount_naira' => 5000,
            'method' => 'bank_transfer',
            'message' => 'For faster reporting.',
        ])->assertRedirect(route('donate.create'));

        $donation = Donation::query()->firstOrFail();
        $this->assertSame(500000, $donation->amount_kobo);
        $this->assertSame(DonationStatus::Pledged, $donation->status);
        $this->assertNull($donation->paid_at);

        $this->post('/donate', [
            'email' => 'anon@example.org',
            'amount_naira' => 1000,
            'is_anonymous' => true,
        ])->assertRedirect(route('donate.create'));

        $this->get('/donate')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('donate')
                ->where('totals.pledged_count', 2)
                ->where('totals.pledged_kobo', 600000)
                ->where('recentPledges.0.donor_name', 'Anonymous'),
            );

        $this->post('/donate', [
            'email' => 'small@example.org',
            'amount_naira' => 50,
            'is_anonymous' => true,
        ])->assertSessionHasErrors('amount_naira');
    }
}
