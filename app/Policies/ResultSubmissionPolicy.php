<?php

namespace App\Policies;

use App\Models\ResultSubmission;
use App\Models\User;
use App\Support\AgentScope;

class ResultSubmissionPolicy
{
    public function review(User $user, ResultSubmission $submission): bool
    {
        if (! $user->canVerify()) {
            return false;
        }

        if ($submission->submitted_by !== null && $submission->submitted_by === $user->id) {
            return false;
        }

        // Ward/LGA/state agents review only inside their assigned hierarchy.
        if ($submission->pollingUnit !== null && ! AgentScope::canSubmitForPollingUnit($user, $submission->pollingUnit)) {
            return false;
        }

        return ! $submission->is_demo || (bool) config('transparency.demo_mode', false);
    }
}
