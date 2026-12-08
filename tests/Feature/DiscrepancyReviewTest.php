<?php

namespace Tests\Feature;

use App\Enums\DiscrepancyStatus;
use App\Enums\UserRole;
use App\Models\DiscrepancyReport;
use App\Models\Election;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DiscrepancyReviewTest extends TestCase
{
    use RefreshDatabase;

    private function report(): DiscrepancyReport
    {
        return DiscrepancyReport::create([
            'election_id' => Election::factory()->create()->id,
            'reported_by_name' => 'Field Observer',
            'reported_by_email' => 'observer@example.test',
            'description' => 'Agent tally differs from the uploaded sheet.',
            'agent_reported_votes' => ['APC' => 120, 'PDP' => 80],
            'inec_reported_votes' => ['APC' => 110, 'PDP' => 90],
            'evidence_files' => ['discrepancies/evidence/ec8a.png'],
            'status' => 'pending',
        ]);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('discrepancies.show', $this->report()))
            ->assertRedirect('/login');
    }

    public function test_viewers_can_read_but_not_review(): void
    {
        $viewer = User::factory()->create(['role' => UserRole::Viewer]);
        $report = $this->report();

        $this->actingAs($viewer)
            ->get(route('discrepancies.show', $report))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('discrepancy/show')
                ->where('report.can_review', false)
                ->where('report.can_delete', false)
                ->where('report.evidence_files.0.name', 'ec8a.png'));
    }

    public function test_analyst_can_record_a_review_decision(): void
    {
        $analyst = User::factory()->create(['role' => UserRole::AnalystAdmin]);
        $report = $this->report();

        $this->actingAs($analyst)
            ->get(route('discrepancies.show', $report))
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.can_review', true)
                ->where('report.can_delete', false));

        $this->actingAs($analyst)
            ->put(route('discrepancies.update', $report), [
                'status' => 'under_review',
                'review_notes' => 'Requested the original EC8A from the ward collation officer.',
            ])
            ->assertRedirect(route('discrepancies.show', $report))
            ->assertSessionHasNoErrors();

        $report->refresh();
        $this->assertSame(DiscrepancyStatus::UnderReview, $report->status);
        $this->assertSame($analyst->id, $report->reviewed_by);
        $this->assertNotNull($report->reviewed_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'discrepancy.updated',
            'auditable_type' => DiscrepancyReport::class,
            'auditable_id' => $report->id,
            'user_id' => $analyst->id,
        ]);
    }

    public function test_viewer_cannot_update_a_report(): void
    {
        $viewer = User::factory()->create(['role' => UserRole::Viewer]);
        $report = $this->report();

        $this->actingAs($viewer)
            ->put(route('discrepancies.update', $report), [
                'status' => 'dismissed',
            ])
            ->assertForbidden();

        $report->refresh();
        $this->assertSame(DiscrepancyStatus::Pending, $report->status);
    }

    public function test_admin_can_delete_a_report(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->report();

        $this->actingAs($admin)
            ->from(route('discrepancies.show', $report))
            ->delete(route('discrepancies.destroy', $report))
            ->assertRedirect(route('discrepancies.show', $report))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('discrepancy_reports', ['id' => $report->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'discrepancy.deleted',
            'user_id' => $admin->id,
        ]);
    }
}
