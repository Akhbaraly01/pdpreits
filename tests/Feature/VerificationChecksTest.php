<?php

namespace Tests\Feature;

use App\Enums\ElectionStatus;
use App\Enums\UserRole;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\EvidenceFile;
use App\Models\Lga;
use App\Models\Party;
use App\Models\PollingUnit;
use App\Models\PollingUnitResult;
use App\Models\ResultSubmission;
use App\Models\State;
use App\Models\User;
use App\Models\VerificationReview;
use App\Models\Ward;
use App\Services\VerificationCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VerificationChecksTest extends TestCase
{
    use RefreshDatabase;

    private Election $election;

    private PollingUnit $pu;

    private Party $party;

    private User $verifier;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $state = State::factory()->create(['name' => 'Bauchi', 'code' => 'BA']);
        $lga = Lga::factory()->create(['state_id' => $state->id]);
        $ward = Ward::factory()->create(['lga_id' => $lga->id]);
        $this->pu = PollingUnit::factory()->create([
            'ward_id' => $ward->id,
            'code' => 'BA-VC-001',
            'registered_voters' => 500,
        ]);

        $this->party = Party::factory()->create(['name' => 'Allied Peoples Movement', 'acronym' => 'APM']);
        $this->election = Election::factory()->create([
            'status' => ElectionStatus::Live,
            'state_id' => $state->id,
        ]);
        ElectionCandidate::factory()->create([
            'election_id' => $this->election->id,
            'party_id' => $this->party->id,
            'state_id' => $state->id,
        ]);

        $this->verifier = User::factory()->create([
            'role' => UserRole::StateAdmin->value,
            'status' => 'active',
            'state_id' => $state->id,
        ]);
        $this->agent = User::factory()->create([
            'role' => UserRole::Agent->value,
            'status' => 'active',
            'state_id' => $state->id,
            'lga_id' => $lga->id,
            'ward_id' => $ward->id,
            'polling_unit_id' => $this->pu->id,
        ]);
    }

    private function submission(array $overrides = []): ResultSubmission
    {
        return ResultSubmission::create([
            'election_id' => $this->election->id,
            'polling_unit_id' => $this->pu->id,
            'box_number' => '01',
            'submitted_by' => $this->agent->id,
            'status' => 'pending',
            'registered_voters' => 500,
            'accredited_voters' => 300,
            'ballot_papers_issued' => 315,
            'unused_ballot_papers' => 15,
            'spoiled_ballot_papers' => 5,
            'rejected_votes' => 5,
            'total_valid_votes' => 290,
            'total_used_ballot_papers' => 300,
            'presiding_officer_name' => 'Test Presiding Officer',
            'result_announced_at' => now(),
            'reported_at' => now(),
            ...$overrides,
        ]);
    }

    private function addVotes(ResultSubmission $submission, int $votes = 290): void
    {
        PollingUnitResult::create([
            'election_id' => $this->election->id,
            'polling_unit_id' => $this->pu->id,
            'box_number' => '01',
            'party_id' => $this->party->id,
            'submission_id' => $submission->id,
            'votes' => $votes,
            'verification_status' => 'pending',
            'reported_at' => now(),
        ]);
    }

    private function addEvidence(ResultSubmission $submission): void
    {
        EvidenceFile::create([
            'submission_id' => $submission->id,
            'uploaded_by' => $this->agent->id,
            'disk' => 'local',
            'path' => 'evidence/checks-test.pdf',
            'original_name' => 'ec8a.pdf',
            'mime_type' => 'application/pdf',
            'size' => 1024,
            'sha256' => hash('sha256', 'checks-test'),
            'captured_at' => now(),
            'is_public' => false,
        ]);
    }

    public function test_service_passes_all_five_checks_for_a_complete_submission(): void
    {
        $submission = $this->submission();
        $this->addVotes($submission);
        $this->addEvidence($submission);

        $checks = app(VerificationCheckService::class)->forSubmission($submission);

        $this->assertSame(['completeness', 'arithmetic', 'turnout', 'evidence', 'cross_source'], array_keys($checks));
        foreach ($checks as $name => $check) {
            $this->assertTrue($check['passed'], "Check {$name} should pass: {$check['detail']}");
        }
    }

    public function test_service_flags_arithmetic_evidence_and_turnout_failures(): void
    {
        $submission = $this->submission(['accredited_voters' => 999]);
        $this->addVotes($submission, 100); // candidate sum != total_valid_votes (290)

        $checks = app(VerificationCheckService::class)->forSubmission($submission);

        $this->assertFalse($checks['arithmetic']['passed']);
        $this->assertFalse($checks['evidence']['passed']);
        $this->assertFalse($checks['turnout']['passed']);
        $this->assertTrue($checks['completeness']['passed']);
    }

    public function test_review_persists_computed_checks(): void
    {
        $submission = $this->submission();
        $this->addVotes($submission);
        $this->addEvidence($submission);

        $this->actingAs($this->verifier)
            ->post("/situation-room/submissions/{$submission->id}/review", ['decision' => 'verified'])
            ->assertRedirect();

        $review = VerificationReview::query()->where('submission_id', $submission->id)->firstOrFail();
        $this->assertSame(['completeness', 'arithmetic', 'turnout', 'evidence', 'cross_source'], array_keys($review->checks));
        $this->assertTrue($review->checks['arithmetic']['passed']);
        $this->assertTrue($review->checks['evidence']['passed']);
    }
}
