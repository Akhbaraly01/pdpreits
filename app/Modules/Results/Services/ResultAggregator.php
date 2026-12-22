<?php

namespace App\Modules\Results\Services;

use App\Enums\SubmissionStatus;
use App\Enums\VerificationStatus;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\Party;
use App\Models\PollingUnitResult;
use App\Models\ResultSubmission;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ResultAggregator
{
    public function standings(Election $election): array
    {
        return $this->standingsFor(collect([$election]))[$election->id];
    }

    public function standingsFor(Collection $elections): array
    {
        $elections = new EloquentCollection($elections->filter()->unique('id')->values()->all());

        if ($elections->isEmpty()) {
            return [];
        }

        $elections->loadMissing(['candidates.party']);
        $ids = $elections->pluck('id')->all();

        $liveRows = DB::table('polling_unit_results')
            ->whereIn('election_id', $ids)
            ->when(! (bool) config('transparency.demo_mode', false), fn ($query) => $query->where('is_demo', false))
            ->where('verification_status', '!=', VerificationStatus::Rejected->value)
            ->selectRaw('election_id, election_candidate_id, party_id, SUM(votes) as votes')
            ->groupBy('election_id', 'election_candidate_id', 'party_id')
            ->get()
            ->groupBy('election_id');

        $reported = DB::table('polling_unit_results')
            ->whereIn('election_id', $ids)
            ->when(! (bool) config('transparency.demo_mode', false), fn ($query) => $query->where('is_demo', false))
            ->where('verification_status', '!=', VerificationStatus::Rejected->value)
            ->selectRaw('election_id, COUNT(DISTINCT polling_unit_id) as reported_units')
            ->groupBy('election_id')
            ->pluck('reported_units', 'election_id');

        $statusRows = DB::table('polling_unit_results')
            ->whereIn('election_id', $ids)
            ->when(! (bool) config('transparency.demo_mode', false), fn ($query) => $query->where('is_demo', false))
            ->selectRaw('election_id, verification_status, SUM(votes) as votes')
            ->groupBy('election_id', 'verification_status')
            ->get();

        $statuses = [];
        foreach ($statusRows as $row) {
            $statuses[$row->election_id][$row->verification_status] = (int) $row->votes;
        }

        $result = [];

        foreach ($elections as $election) {
            $result[$election->id] = $this->buildStandings(
                $election,
                $election->candidates->when(! (bool) config('transparency.demo_mode', false), fn ($c) => $c->where('is_demo', false)),
                $liveRows->get($election->id, collect()),
                (int) ($reported[$election->id] ?? 0),
                $statuses[$election->id] ?? [],
            );
        }

        return $result;
    }

    public function scopedStandings(Election $election, array $filters): array
    {
        $election->loadMissing('candidates.party');

        $liveRows = $this->resultBase($election, $filters)
            ->selectRaw('r.election_candidate_id, r.party_id, SUM(r.votes) as votes')
            ->groupBy('r.election_candidate_id', 'r.party_id')
            ->get();

        $reportedUnits = (int) $this->resultBase($election, $filters)
            ->distinct()
            ->count('r.polling_unit_id');

        $statuses = [];

        $statusRows = $this->resultBase($election, $filters)
            ->selectRaw('r.verification_status, SUM(r.votes) as votes')
            ->groupBy('r.verification_status')
            ->get();

        foreach ($statusRows as $row) {
            $statuses[$row->verification_status] = (int) $row->votes;
        }

        return $this->buildStandings(
            $election,
            $election->candidates->when(! (bool) config('transparency.demo_mode', false), fn ($c) => $c->where('is_demo', false)),
            $liveRows,
            $reportedUnits,
            $statuses,
            false,
        );
    }

    /**
     * Ballot-accounting totals for one geographic scope (national when no
     * filters): registered voters from the polling-unit register, plus
     * accredited / issued / valid / rejected / cast votes summed from the
     * non-rejected field submissions inside the scope. Cast votes are
     * valid + rejected ballots. Scopes with no submissions report nulls
     * for the submission-derived figures instead of invented zeros.
     *
     * @return array{registered_voters: int, accredited_voters: int|null, ballots_issued: int|null, valid_votes: int|null, rejected_votes: int|null, cast_votes: int|null, turnout_percent: float|null, reporting_submissions: int}
     */
    public function scopeTotals(Election $election, array $filters = []): array
    {
        $registeredQuery = DB::table('polling_units as pu')
            ->join('wards as w', 'w.id', '=', 'pu.ward_id')
            ->join('lgas as l', 'l.id', '=', 'w.lga_id')
            ->join('states as s', 's.id', '=', 'l.state_id');

        $this->applyFilters($registeredQuery, $filters);

        $registered = (int) $registeredQuery->sum('pu.registered_voters');

        $submissionQuery = DB::table('result_submissions as rs')
            ->join('polling_units as pu', 'pu.id', '=', 'rs.polling_unit_id')
            ->join('wards as w', 'w.id', '=', 'pu.ward_id')
            ->join('lgas as l', 'l.id', '=', 'w.lga_id')
            ->join('states as s', 's.id', '=', 'l.state_id')
            ->where('rs.election_id', $election->id)
            ->whereIn('rs.status', [
                SubmissionStatus::Pending->value,
                SubmissionStatus::UnderReview->value,
                SubmissionStatus::Verified->value,
            ])
            ->when(! (bool) config('transparency.demo_mode', false), fn ($query) => $query->where('rs.is_demo', false));

        $this->applyFilters($submissionQuery, $filters);

        $row = $submissionQuery
            ->selectRaw('COUNT(rs.id) as submissions, COALESCE(SUM(rs.accredited_voters), 0) as accredited, COALESCE(SUM(rs.ballot_papers_issued), 0) as issued, COALESCE(SUM(rs.total_valid_votes), 0) as valid, COALESCE(SUM(rs.rejected_votes), 0) as rejected')
            ->first();

        $reporting = (int) ($row->submissions ?? 0);
        $valid = $reporting > 0 ? (int) $row->valid : null;
        $rejected = $reporting > 0 ? (int) $row->rejected : null;
        $accredited = $reporting > 0 ? (int) $row->accredited : null;

        return [
            'registered_voters' => $registered,
            'accredited_voters' => $accredited,
            'ballots_issued' => $reporting > 0 ? (int) $row->issued : null,
            'valid_votes' => $valid,
            'rejected_votes' => $rejected,
            'cast_votes' => $valid !== null && $rejected !== null ? $valid + $rejected : null,
            'turnout_percent' => $registered > 0 && $accredited !== null ? round($accredited / $registered * 100, 1) : null,
            'reporting_submissions' => $reporting,
        ];
    }

    public function breakdown(Election $election, string $level, array $filters = []): array
    {
        $config = match ($level) {
            'state' => ['id' => 's.id', 'code' => 's.code', 'name' => 's.name'],
            'lga' => ['id' => 'l.id', 'code' => 'l.code', 'name' => 'l.name'],
            'ward' => ['id' => 'w.id', 'code' => 'w.code', 'name' => 'w.name'],
            'polling_unit' => ['id' => 'pu.id', 'code' => 'pu.code', 'name' => 'pu.name'],
            default => throw new \InvalidArgumentException("Unsupported breakdown level [{$level}]."),
        };

        $stats = $this->childStats($level, $config, $filters);
        $votes = $this->childVotes($election, $config['id'], $filters);
        $reported = $this->childReported($election, $config['id'], $filters);
        $statuses = $this->childStatuses($election, $config['id'], $filters);
        $hasLive = (clone $this->resultBase($election, $filters))->exists();
        $index = $this->candidateIndex($election);

        $rows = [];

        foreach ($stats as $childId => $stat) {
            $childVotes = $votes->get($childId, collect());
            $childStatuses = $statuses->get($childId, collect());
            $reportedUnits = (int) ($reported[$childId] ?? 0);
            $liveVotes = (int) $childVotes->sum('votes');

            $candidateVotes = [];

            foreach ($childVotes as $voteRow) {
                [$key, $candidate, $partyId] = $this->resolveLiveRow($voteRow, $index);

                if (! $candidate) {
                    $party = Party::query()->find($partyId);
                    $candidateVotes[] = [
                        'key' => $key,
                        'name' => 'Unmapped party #'.$partyId,
                        'party' => $this->partyPayload($party),
                        'votes' => (int) $voteRow->votes,
                    ];

                    continue;
                }

                $candidateVotes[] = [
                    'key' => $key,
                    'name' => $candidate->name,
                    'party' => $this->partyPayload($candidate->party),
                    'votes' => (int) $voteRow->votes,
                ];
            }

            usort($candidateVotes, fn (array $a, array $b) => $b['votes'] <=> $a['votes'] ?: strcmp($a['name'], $b['name']));

            $top = collect($candidateVotes)->take(4)->values()->all();
            $leader = collect($candidateVotes)->first(fn (array $candidate) => $candidate['votes'] > 0);

            $rows[] = [
                'id' => (int) $stat->child_id,
                'code' => $stat->code,
                'name' => $stat->name,
                'unit_count' => (int) $stat->unit_count,
                'registered_voters' => (int) $stat->registered_voters,
                'reported_units' => $reportedUnits,
                'basis' => $hasLive ? 'live' : 'none',
                'live_votes' => $liveVotes,
                'votes' => $hasLive ? $liveVotes : null,
                'pending_votes' => (int) ($childStatuses[VerificationStatus::Pending->value] ?? 0),
                'verified_votes' => (int) ($childStatuses[VerificationStatus::Verified->value] ?? 0),
                'flagged_votes' => (int) ($childStatuses[VerificationStatus::Flagged->value] ?? 0),
                'leader' => $leader ? [
                    'name' => $leader['name'],
                    'party' => $leader['party']['acronym'] ?? null,
                    'votes' => $leader['votes'],
                ] : null,
                'top_candidates' => $top,
            ];
        }

        usort($rows, function (array $a, array $b) use ($hasLive): int {
            if ($hasLive) {
                return $b['live_votes'] <=> $a['live_votes'] ?: strcmp($a['name'], $b['name']);
            }

            return strcmp($a['name'], $b['name']);
        });

        $totals = [
            'reported_units' => (int) collect($rows)->sum('reported_units'),
            'unit_count' => (int) collect($rows)->sum('unit_count'),
            'registered_voters' => (int) collect($rows)->sum('registered_voters'),
            'live_votes' => (int) collect($rows)->sum('live_votes'),
            'votes' => $hasLive ? (int) collect($rows)->sum('live_votes') : null,
            'pending_votes' => (int) collect($rows)->sum('pending_votes'),
            'verified_votes' => (int) collect($rows)->sum('verified_votes'),
            'flagged_votes' => (int) collect($rows)->sum('flagged_votes'),
        ];

        return [
            'level' => $level,
            'basis' => $hasLive ? 'live' : 'none',
            'has_live' => $hasLive,
            'totals' => $totals,
            'rows' => $rows,
        ];
    }

    public function pollingUnitDetail(Election $election, $pollingUnit): array
    {
        $index = $this->candidateIndex($election);

        $results = PollingUnitResult::query()
            ->where('election_id', $election->id)
            ->where('polling_unit_id', $pollingUnit->id)
            ->when(! (bool) config('transparency.demo_mode', false), fn ($query) => $query->where('is_demo', false))
            ->with([
                'party:id,name,acronym,color',
                'candidate:id,name,party_id',
                'submission:id,reference,status,submitted_by,reported_at,accredited_voters,total_valid_votes,rejected_votes,presiding_officer_name,result_announced_at,box_number,data_source_id',
                'dataSource:id,key,name',
            ])
            ->orderByDesc('votes')
            ->get();

        $active = $results->where('verification_status', '!=', VerificationStatus::Rejected);
        $hasLive = $active->isNotEmpty();

        $liveByCandidate = $active
            ->filter(fn (PollingUnitResult $result) => $result->election_candidate_id !== null)
            ->groupBy('election_candidate_id')
            ->map(fn (Collection $rows) => (int) $rows->sum('votes'));

        $liveByParty = $active
            ->groupBy('party_id')
            ->map(fn (Collection $rows) => (int) $rows->sum('votes'));

        $liveTotal = $hasLive ? (int) $active->sum('votes') : 0;

        $candidates = $election->candidates
            ->map(function (ElectionCandidate $candidate) use ($liveByCandidate, $liveByParty, $hasLive, $liveTotal): array {
                $live = (int) ($liveByCandidate[$candidate->id] ?? $liveByParty[$candidate->party_id] ?? 0);

                return [
                    'id' => $candidate->id,
                    'name' => $candidate->name,
                    'party' => $this->partyPayload($candidate->party),
                    'declared_votes' => $candidate->declared_votes,
                    'live_votes' => $live,
                    'votes' => $hasLive ? $live : null,
                    'share' => $hasLive && $liveTotal > 0 ? round($live / $liveTotal * 100, 2) : null,
                ];
            })
            ->sortByDesc('live_votes')
            ->values()
            ->all();

        $submissions = ResultSubmission::query()
            ->where('election_id', $election->id)
            ->where('polling_unit_id', $pollingUnit->id)
            ->when(! (bool) config('transparency.demo_mode', false), fn ($query) => $query->where('is_demo', false))
            ->with([
                'submitter:id,name',
                'dataSource:id,key,name',
                'evidenceFiles:id,submission_id,original_name,mime_type,size,sha256,captured_at,is_public',
            ])
            ->latest('reported_at')
            ->get();

        return [
            'basis' => $hasLive ? 'live' : 'none',
            'has_live' => $hasLive,
            'reported_units' => $hasLive ? 1 : 0,
            'live_votes' => (int) $active->sum('votes'),
            'votes' => $hasLive ? (int) $active->sum('votes') : null,
            'rejected_votes' => (int) $results->where('verification_status', VerificationStatus::Rejected)->sum('votes'),
            'pending_votes' => (int) $active->where('verification_status', VerificationStatus::Pending)->sum('votes'),
            'verified_votes' => (int) $active->where('verification_status', VerificationStatus::Verified)->sum('votes'),
            'flagged_votes' => (int) $active->where('verification_status', VerificationStatus::Flagged)->sum('votes'),
            'candidates' => $candidates,
            'results' => $results->map(fn (PollingUnitResult $result) => [
                'id' => $result->id,
                'candidate_id' => $result->election_candidate_id,
                'name' => $result->candidate?->name ?? 'Unmapped party #'.$result->party_id,
                'party' => $this->partyPayload($result->party),
                'votes' => $result->votes,
                'box_number' => $result->box_number,
                'data_source' => $result->dataSource ? [
                    'key' => $result->dataSource->key,
                    'name' => $result->dataSource->name,
                ] : null,
                'agent_name' => $result->agent_name,
                'status' => $result->verification_status->value,
                'status_label' => $result->verification_status->label(),
                'is_rejected' => $result->verification_status === VerificationStatus::Rejected,
                'submission_reference' => $result->submission?->reference,
                'reported_at' => $result->reported_at?->toIso8601String(),
            ])->all(),
            'submissions' => $submissions->map(fn (ResultSubmission $submission) => [
                'id' => $submission->id,
                'reference' => $submission->reference,
                'status' => $submission->status->value,
                'status_label' => $submission->status->label(),
                'box_number' => $submission->box_number,
                'data_source' => $submission->dataSource ? [
                    'key' => $submission->dataSource->key,
                    'name' => $submission->dataSource->name,
                ] : null,
                'agent' => $submission->submitter?->name,
                'reported_at' => $submission->reported_at?->toIso8601String(),
                'accredited_voters' => $submission->accredited_voters,
                'total_valid_votes' => $submission->total_valid_votes,
                'rejected_votes' => $submission->rejected_votes,
                'presiding_officer_name' => $submission->presiding_officer_name,
                'result_announced_at' => $submission->result_announced_at?->toIso8601String(),
                'evidence' => $submission->evidenceFiles->map(fn ($file) => [
                    'id' => $file->id,
                    'original_name' => $file->original_name,
                    'mime_type' => $file->mime_type,
                    'size' => $file->size,
                    'sha256' => $file->sha256,
                    'captured_at' => $file->captured_at?->toIso8601String(),
                    'is_public' => $file->is_public,
                ])->all(),
            ])->all(),
        ];
    }

    private function buildStandings(
        Election $election,
        Collection $candidates,
        Collection $liveRows,
        int $reportedUnits,
        array $statuses,
        bool $allowDeclared = true,
    ): array {
        $index = $this->candidateIndex($election);
        $totals = [];
        $partyIds = [];

        foreach ($liveRows as $row) {
            [$key, $candidate, $partyId] = $this->resolveLiveRow($row, $index);
            $totals[$key] = ($totals[$key] ?? 0) + (int) $row->votes;

            if (! $candidate) {
                $partyIds[] = $partyId;
            }
        }

        $parties = Party::query()
            ->whereIn('id', array_values(array_unique($partyIds)))
            ->get()
            ->keyBy('id');

        $hasLive = $reportedUnits > 0;
        $declaredTotal = (int) $candidates->sum(fn (ElectionCandidate $candidate) => (int) $candidate->declared_votes);
        $liveTotal = (int) array_sum($totals);
        $basis = $hasLive ? 'live' : ($allowDeclared && $candidates->contains(fn (ElectionCandidate $candidate) => $candidate->declared_votes !== null) ? 'declared' : 'none');
        $shareBase = $basis === 'live'
            ? $liveTotal
            : ($basis === 'declared' ? (int) ($election->valid_votes ?? $declaredTotal) : 0);

        $rows = [];
        $seen = [];

        foreach ($candidates as $candidate) {
            $key = 'candidate:'.$candidate->id;
            $live = (int) ($totals[$key] ?? 0);
            $declared = $candidate->declared_votes;
            $votes = match ($basis) {
                'live' => $live,
                'declared' => $declared,
                default => null,
            };

            $rows[] = [
                'key' => $key,
                'id' => $candidate->id,
                'name' => $candidate->name,
                'running_mate' => $candidate->running_mate,
                'slug' => $candidate->slug,
                'party' => $this->partyPayload($candidate->party),
                'state_id' => $candidate->state_id,
                'declared_votes' => $declared,
                'live_votes' => $live,
                'votes' => $votes,
                'share' => $votes !== null && $shareBase > 0 ? round(($votes / $shareBase) * 100, 2) : null,
                'position' => null,
            ];
            $seen[$key] = true;
        }

        foreach ($totals as $key => $live) {
            if (isset($seen[$key])) {
                continue;
            }

            $partyId = (int) substr($key, strlen('party:'));
            $party = $parties->get($partyId);

            $rows[] = [
                'key' => $key,
                'id' => null,
                'name' => 'Unmapped party #'.$partyId,
                'running_mate' => null,
                'slug' => null,
                'party' => $this->partyPayload($party),
                'state_id' => null,
                'declared_votes' => null,
                'live_votes' => (int) $live,
                'votes' => $basis === 'live' ? (int) $live : null,
                'share' => $basis === 'live' && $shareBase > 0 ? round(($live / $shareBase) * 100, 2) : null,
                'position' => null,
            ];
        }

        usort($rows, function (array $a, array $b): int {
            if ($a['votes'] === null && $b['votes'] === null) {
                return strcmp($a['name'], $b['name']);
            }

            if ($a['votes'] === null) {
                return 1;
            }

            if ($b['votes'] === null) {
                return -1;
            }

            return $b['votes'] <=> $a['votes'] ?: strcmp($a['name'], $b['name']);
        });

        foreach ($rows as $index => $row) {
            if ($row['votes'] !== null) {
                $rows[$index]['position'] = $index + 1;
            }
        }

        $ranked = collect($rows)->filter(fn (array $row) => $row['votes'] !== null)->values();
        $leader = $ranked->first();
        $runnerUp = $ranked->get(1);

        return [
            'basis' => $basis,
            'has_live' => $hasLive,
            'reported_units' => $reportedUnits,
            'pending_votes' => (int) ($statuses[VerificationStatus::Pending->value] ?? 0),
            'verified_votes' => (int) ($statuses[VerificationStatus::Verified->value] ?? 0),
            'flagged_votes' => (int) ($statuses[VerificationStatus::Flagged->value] ?? 0),
            'declared_votes' => $declaredTotal,
            'live_votes' => $liveTotal,
            'valid_votes' => $basis === 'none' ? null : $shareBase,
            'candidates' => $rows,
            'leader' => $leader ? [
                'name' => $leader['name'],
                'party' => $leader['party']['acronym'] ?? null,
                'votes' => $leader['votes'],
                'share' => $leader['share'],
            ] : null,
            'margin' => $leader && $runnerUp && $leader['votes'] !== null && $runnerUp['votes'] !== null
                ? $leader['votes'] - $runnerUp['votes']
                : null,
        ];
    }

    private function candidateIndex(Election $election): array
    {
        if ($election->relationLoaded('candidates')) {
            $election->loadMissing('candidates.party');
            $candidates = $election->candidates;
        } else {
            $candidates = $election->candidates()->with('party')->get();
        }

        $byId = [];
        $byParty = [];

        foreach ($candidates as $candidate) {
            $byId[$candidate->id] = $candidate;
            $byParty[$candidate->party_id] ??= $candidate;
        }

        return ['by_id' => $byId, 'by_party' => $byParty];
    }

    private function resolveLiveRow(object $row, array $index): array
    {
        $candidateId = $row->election_candidate_id !== null ? (int) $row->election_candidate_id : null;
        $partyId = (int) $row->party_id;
        $candidate = $candidateId !== null ? ($index['by_id'][$candidateId] ?? null) : null;
        $candidate ??= $index['by_party'][$partyId] ?? null;
        $key = $candidate ? 'candidate:'.$candidate->id : 'party:'.$partyId;

        return [$key, $candidate, $partyId];
    }

    private function partyPayload(?Party $party): ?array
    {
        return $party ? [
            'name' => $party->name,
            'acronym' => $party->acronym,
            'color' => $party->color,
        ] : null;
    }

    private function resultBase(Election $election, array $filters = []): Builder
    {
        $query = DB::table('polling_unit_results as r')
            ->join('polling_units as pu', 'pu.id', '=', 'r.polling_unit_id')
            ->join('wards as w', 'w.id', '=', 'pu.ward_id')
            ->join('lgas as l', 'l.id', '=', 'w.lga_id')
            ->join('states as s', 's.id', '=', 'l.state_id')
            ->where('r.election_id', $election->id)
            ->when(! (bool) config('transparency.demo_mode', false), fn ($query) => $query->where('r.is_demo', false))
            ->where('r.verification_status', '!=', VerificationStatus::Rejected->value);

        $this->applyFilters($query, $filters);

        return $query;
    }

    private function applyFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['state_id'])) {
            $query->where('l.state_id', $filters['state_id']);
        }

        if (! empty($filters['lga_id'])) {
            $query->where('l.id', $filters['lga_id']);
        }

        if (! empty($filters['ward_id'])) {
            $query->where('w.id', $filters['ward_id']);
        }

        if (! empty($filters['polling_unit_id'])) {
            $query->where('pu.id', $filters['polling_unit_id']);
        }
    }

    private function childStats(string $level, array $config, array $filters): Collection
    {
        $query = DB::table('polling_units as pu')
            ->join('wards as w', 'w.id', '=', 'pu.ward_id')
            ->join('lgas as l', 'l.id', '=', 'w.lga_id')
            ->join('states as s', 's.id', '=', 'l.state_id');

        $this->applyFilters($query, $filters);

        return $query
            ->selectRaw("{$config['id']} as child_id, {$config['code']} as code, {$config['name']} as name, COUNT(pu.id) as unit_count, COALESCE(SUM(pu.registered_voters), 0) as registered_voters")
            ->groupBy($config['id'], $config['code'], $config['name'])
            ->get()
            ->keyBy('child_id');
    }

    private function childVotes(Election $election, string $childId, array $filters): Collection
    {
        return $this->resultBase($election, $filters)
            ->selectRaw("{$childId} as child_id, r.election_candidate_id, r.party_id, SUM(r.votes) as votes")
            ->groupBy($childId, 'r.election_candidate_id', 'r.party_id')
            ->get()
            ->groupBy('child_id');
    }

    private function childReported(Election $election, string $childId, array $filters): Collection
    {
        return $this->resultBase($election, $filters)
            ->selectRaw("{$childId} as child_id, COUNT(DISTINCT r.polling_unit_id) as reported_units")
            ->groupBy($childId)
            ->pluck('reported_units', 'child_id');
    }

    private function childStatuses(Election $election, string $childId, array $filters): Collection
    {
        return $this->resultBase($election, $filters)
            ->selectRaw("{$childId} as child_id, r.verification_status, SUM(r.votes) as votes")
            ->groupBy($childId, 'r.verification_status')
            ->get()
            ->groupBy('child_id')
            ->map(fn (Collection $rows) => $rows->pluck('votes', 'verification_status'));
    }
}
