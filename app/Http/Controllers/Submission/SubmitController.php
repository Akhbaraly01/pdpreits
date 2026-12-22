<?php

namespace App\Http\Controllers\Submission;

use App\Enums\SubmissionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Submission\StoreResultSubmissionRequest;
use App\Http\Requests\Submission\UpdateResultSubmissionRequest;
use App\Models\DataSource;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\EvidenceFile;
use App\Models\PollingUnit;
use App\Models\PollingUnitResult;
use App\Models\ResultSubmission;
use App\Models\State;
use App\Models\User;
use App\Support\AgentScope;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SubmitController extends Controller
{
    /**
     * The signed-in officer's fixed jurisdiction, mirrored by the console
     * so placed agents never choose a location by hand.
     *
     * @return array<string, mixed>
     */
    private function assignmentFor(?User $user): array
    {
        if ($user === null) {
            return ['level' => null, 'locked' => false];
        }

        $level = AgentScope::levelFor($user);
        $user->loadMissing(['state', 'lga', 'ward', 'pollingUnit']);

        return [
            'level' => $level,
            'locked' => $level !== null && ! $user->hierarchy()->isNational(),
            'state_name' => $user->state?->name,
            'state_code' => $user->state?->code,
            'lga_name' => $user->lga?->name,
            'ward_name' => $user->ward?->name,
            'polling_unit_id' => $user->pollingUnit?->id,
            'polling_unit_name' => $user->pollingUnit?->name,
            'polling_unit_code' => $user->pollingUnit?->code,
            'registered_voters' => $user->pollingUnit?->registered_voters,
        ];
    }

    public function create(Request $request): Response
    {
        $elections = Election::query()
            ->visible()
            ->whereIn('status', ['upcoming', 'archived', 'declared', 'live', 'collation'])
            ->with('state:id,code,name')
            ->withCount('candidates')
            ->orderByDesc('election_date')
            ->get()
            ->map(fn ($e) => [
                'slug' => $e->slug,
                'name' => $e->name,
                'type_label' => $e->type->label(),
                'status' => $e->status->value,
                'status_label' => $e->status->label(),
                'election_date' => $e->election_date?->toDateString(),
                'candidate_count' => $e->candidates_count,
                'state_code' => $e->state?->code,
                'state_name' => $e->state?->name,
            ]);

        $states = State::query()
            ->orderBy('name')
            ->get()
            ->map(fn ($s) => [
                'code' => $s->code,
                'name' => $s->name,
            ]);

        return Inertia::render('submission/create', [
            'elections' => $elections,
            'states' => $states,
            'assignment' => $this->assignmentFor($request->user()),
        ]);
    }

    public function store(StoreResultSubmissionRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $user = $request->user();

        // A field agent's jurisdiction is fixed by the administrator. Never
        // trust a posted polling-unit code for a placed agent: derive it.
        if (AgentScope::isAgentRole($user) && $user->polling_unit_id !== null) {
            $assignedCode = PollingUnit::query()->whereKey($user->polling_unit_id)->value('code');
            if ($assignedCode !== null) {
                $validated['polling_unit_code'] = $assignedCode;
            }
        }

        $submission = DB::transaction(function () use ($validated, $request): ResultSubmission {
            $pollingUnit = PollingUnit::query()->where('code', $validated['polling_unit_code'])->firstOrFail();
            $election = Election::query()->where('slug', $validated['election_slug'])->firstOrFail();

            $pollingUnitStateId = $pollingUnit->ward?->lga?->state_id;

            if ($election->state_id !== null && $pollingUnitStateId !== $election->state_id) {
                throw ValidationException::withMessages([
                    'polling_unit_code' => 'The selected polling unit is not in the state for this election.',
                ]);
            }

            $boxNumber = (string) ($validated['box_number'] ?? '01');
            $sourceId = DataSource::query()->where('key', 'platform-user-upload')->value('id');

            // Check for duplicate submission
            $existing = ResultSubmission::query()
                ->where('election_id', $election->id)
                ->where('polling_unit_id', $pollingUnit->id)
                ->where('box_number', $boxNumber)
                ->where('submitted_by', $request->user()->id)
                ->first();

            if ($existing) {
                throw new ValidationException(
                    validator()->make([], []),
                    'You have already submitted a result for this polling unit and election.'
                );
            }

            $candidateVotes = $validated['candidate_votes'] ?? [];
            $candidatesByParty = ElectionCandidate::query()
                ->where('election_id', $election->id)
                ->when($election->state_id !== null, fn ($q) => $q->where('state_id', $election->state_id))
                ->get(['id', 'party_id'])
                ->keyBy('party_id');
            $validPartyIds = $candidatesByParty->keys()->map(fn ($id) => (int) $id)->all();

            if ($validPartyIds === []) {
                throw ValidationException::withMessages([
                    'election_slug' => 'No candidates have been published for this election yet, so a result cannot be submitted.',
                ]);
            }

            foreach (array_keys($candidateVotes) as $partyId) {
                if (! in_array((int) $partyId, $validPartyIds, true)) {
                    throw ValidationException::withMessages([
                        'candidate_votes' => 'One or more selected parties are not on this ballot.',
                    ]);
                }
            }

            $totalValid = array_sum(array_map('intval', $candidateVotes));
            $registeredVoters = (int) ($validated['registered_voters'] ?? $pollingUnit->registered_voters ?? 0);
            $accreditedVoters = (int) $validated['accredited_voters'];
            $ballotPapersIssued = (int) $validated['ballot_papers_issued'];
            $unusedBallotPapers = (int) $validated['unused_ballot_papers'];
            $spoiledBallotPapers = (int) $validated['spoiled_ballot_papers'];
            $rejectedVotes = (int) $validated['rejected_votes'];
            $totalUsedBallotPapers = $totalValid + $rejectedVotes + $spoiledBallotPapers;
            $submissionAgentName = trim((string) ($validated['agent_name'] ?? ''));
            if ($submissionAgentName === '') {
                $submissionAgentName = $request->user()?->fullName() ?? 'Field agent';
            }

            // An assigned field agent's signed EC8A is trusted end-to-end:
            // the result is auto-verified and counting begins immediately.
            $autoVerified = AgentScope::isAssignedAgent($request->user(), $pollingUnit);

            $submission = ResultSubmission::query()->create([
                'election_id' => $election->id,
                'polling_unit_id' => $pollingUnit->id,
                'box_number' => $boxNumber,
                'data_source_id' => $sourceId,
                'submitted_by' => $request->user()->id,
                'status' => $autoVerified ? SubmissionStatus::Verified : SubmissionStatus::Pending,
                'gps_latitude' => $validated['gps_latitude'] ?? null,
                'gps_longitude' => $validated['gps_longitude'] ?? null,
                'device_id' => $validated['device_id'] ?? null,
                'registered_voters' => $registeredVoters,
                'accredited_voters' => $accreditedVoters,
                'ballot_papers_issued' => $ballotPapersIssued,
                'unused_ballot_papers' => $unusedBallotPapers,
                'spoiled_ballot_papers' => $spoiledBallotPapers,
                'total_used_ballot_papers' => $totalUsedBallotPapers,
                'total_valid_votes' => $totalValid,
                'rejected_votes' => $rejectedVotes,
                'presiding_officer_name' => trim((string) $validated['presiding_officer_name']),
                'presiding_officer_phone' => $validated['presiding_officer_phone'] ?? null,
                'agent_phone' => $validated['agent_phone'] ?? null,
                'result_announced_at' => $validated['result_announced_at'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'reported_at' => now(),
                'is_demo' => false,
            ]);

            // Create polling unit results for each candidate, stamped with
            // the submitting agent's recorded name.
            foreach ($candidateVotes as $partyId => $votes) {
                $candidate = $candidatesByParty->get((int) $partyId);

                PollingUnitResult::query()->create([
                    'election_id' => $election->id,
                    'polling_unit_id' => $pollingUnit->id,
                    'box_number' => $boxNumber,
                    'data_source_id' => $sourceId,
                    'party_id' => (int) $partyId,
                    'election_candidate_id' => $candidate?->id,
                    'submission_id' => $submission->id,
                    'votes' => (int) $votes,
                    'agent_name' => $submissionAgentName,
                    'verification_status' => $autoVerified ? 'verified' : 'pending',
                    'reported_at' => now(),
                    'is_demo' => false,
                ]);
            }

            // Persist the EC8A form and any other evidence captured at the polling unit.
            foreach ($request->file('evidence_files', []) as $uploadedFile) {
                $mimeType = $uploadedFile->getMimeType();
                $extension = match ($mimeType) {
                    'application/pdf' => 'pdf',
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    default => throw ValidationException::withMessages([
                        'evidence_files' => 'Only PDF, JPEG, PNG or WebP files may be uploaded.',
                    ]),
                };

                $sha256 = hash_file('sha256', $uploadedFile->getRealPath());
                $storedPath = 'evidence/'.$submission->reference.'/'.Str::uuid().'.'.$extension;

                Storage::disk('local')->put($storedPath, file_get_contents($uploadedFile->getRealPath()));

                $evidenceFile = EvidenceFile::query()->create([
                    'submission_id' => $submission->id,
                    'uploaded_by' => $request->user()->id,
                    'disk' => 'local',
                    'path' => $storedPath,
                    'original_name' => $uploadedFile->getClientOriginalName(),
                    'mime_type' => $mimeType,
                    'size' => $uploadedFile->getSize(),
                    'sha256' => $sha256,
                    'gps_latitude' => $validated['gps_latitude'] ?? null,
                    'gps_longitude' => $validated['gps_longitude'] ?? null,
                    'captured_at' => now(),
                    'is_public' => false,
                ]);

                AuditLogger::record(
                    'evidence.uploaded',
                    $evidenceFile,
                    null,
                    [
                        'submission_id' => $submission->id,
                        'submission_reference' => $submission->reference,
                        'file_name' => $evidenceFile->original_name,
                        'sha256' => $sha256,
                        'size' => $evidenceFile->size,
                        'mime_type' => $mimeType,
                    ],
                    $request->user()->id,
                );
            }

            AuditLogger::record(
                'submission.created',
                $submission,
                null,
                [
                    'election_id' => $election->id,
                    'polling_unit_id' => $pollingUnit->id,
                    'registered_voters' => $registeredVoters,
                    'accredited_voters' => $accreditedVoters,
                    'ballot_papers_issued' => $ballotPapersIssued,
                    'unused_ballot_papers' => $unusedBallotPapers,
                    'spoiled_ballot_papers' => $spoiledBallotPapers,
                    'total_used_ballot_papers' => $totalUsedBallotPapers,
                    'total_valid_votes' => $totalValid,
                    'rejected_votes' => $rejectedVotes,
                    'auto_verified' => $autoVerified,
                ],
                $request->user()->id,
            );

            return $submission->fresh(['election', 'pollingUnit', 'submitter']);
        });

        $message = $submission->status === SubmissionStatus::Verified
            ? "Result submission {$submission->reference} recorded with its signed EC8A form and automatically verified. Counting has begun — no further approval is needed."
            : "Result submission {$submission->reference} recorded with its EC8A form. It is pending verification.";

        return redirect()
            ->route('submission.show', $submission)
            ->with('success', $message);
    }

    public function index(Request $request): Response
    {
        $query = ResultSubmission::query()
            ->where('submitted_by', $request->user()->id)
            ->with(['election:id,name,slug', 'pollingUnit:id,name,code', 'reviews.reviewer:id,name'])
            ->latest('reported_at');

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $submissions = $query->paginate(15)->through(fn ($s) => [
            'id' => $s->id,
            'reference' => $s->reference,
            'election' => $s->election?->name,
            'polling_unit' => $s->pollingUnit?->name,
            'polling_unit_code' => $s->pollingUnit?->code,
            'status' => $s->status->value,
            'status_label' => $s->status->label(),
            'total_valid_votes' => $s->total_valid_votes,
            'rejected_votes' => $s->rejected_votes,
            'accredited_voters' => $s->accredited_voters,
            'reported_at' => $s->reported_at?->toIso8601String(),
            'is_demo' => $s->is_demo,
            'latest_review' => $s->latestReview ? [
                'decision' => $s->latestReview->decision,
                'reviewer' => $s->latestReview->reviewer?->name,
                'reviewed_at' => $s->latestReview->reviewed_at?->toIso8601String(),
                'notes' => $s->latestReview->notes,
            ] : null,
        ]);

        return Inertia::render('submission/index', [
            'submissions' => $submissions,
            'statuses' => [
                ['value' => 'pending', 'label' => 'Pending'],
                ['value' => 'under_review', 'label' => 'Under Review'],
                ['value' => 'verified', 'label' => 'Verified'],
                ['value' => 'rejected', 'label' => 'Rejected'],
            ],
            'selectedStatus' => $request->query('status', 'all'),
        ]);
    }

    public function show(Request $request, ResultSubmission $submission): Response
    {
        // Only the submitter or an officer whose placement covers this
        // submission may view it (national roles see everything).
        $user = $request->user();
        if ($submission->submitted_by !== $user->id) {
            $visible = AgentScope::scopeSubmissions(
                ResultSubmission::query()->whereKey($submission->id),
                $user
            )->exists();
            abort_unless($visible, 403, 'This submission is outside your assigned area.');
        }

        $submission->load(['election', 'pollingUnit.ward.lga.state', 'submitter', 'results.party', 'reviews.reviewer', 'evidenceFiles.uploader']);

        $stateId = $submission->pollingUnit?->ward?->lga?->state_id;

        $candidates = ElectionCandidate::query()
            ->where('election_id', $submission->election_id)
            ->where(function ($q) use ($stateId) {
                $q->whereNull('state_id');

                if ($stateId !== null) {
                    $q->orWhere('state_id', $stateId);
                }
            })
            ->with('party:id,name,acronym,color')
            ->orderBy('name')
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'party' => $c->party?->only(['name', 'acronym', 'color']),
                'declared_votes' => $c->declared_votes,
            ]);

        $results = $submission->results->map(fn ($r) => [
            'party' => $r->party?->only(['name', 'acronym', 'color']),
            'votes' => $r->votes,
            'agent_name' => $r->agent_name,
            'verification_status' => $r->verification_status->value,
            'verification_label' => $r->verification_status->label(),
        ]);

        return Inertia::render('submission/show', [
            'submission' => [
                'id' => $submission->id,
                'reference' => $submission->reference,
                'election' => $submission->election?->only(['name', 'slug', 'type', 'status', 'election_date']),
                'polling_unit' => $submission->pollingUnit?->only(['name', 'code', 'registered_voters', 'status']),
                'ward' => $submission->pollingUnit?->ward?->only(['name', 'code']),
                'lga' => $submission->pollingUnit?->ward?->lga?->only(['name', 'code']),
                'state' => $submission->pollingUnit?->ward?->lga?->state?->only(['name', 'code']),
                'submitted_by' => $submission->submitter?->only(['name', 'email']),
                'status' => $submission->status->value,
                'status_label' => $submission->status->label(),
                'registered_voters' => $submission->registered_voters,
                'accredited_voters' => $submission->accredited_voters,
                'ballot_papers_issued' => $submission->ballot_papers_issued,
                'unused_ballot_papers' => $submission->unused_ballot_papers,
                'spoiled_ballot_papers' => $submission->spoiled_ballot_papers,
                'total_used_ballot_papers' => $submission->total_used_ballot_papers,
                'total_valid_votes' => $submission->total_valid_votes,
                'rejected_votes' => $submission->rejected_votes,
                'presiding_officer_name' => $submission->presiding_officer_name,
                'presiding_officer_phone' => $submission->presiding_officer_phone,
                'agent_phone' => $submission->agent_phone,
                'result_announced_at' => $submission->result_announced_at?->toIso8601String(),
                'gps_latitude' => $submission->gps_latitude,
                'gps_longitude' => $submission->gps_longitude,
                'device_id' => $submission->device_id,
                'notes' => $submission->notes,
                'reported_at' => $submission->reported_at?->toIso8601String(),
                'is_demo' => $submission->is_demo,
            ],
            'candidates' => $candidates,
            'results' => $results,
            'reviews' => $submission->reviews->map(fn ($r) => [
                'decision' => $r->decision,
                'reviewer' => $r->reviewer?->name,
                'notes' => $r->notes,
                'reviewed_at' => $r->reviewed_at?->toIso8601String(),
                'checks' => $r->checks,
            ]),
            'evidence_files' => $submission->evidenceFiles->map(fn ($f) => [
                'id' => $f->id,
                'original_name' => $f->original_name,
                'mime_type' => $f->mime_type,
                'size' => $f->size,
                'sha256' => $f->sha256,
                'captured_at' => $f->captured_at?->toIso8601String(),
                'is_public' => $f->is_public,
                'uploader' => $f->uploader?->name,
            ]),
            'can_edit' => $submission->status === SubmissionStatus::Pending
                && ($request->user()?->hasPermission(\App\Enums\Permission::SubmissionsManage) ?? false),
            'can_manage' => $request->user()?->hasPermission(\App\Enums\Permission::SubmissionsManage) ?? false,
            'can_verify' => $request->user()?->canVerify() ?? false,
        ]);
    }

    public function update(UpdateResultSubmissionRequest $request, ResultSubmission $submission): RedirectResponse
    {
        $validated = $request->validated();

        $submission->fill($validated);
        $submission->total_used_ballot_papers =
            (int) $submission->total_valid_votes
            + (int) $submission->rejected_votes
            + (int) $submission->spoiled_ballot_papers;
        $submission->save();

        AuditLogger::record(
            'submission.updated',
            $submission,
            null,
            [
                'election_id' => $submission->election_id,
                'polling_unit_id' => $submission->polling_unit_id,
            ],
            $request->user()->id,
        );

        return back()->with('success', "Submission {$submission->reference} updated successfully.");
    }

    public function destroy(Request $request, ResultSubmission $submission): RedirectResponse
    {
        // Reports are immutable for their submitters: only super/main
        // admins may delete one (from the admin dashboard / record page),
        // after which the assigned agent re-uploads it.
        $user = $request->user();
        abort_unless(
            $user !== null && $user->hasPermission(\App\Enums\Permission::SubmissionsManage),
            403,
            'Only super/main administrators can delete reports.',
        );

        $reference = $submission->reference;

        DB::transaction(function () use ($submission, $user, $reference): void {
            foreach ($submission->evidenceFiles as $file) {
                try {
                    Storage::disk($file->disk)->delete($file->path);
                } catch (\Throwable) {
                    // Best effort: rows are removed below regardless.
                }
            }
            $submission->evidenceFiles()->delete();
            $submission->results()->delete();
            $submission->delete();

            AuditLogger::record(
                'submission.deleted',
                null,
                ['reference' => $reference],
                [
                    'election_id' => $submission->election_id,
                    'polling_unit_id' => $submission->polling_unit_id,
                    'submitted_by' => $submission->submitted_by,
                ],
                $user->id,
            );
        });

        return redirect()
            ->route('submission.index')
            ->with('success', "Submission {$reference} deleted. The assigned agent can now re-upload it.");
    }
}
