<?php

namespace App\Policies;

use App\Models\ResultSubmission;
use App\Models\User;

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

        return ! $submission->is_demo || (bool) config('transparency.demo_mode', false);
    }
}
