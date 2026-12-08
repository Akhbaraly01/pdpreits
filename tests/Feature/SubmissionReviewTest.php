<?php

namespace Tests\Feature;

use App\Enums\SubmissionStatus;
use App\Enums\VerificationStatus;
use App\Models\PollingUnitResult;
use App\Models\ResultSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class SubmissionReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $submission = ResultSubmission::factory()->create();

        $this->post("/situation-room/submissions/{$submission->id}/review", [
            'decision' => 'verified',
        ])->assertRedirect('/login');
    }

    public function test_viewers_cannot_review_submissions(): void
    {
        $viewer = User::factory()->create();
        $submission = ResultSubmission::factory()->create();

        $this->actingAs($viewer)
            ->post("/situation-room/submissions/{$submission->id}/review", [
                'decision' => 'verified',
            ])
            ->assertForbidden();
    }

    public function test_suspended_user_cannot_review(): void
    {
        $admin = User::factory()->admin()->suspended()->create();
        $submission = ResultSubmission::factory()->create();

        $this->actingAs($admin)
            ->post("/situation-room/submissions/{$submission->id}/review", [
                'decision' => 'verified',
            ])
            ->assertRedirect('/login');
    }

    public function test_admin_can_verify_a_pending_submission(): void
    {
        $reviewer = User::factory()->admin()->create();
        $submission = ResultSubmission::factory()->create(['submitted_by' => null]);

        PollingUnitResult::factory()->count(2)->create([
            'submission_id' => $submission->id,
            'verification_status' => VerificationStatus::Pending,
        ]);

        $response = $this->actingAs($reviewer)
            ->post("/situation-room/submissions/{$submission->id}/review", [
                'decision' => 'verified',
                'notes' => 'Cross-checked against observer tallies.',
            ]);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');

        $submission->refresh();
        $this->assertSame(SubmissionStatus::Verified, $submission->status);
        $this->assertCount(1, $submission->reviews);
        $this->assertSame('verified', $submission->reviews->first()->decision);
        $this->assertSame($reviewer->id, $submission->reviews->first()->reviewer_id);
        $this->assertNotNull($submission->reviews->first()->reviewed_at);

        $this->assertCount(2, PollingUnitResult::where('submission_id', $submission->id)
            ->where('verification_status', VerificationStatus::Verified)->get());

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'submission.verified',
            'auditable_type' => ResultSubmission::class,
            'auditable_id' => $submission->id,
            'user_id' => $reviewer->id,
        ]);
    }

    public function test_admin_can_reject_a_pending_submission_with_a_note(): void
    {
        $reviewer = User::factory()->admin()->create();
        $submission = ResultSubmission::factory()->create(['submitted_by' => null]);

        $this->actingAs($reviewer)
            ->post("/situation-room/submissions/{$submission->id}/review", [
                'decision' => 'rejected',
                'notes' => 'Tally sheet did not match the recorded votes.',
            ])
            ->assertSessionHasNoErrors();

        $submission->refresh();
        $this->assertSame(SubmissionStatus::Rejected, $submission->status);
        $this->assertSame('rejected', $submission->reviews->first()->decision);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'submission.rejected',
            'auditable_id' => $submission->id,
        ]);
    }

    public function test_rejection_requires_a_note(): void
    {
        $reviewer = User::factory()->admin()->create();
        $submission = ResultSubmission::factory()->create(['submitted_by' => null]);

        $this->actingAs($reviewer)
            ->post("/situation-room/submissions/{$submission->id}/review", [
                'decision' => 'rejected',
                'notes' => '',
            ])
            ->assertSessionHasErrors('notes');

        $submission->refresh();
        $this->assertSame(SubmissionStatus::Pending, $submission->status);
        $this->assertDatabaseMissing('verification_reviews', ['submission_id' => $submission->id]);
    }

    public function test_short_rejection_note_is_rejected(): void
    {
        $reviewer = User::factory()->admin()->create();
        $submission = ResultSubmission::factory()->create(['submitted_by' => null]);

        $this->actingAs($reviewer)
            ->post("/situation-room/submissions/{$submission->id}/review", [
                'decision' => 'rejected',
                'notes' => 'no',
            ])
            ->assertSessionHasErrors('notes');

        $submission->refresh();
        $this->assertSame(SubmissionStatus::Pending, $submission->status);
    }

    public function test_already_reviewed_submission_cannot_be_reviewed_again(): void
    {
        $reviewer = User::factory()->admin()->create();
        $submission = ResultSubmission::factory()->verified()->create(['submitted_by' => null]);
        $submission->reviews()->create([
            'reviewer_id' => $reviewer->id,
            'decision' => 'verified',
            'notes' => 'Earlier check.',
            'reviewed_at' => now(),
        ]);

        $response = $this->actingAs($reviewer)
            ->post("/situation-room/submissions/{$submission->id}/review", [
                'decision' => 'rejected',
                'notes' => 'Changing my mind.',
            ]);

        $response->assertSessionHas('error');
        $submission->refresh();
        $this->assertSame(SubmissionStatus::Verified, $submission->status);
        $this->assertCount(1, $submission->reviews);
    }

    public function test_reviewers_cannot_review_their_own_submissions(): void
    {
        $reviewer = User::factory()->admin()->create();
        $submission = ResultSubmission::factory()->create(['submitted_by' => $reviewer->id]);

        $this->actingAs($reviewer)
            ->post("/situation-room/submissions/{$submission->id}/review", [
                'decision' => 'verified',
                'notes' => 'Own work.',
            ])
            ->assertForbidden();

        $submission->refresh();
        $this->assertSame(SubmissionStatus::Pending, $submission->status);
    }

    public function test_demo_submissions_cannot_be_reviewed_outside_demo_mode(): void
    {
        Config::set('transparency.demo_mode', false);
        $reviewer = User::factory()->admin()->create();
        $submission = ResultSubmission::factory()->create(['submitted_by' => null, 'is_demo' => true]);

        $this->actingAs($reviewer)
            ->post("/situation-room/submissions/{$submission->id}/review", [
                'decision' => 'verified',
            ])
            ->assertForbidden();

        $submission->refresh();
        $this->assertSame(SubmissionStatus::Pending, $submission->status);
    }

    public function test_index_exposes_review_actions_and_reviews(): void
    {
        $reviewer = User::factory()->admin()->create();
        $submission = ResultSubmission::factory()->verified()->create(['submitted_by' => null]);
        $submission->reviews()->create([
            'reviewer_id' => $reviewer->id,
            'decision' => 'verified',
            'notes' => 'Looks right.',
            'reviewed_at' => now(),
        ]);

        $this->actingAs($reviewer)
            ->get('/situation-room')
            ->assertInertia(fn ($page) => $page
                ->component('situation-room/index')
                ->where('capabilities.verify', true)
                ->where('recentSubmissions.0.reference', $submission->reference)
                ->where('recentSubmissions.0.can_review', false)
                ->where('recentSubmissions.0.review.decision', 'verified')
                ->where('recentSubmissions.0.review.reviewer', $reviewer->name)
            );
    }
}
