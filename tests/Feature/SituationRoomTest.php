<?php

namespace Tests\Feature;

use App\Models\Election;
use App\Models\ResultSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SituationRoomTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/situation-room')->assertRedirect('/login');
    }

    public function test_viewers_are_forbidden(): void
    {
        $viewer = User::factory()->create();

        $this->actingAs($viewer)->get('/situation-room')->assertForbidden();
    }

    public function test_analyst_can_open_an_empty_queue(): void
    {
        $analyst = User::factory()->analyst()->create();

        $this->actingAs($analyst)
            ->get('/situation-room')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('situation-room/index')
                ->where('stats.total', 0)
                ->where('stats.pending', 0)
                ->where('recentSubmissions', [])
            );
    }

    public function test_queue_reflects_submission_statuses_and_recent_rows(): void
    {
        $admin = User::factory()->admin()->create();
        $election = Election::factory()->create(['name' => 'Lagos Governorship Election']);
        $pending = ResultSubmission::factory()->create(['election_id' => $election->id]);
        $verified = ResultSubmission::factory()->verified()->create(['election_id' => $election->id]);

        $this->actingAs($admin)
            ->get('/situation-room')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('situation-room/index')
                ->where('stats.total', 2)
                ->where('stats.pending', 1)
                ->where('stats.verified', 1)
                ->has('recentSubmissions', 2)
                ->where('recentSubmissions.0.reference', $verified->reference)
                ->where('recentSubmissions.0.election', 'Lagos Governorship Election')
                ->where('recentSubmissions.1.reference', $pending->reference)
                ->where('recentSubmissions.1.election', 'Lagos Governorship Election')
            );
    }

    public function test_suspended_user_is_blocked_before_situation_room_access(): void
    {
        $admin = User::factory()->admin()->suspended()->create();

        $this->actingAs($admin)
            ->get('/situation-room')
            ->assertRedirect('/login');
    }
}
