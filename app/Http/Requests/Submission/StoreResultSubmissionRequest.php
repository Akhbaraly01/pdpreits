<?php

namespace App\Http\Requests\Submission;

use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\PollingUnit;
use App\Models\ResultSubmission;
use App\Support\AgentScope;
use Illuminate\Foundation\Http\FormRequest;

class StoreResultSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        // Situation-room officers, or any assigned field agent who may create
        // submissions (placement itself is enforced in withValidator()).
        return $user->canAccessSituationRoom()
            || $user->hasPermission(\App\Enums\Permission::SubmissionsCreate);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'election_slug' => ['required', 'string', 'max:120', function ($attribute, $value, $fail) {
                $election = Election::query()->visible()->where('slug', $value)->first();
                if (! $election) {
                    $fail('The selected election is invalid or not available.');
                }
            }],
            'polling_unit_code' => ['required', 'string', 'max:60', function ($attribute, $value, $fail) {
                $pu = PollingUnit::query()->where('code', $value)->first();
                if (! $pu) {
                    $fail('The selected polling unit is invalid.');
                }
            }],
            'box_number' => ['nullable', 'string', 'max:2', 'regex:/^[0-9]{1,2}$/'],
            'registered_voters' => ['nullable', 'integer', 'min:0'],
            'accredited_voters' => ['required', 'integer', 'min:0'],
            'ballot_papers_issued' => ['required', 'integer', 'min:0'],
            'unused_ballot_papers' => ['required', 'integer', 'min:0'],
            'spoiled_ballot_papers' => ['required', 'integer', 'min:0'],
            'total_valid_votes' => ['nullable', 'integer', 'min:0'],
            'rejected_votes' => ['required', 'integer', 'min:0'],
            'candidate_votes' => ['nullable', 'array'],
            'candidate_votes.*' => ['integer', 'min:0'],
            'candidate_agents' => ['nullable', 'array'],
            'candidate_agents.*' => ['nullable', 'string', 'max:160'],
            'presiding_officer_name' => ['required', 'string', 'max:160'],
            'result_announced_at' => ['nullable', 'date'],
            'gps_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'gps_longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'device_id' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'evidence_files' => ['required', 'array', 'min:1', 'max:5'],
            'evidence_files.*' => [
                'required',
                'file',
                'max:10240',
                'mimes:pdf,jpg,jpeg,png,webp',
                'mimetypes:application/pdf,image/jpeg,image/png,image/webp',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'election_slug.required' => 'Please select an election.',
            'polling_unit_code.required' => 'Please select a polling unit.',
            'accredited_voters.required' => 'Enter the number of accredited voters.',
            'ballot_papers_issued.required' => 'Enter the number of ballot papers issued.',
            'unused_ballot_papers.required' => 'Enter the number of unused ballot papers.',
            'spoiled_ballot_papers.required' => 'Enter the number of spoiled ballot papers.',
            'rejected_votes.required' => 'Enter the number of rejected ballots.',
            'presiding_officer_name.required' => 'Enter the presiding officer name.',
            'candidate_votes.*.integer' => 'Vote counts must be whole numbers.',
            'candidate_votes.*.min' => 'Vote counts cannot be negative.',
            'candidate_agents.*.max' => 'Polling agent names may not be greater than 160 characters.',
            'evidence_files.required' => 'Upload the signed Presiding Officer form as evidence.',
            'evidence_files.min' => 'Upload at least one evidence file (the signed EC8A form).',
            'evidence_files.max' => 'You may upload at most 5 evidence files.',
            'evidence_files.*.mimes' => 'Evidence files must be PDF, JPEG, PNG or WebP.',
            'evidence_files.*.mimetypes' => 'Evidence files must be PDF, JPEG, PNG or WebP.',
            'evidence_files.*.max' => 'Each evidence file may not be greater than 10 MB.',
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $electionSlug = $this->input('election_slug');
            $puCode = $this->input('polling_unit_code');
            $candidateVotes = $this->input('candidate_votes', []);
            $candidateVotes = is_array($candidateVotes) ? $candidateVotes : [];
            $candidateAgents = $this->input('candidate_agents', []);
            $candidateAgents = is_array($candidateAgents) ? $candidateAgents : [];
            $boxNumber = (string) $this->input('box_number', '01');
            $accreditedVoters = (int) $this->input('accredited_voters', 0);
            $ballotPapersIssued = (int) $this->input('ballot_papers_issued', 0);
            $unusedBallotPapers = (int) $this->input('unused_ballot_papers', 0);
            $spoiledBallotPapers = (int) $this->input('spoiled_ballot_papers', 0);
            $rejectedVotes = (int) $this->input('rejected_votes', 0);

            $election = Election::query()->visible()->where('slug', $electionSlug)->first();
            $pu = PollingUnit::query()->where('code', $puCode)->first();

            if (! $election || ! $pu) {
                return;
            }

            $puStateId = $pu->ward?->lga?->state_id;

            if ($election->state_id !== null && $puStateId !== $election->state_id) {
                $validator->errors()->add(
                    'polling_unit_code',
                    'The selected polling unit is not in the state for this election.'
                );

                return;
            }

            $user = $this->user();
            if ($user !== null && ! AgentScope::canSubmitForPollingUnit($user, $pu)) {
                $validator->errors()->add(
                    'polling_unit_code',
                    AgentScope::rejectionMessage($user)
                );

                return;
            }

            $candidates = ElectionCandidate::query()
                ->where('election_id', $election->id)
                ->where(function ($q) use ($puStateId) {
                    $q->whereNull('state_id');

                    if ($puStateId !== null) {
                        $q->orWhere('state_id', $puStateId);
                    }
                })
                ->with('party:id,acronym')
                ->get();

            if ($candidates->isEmpty()) {
                $validator->errors()->add(
                    'election_slug',
                    'No candidates have been published for this election yet, so a result cannot be submitted.'
                );

                return;
            }

            $validPartyIds = $candidates->pluck('party_id')->map(fn ($id) => (string) $id)->all();

            foreach (array_keys($candidateVotes) as $partyId) {
                if (! in_array((string) $partyId, $validPartyIds, true)) {
                    $validator->errors()->add(
                        'candidate_votes',
                        'Vote counts include a party that is not on this ballot.'
                    );

                    break;
                }
            }

            foreach (array_keys($candidateAgents) as $partyId) {
                if (! in_array((string) $partyId, $validPartyIds, true)) {
                    $validator->errors()->add(
                        'candidate_agents',
                        'Polling agent names include a party that is not on this ballot.'
                    );

                    break;
                }
            }

            foreach ($candidates as $candidate) {
                $partyId = (string) $candidate->party_id;
                if (! array_key_exists($partyId, $candidateVotes)) {
                    $validator->errors()->add(
                        'candidate_votes',
                        "Vote count is required for {$candidate->name} ({$candidate->party?->acronym})."
                    );
                }
            }

            $sumCandidateVotes = array_sum(array_map(
                fn ($votes) => (int) $votes,
                array_filter($candidateVotes, fn ($votes) => is_numeric($votes)),
            ));
            $totalVotesCast = $sumCandidateVotes + $rejectedVotes;
            $totalUsedBallotPapers = $totalVotesCast + $spoiledBallotPapers;

            $registeredVoters = $this->filled('registered_voters')
                ? (int) $this->input('registered_voters')
                : (int) ($pu->registered_voters ?? 0);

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

            $existing = ResultSubmission::query()
                ->where('election_id', $election->id)
                ->where('polling_unit_id', $pu->id)
                ->where('box_number', $boxNumber)
                ->where('submitted_by', $this->user()->id)
                ->first();

            if ($existing) {
                $validator->errors()->add(
                    'polling_unit_code',
                    "You have already submitted a result for {$existing->reference} at this polling unit for this election."
                );
            }
        });
    }
}
