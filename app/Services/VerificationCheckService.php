<?php

namespace App\Services;

use App\Enums\SubmissionStatus;
use App\Models\ResultSubmission;

/**
 * The five verification checks computed for every reviewed submission
 * (REQ-VERIFY-01). Checks are derived from the submission itself, its
 * result rows and its evidence — never hand-ticked by the reviewer — and
 * are persisted on the verification review and shown in the situation
 * room before a decision is taken.
 *
 * Checks:
 *  1. completeness  — every required field is present
 *  2. arithmetic    — candidate votes sum to the valid total and the
 *                     ballot-paper accounting balances
 *  3. turnout       — accredited voters are plausible against the register
 *  4. evidence      — a signed form is attached
 *  5. cross_source  — no conflicting verified report for the same unit
 */
class VerificationCheckService
{
    /**
     * @return array<string, array{passed: bool, detail: string}>
     */
    public function forSubmission(ResultSubmission $submission): array
    {
        $submission->loadMissing(['results', 'evidenceFiles', 'pollingUnit', 'election']);

        return [
            'completeness' => $this->completeness($submission),
            'arithmetic' => $this->arithmetic($submission),
            'turnout' => $this->turnout($submission),
            'evidence' => $this->evidence($submission),
            'cross_source' => $this->crossSource($submission),
        ];
    }

    /**
     * @return array{passed: bool, detail: string}
     */
    private function completeness(ResultSubmission $submission): array
    {
        $missing = [];

        if ($submission->presiding_officer_name === null || trim((string) $submission->presiding_officer_name) === '') {
            $missing[] = 'presiding officer';
        }
        if ($submission->result_announced_at === null) {
            $missing[] = 'announcement time';
        }
        if ((int) $submission->accredited_voters <= 0) {
            $missing[] = 'accredited voters';
        }
        if ((int) $submission->ballot_papers_issued <= 0) {
            $missing[] = 'ballot papers issued';
        }
        if ($submission->results->isEmpty()) {
            $missing[] = 'candidate votes';
        }
        if ($submission->election_id === null) {
            $missing[] = 'election';
        }
        if ($submission->polling_unit_id === null) {
            $missing[] = 'polling unit';
        }

        return $missing === []
            ? ['passed' => true, 'detail' => 'All required fields are present.']
            : ['passed' => false, 'detail' => 'Missing: '.implode(', ', $missing).'.'];
    }

    /**
     * @return array{passed: bool, detail: string}
     */
    private function arithmetic(ResultSubmission $submission): array
    {
        $issues = [];

        $candidateSum = (int) $submission->results->sum('votes');
        $valid = (int) $submission->total_valid_votes;
        if ($candidateSum !== $valid) {
            $issues[] = "candidate votes sum to {$candidateSum} but the valid total is {$valid}";
        }

        $expectedUsed = $valid + (int) $submission->rejected_votes + (int) $submission->spoiled_ballot_papers;
        if ((int) $submission->total_used_ballot_papers !== $expectedUsed) {
            $issues[] = "used ballot papers ({$submission->total_used_ballot_papers}) do not equal valid + rejected + spoiled ({$expectedUsed})";
        }

        $issued = (int) $submission->ballot_papers_issued;
        if ($issued > 0 && $issued !== (int) $submission->unused_ballot_papers + (int) $submission->total_used_ballot_papers) {
            $issues[] = "issued ballot papers ({$issued}) do not equal unused + used";
        }

        return $issues === []
            ? ['passed' => true, 'detail' => 'Candidate votes and ballot-paper accounting balance.']
            : ['passed' => false, 'detail' => implode('; ', $issues).'.'];
    }

    /**
     * @return array{passed: bool, detail: string}
     */
    private function turnout(ResultSubmission $submission): array
    {
        $registered = (int) ($submission->registered_voters ?: ($submission->pollingUnit?->registered_voters ?? 0));
        $accredited = (int) $submission->accredited_voters;

        if ($registered <= 0) {
            return ['passed' => false, 'detail' => 'No registered-voter figure recorded for this polling unit.'];
        }

        if ($accredited < 0 || $accredited > $registered) {
            return ['passed' => false, 'detail' => "Accredited voters ({$accredited}) exceed the register ({$registered})."];
        }

        $ratio = round($accredited / $registered * 100, 1);

        return ['passed' => true, 'detail' => "{$accredited} of {$registered} registered voters accredited ({$ratio}%)."];
    }

    /**
     * @return array{passed: bool, detail: string}
     */
    private function evidence(ResultSubmission $submission): array
    {
        $count = $submission->evidenceFiles->count();

        return $count > 0
            ? ['passed' => true, 'detail' => "{$count} signed-form file(s) attached."] 
            : ['passed' => false, 'detail' => 'No signed form attached.'];
    }

    /**
     * @return array{passed: bool, detail: string}
     */
    private function crossSource(ResultSubmission $submission): array
    {
        $conflict = ResultSubmission::query()
            ->whereKeyNot($submission->getKey())
            ->where('election_id', $submission->election_id)
            ->where('polling_unit_id', $submission->polling_unit_id)
            ->where('box_number', $submission->box_number)
            ->where('status', SubmissionStatus::Verified->value)
            ->where('total_valid_votes', '!=', $submission->total_valid_votes)
            ->exists();

        return $conflict
            ? ['passed' => false, 'detail' => 'A different verified report exists for this polling unit and box.']
            : ['passed' => true, 'detail' => 'No conflicting verified report for this polling unit and box.'];
    }
}
