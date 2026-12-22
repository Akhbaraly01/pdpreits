<?php

namespace App\Http\Requests\Submission;

use Illuminate\Foundation\Http\FormRequest;

class UpdateResultSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $submission = $this->route('submission');
        if (! $submission) {
            return false;
        }

        $user = $this->user();
        if (! $user) {
            return false;
        }

        // Reports are immutable for their submitters: only super/main
        // admins holding submissions.manage may edit a report (agents
        // re-upload after an admin removes a faulty report).
        return $user->hasPermission(\App\Enums\Permission::SubmissionsManage);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'registered_voters' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'accredited_voters' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'ballot_papers_issued' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'unused_ballot_papers' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'spoiled_ballot_papers' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'total_valid_votes' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'rejected_votes' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'presiding_officer_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'agent_phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'presiding_officer_phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'result_announced_at' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'gps_latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'gps_longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'device_id' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'registered_voters.integer' => 'Registered voters must be a valid number.',
            'accredited_voters.integer' => 'Accredited voters must be a valid number.',
            'ballot_papers_issued.integer' => 'Ballot papers issued must be a valid number.',
            'unused_ballot_papers.integer' => 'Unused ballot papers must be a valid number.',
            'spoiled_ballot_papers.integer' => 'Spoiled ballot papers must be a valid number.',
            'total_valid_votes.integer' => 'Total valid votes must be a valid number.',
            'rejected_votes.integer' => 'Rejected votes must be a valid number.',
            'presiding_officer_name.max' => 'The presiding officer name may not be greater than 160 characters.',
            'notes.max' => 'The notes may not be greater than 2000 characters.',
            'gps_latitude.numeric' => 'GPS latitude must be a valid number.',
            'gps_latitude.between' => 'GPS latitude must be between -90 and 90.',
            'gps_longitude.numeric' => 'GPS longitude must be a valid number.',
            'gps_longitude.between' => 'GPS longitude must be between -180 and 180.',
            'device_id.max' => 'The device ID may not be greater than 120 characters.',
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $submission = $this->route('submission');

            if (! $submission) {
                return;
            }

            $accountingFields = [
                'registered_voters',
                'accredited_voters',
                'ballot_papers_issued',
                'unused_ballot_papers',
                'spoiled_ballot_papers',
                'total_valid_votes',
                'rejected_votes',
            ];

            if (! $this->hasAny($accountingFields)) {
                return;
            }

            if ($submission->ballot_papers_issued === null && ! $this->exists('ballot_papers_issued')) {
                return;
            }

            $value = function (string $field) use ($submission): int {
                if ($this->exists($field)) {
                    return (int) $this->input($field);
                }

                return (int) ($submission->{$field} ?? 0);
            };

            $registeredVoters = $value('registered_voters');
            $accreditedVoters = $value('accredited_voters');
            $ballotPapersIssued = $value('ballot_papers_issued');
            $unusedBallotPapers = $value('unused_ballot_papers');
            $spoiledBallotPapers = $value('spoiled_ballot_papers');
            $totalValidVotes = $value('total_valid_votes');
            $rejectedVotes = $value('rejected_votes');

            $totalVotesCast = $totalValidVotes + $rejectedVotes;
            $totalUsedBallotPapers = $totalVotesCast + $spoiledBallotPapers;

            if ($registeredVoters > 0 && $accreditedVoters > $registeredVoters) {
                $validator->errors()->add(
                    'registered_voters',
                    'Registered voters must be greater than or equal to accredited voters.'
                );
            }

            if ($totalVotesCast > $accreditedVoters) {
                $validator->errors()->add(
                    'accredited_voters',
                    'Accredited voters must be greater than or equal to total votes cast.'
                );
            }

            if ($totalUsedBallotPapers > $ballotPapersIssued) {
                $validator->errors()->add(
                    'ballot_papers_issued',
                    'Ballot papers issued cannot be less than total used ballot papers.'
                );
            } elseif ($unusedBallotPapers + $totalUsedBallotPapers !== $ballotPapersIssued) {
                $validator->errors()->add(
                    'unused_ballot_papers',
                    'Ballot papers issued must equal unused ballot papers plus total used ballot papers (#5 + #6 + #7).'
                );
            }
        });
    }
}
