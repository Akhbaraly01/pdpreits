<?php

namespace App\Http\Controllers;

use App\Enums\SubmissionStatus;
use App\Models\EvidenceFile;
use App\Models\ResultSubmission;
use App\Support\AgentScope;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SituationRoomController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $statusCounts = AgentScope::scopeSubmissions(ResultSubmission::query(), $user)
            ->visible()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $recent = AgentScope::scopeSubmissions(ResultSubmission::query(), $user)
            ->visible()
            ->with([
                'election:id,name',
                'pollingUnit:id,name,code',
                'submitter:id,name',
                'latestReview.reviewer:id,name',
            ])
            ->latest('reported_at')
            ->latest('id')
            ->limit(8)
            ->get()
            ->map(function (ResultSubmission $submission) use ($user): array {
                $review = $submission->latestReview;
                $canReview = in_array($submission->status, [SubmissionStatus::Pending, SubmissionStatus::UnderReview], true)
                    && $user->can('review', $submission);

                return [
                    'id' => $submission->id,
                    'reference' => $submission->reference,
                    'election' => $submission->election?->name,
                    'polling_unit' => $submission->pollingUnit
                        ? $submission->pollingUnit->name.' ('.$submission->pollingUnit->code.')'
                        : null,
                    'submitter' => $submission->submitter?->name,
                    'status' => $submission->status->value,
                    'status_label' => $submission->status->label(),
                    'reported_at' => $submission->reported_at?->toIso8601String(),
                    'can_review' => $canReview,
                    'checks' => $canReview
                        ? app(\App\Services\VerificationCheckService::class)->forSubmission($submission)
                        : null,
                    'review' => $review === null ? null : [
                        'decision' => $review->decision,
                        'decision_label' => SubmissionStatus::tryFrom($review->decision)?->label(),
                        'notes' => $review->notes,
                        'checks' => $review->checks,
                        'reviewer' => $review->reviewer?->name,
                        'reviewed_at' => $review->reviewed_at?->toIso8601String(),
                    ],
                ];
            });

        return Inertia::render('situation-room/index', [
            'stats' => [
                'pending' => (int) ($statusCounts[SubmissionStatus::Pending->value] ?? 0),
                'under_review' => (int) ($statusCounts[SubmissionStatus::UnderReview->value] ?? 0),
                'verified' => (int) ($statusCounts[SubmissionStatus::Verified->value] ?? 0),
                'rejected' => (int) ($statusCounts[SubmissionStatus::Rejected->value] ?? 0),
                'total' => (int) $statusCounts->sum(),
                'evidence_files' => EvidenceFile::query()
                    ->whereHas('submission', fn ($q) => AgentScope::scopeSubmissions($q, $user))
                    ->count(),
            ],
            'recentSubmissions' => $recent,
            'capabilities' => [
                'verify' => $user->canVerify(),
                'manage_users' => $user->canManageUsers(),
                'manage_party_results' => $user->canManagePartyResults(),
            ],
        ]);
    }
}
