<?php

namespace App\Http\Controllers;

use App\Enums\SubmissionStatus;
use App\Enums\VerificationStatus;
use App\Http\Requests\ReviewSubmissionRequest;
use App\Models\ResultSubmission;
use App\Services\VerificationCheckService;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class SubmissionReviewController extends Controller
{
    public function store(ReviewSubmissionRequest $request, ResultSubmission $submission): RedirectResponse
    {
        $validated = $request->validated();
        $decision = SubmissionStatus::from($validated['decision']);
        $reviewer = $request->user();
        $notes = $validated['notes'] ?? null;

        $reviewed = DB::transaction(function () use ($submission, $decision, $reviewer, $notes): bool {
            $locked = ResultSubmission::query()
                ->whereKey($submission->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($locked->status, [SubmissionStatus::Verified, SubmissionStatus::Rejected], true)) {
                return false;
            }

            $previous = $locked->status;

            // Computed verification checks (never hand-ticked): derived
            // from the submission, its tally rows and its signed evidence.
            $checks = app(VerificationCheckService::class)->forSubmission($locked);

            $locked->forceFill(['status' => $decision])->save();

            $locked->results()->update([
                'verification_status' => $decision === SubmissionStatus::Verified
                    ? VerificationStatus::Verified
                    : VerificationStatus::Rejected,
            ]);

            $review = $locked->reviews()->create([
                'reviewer_id' => $reviewer->id,
                'decision' => $decision->value,
                'checks' => $checks,
                'notes' => $notes,
                'reviewed_at' => now(),
            ]);

            AuditLogger::record(
                $decision === SubmissionStatus::Verified ? 'submission.verified' : 'submission.rejected',
                $locked,
                ['status' => $previous->value],
                [
                    'status' => $decision->value,
                    'review_id' => $review->id,
                    'notes' => $notes,
                    'failed_checks' => array_keys(array_filter($checks, fn (array $check): bool => ! $check['passed'])),
                ],
                $reviewer->id,
            );

            return true;
        });

        if (! $reviewed) {
            return back()->with(
                'error',
                "Submission {$submission->reference} has already been reviewed.",
            );
        }

        return back()->with(
            'success',
            "Submission {$submission->reference} {$decision->value}.",
        );
    }
}
