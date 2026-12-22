<?php

namespace App\Http\Controllers;

use App\Enums\ElectionStatus;
use App\Enums\ElectionType;
use App\Models\Election;
use App\Modules\Results\Services\ResultAggregator;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ElectionController extends Controller
{
    private const FILTERABLE = [
        ElectionStatus::Upcoming,
        ElectionStatus::Live,
        ElectionStatus::Collation,
        ElectionStatus::Declared,
        ElectionStatus::Archived,
    ];

    public function index(Request $request): Response
    {
        $requestedStatus = (string) $request->query('status', 'all');
        $statusFilter = collect(self::FILTERABLE)
            ->first(fn (ElectionStatus $status) => $status->value === $requestedStatus);

        $requestedType = (string) $request->query('type', 'all');
        $typeFilter = collect(ElectionType::cases())
            ->first(fn (ElectionType $type) => $type->value === $requestedType);

        $base = Election::query()->visible();

        $statusCounts = (clone $base)
            ->when($typeFilter, fn ($query) => $query->where('type', $typeFilter))
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $typeCounts = (clone $base)
            ->when($statusFilter, fn ($query) => $query->where('status', $statusFilter))
            ->selectRaw('type, count(*) as aggregate')
            ->groupBy('type')
            ->pluck('aggregate', 'type');

        $elections = (clone $base)
            ->when($statusFilter, fn ($query) => $query->where('status', $statusFilter))
            ->when($typeFilter, fn ($query) => $query->where('type', $typeFilter))
            ->with([
                'dataSource:id,name,publisher,reliability',
                'state:id,name,code',
            ])
            ->withCount([
                'candidates' => fn ($query) => $query
                    ->when(! (bool) config('transparency.demo_mode', false), fn ($query) => $query->where('is_demo', false)),
            ])
            ->orderByDesc('election_date')
            ->orderBy('name')
            ->paginate(24)
            ->withQueryString();

        $elections->getCollection()->transform(fn (Election $election) => [
            'slug' => $election->slug,
            'name' => $election->name,
            'type' => $election->type->value,
            'type_label' => $election->type->label(),
            'scope' => $this->scope($election->type),
            'status' => $election->status->value,
            'status_label' => $election->status->label(),
            'election_date' => $election->election_date?->toDateString(),
            'description' => $election->description,
            'is_demo' => $election->is_demo,
            'candidate_count' => $election->candidates_count,
            'data_source' => $election->dataSource?->name,
            'state' => $election->state?->only(['code', 'name']),
        ]);

        return Inertia::render('elections/index', [
            'elections' => $elections,
            'filter' => $statusFilter?->value ?? 'all',
            'type_filter' => $typeFilter?->value ?? 'all',
            'counts' => [
                'total' => (clone $base)->count(),
                'upcoming' => (int) ($statusCounts[ElectionStatus::Upcoming->value] ?? 0),
                'live' => (int) ($statusCounts[ElectionStatus::Live->value] ?? 0)
                    + (int) ($statusCounts[ElectionStatus::Collation->value] ?? 0),
                'declared' => (int) ($statusCounts[ElectionStatus::Declared->value] ?? 0),
                'archived' => (int) ($statusCounts[ElectionStatus::Archived->value] ?? 0),
            ],
            'types' => collect(ElectionType::cases())
                ->map(fn (ElectionType $type) => [
                    'value' => $type->value,
                    'label' => $type->label(),
                    'scope' => $this->scope($type),
                    'count' => (int) ($typeCounts[$type->value] ?? 0),
                ])
                ->values()
                ->all(),
            'total' => $elections->total(),
        ]);
    }

    private function scope(ElectionType $type): string
    {
        return match ($type) {
            ElectionType::Presidential, ElectionType::Senatorial, ElectionType::HouseOfRepresentatives => 'Federal',
            ElectionType::Governorship, ElectionType::StateAssembly => 'State',
            ElectionType::LocalGovernment => 'Local',
        };
    }

    public function show(Election $election, ResultAggregator $aggregator): Response
    {
        $election = Election::query()
            ->visible()
            ->where('slug', $election->slug)
            ->with([
                'dataSource:id,name,publisher,url,retrieved_at,reliability',
                'candidates' => fn ($query) => $query
                    ->when(! (bool) config('transparency.demo_mode', false), fn ($query) => $query->where('is_demo', false))
                    ->with([
                        'party:id,name,acronym,color',
                        'state:id,name',
                        'resultsSource:id,name,publisher,url,retrieved_at,reliability',
                    ])
                    ->orderByRaw('declared_votes is null')
                    ->orderByDesc('declared_votes')
                    ->orderBy('name'),
            ])
            ->firstOrFail();

        $validVotes = $election->valid_votes ?: $election->candidates->sum('declared_votes');
        $candidates = $election->candidates->values()->map(function ($candidate, int $index) use ($validVotes) {
            $share = $validVotes > 0 && $candidate->declared_votes !== null
                ? round(($candidate->declared_votes / $validVotes) * 100, 2)
                : null;

            return [
                'id' => $candidate->id,
                'name' => $candidate->name,
                'running_mate' => $candidate->running_mate,
                'slug' => $candidate->slug,
                'party' => $candidate->party?->only(['name', 'acronym', 'color']),
                'state' => $candidate->state?->name,
                'declared_votes' => $candidate->declared_votes,
                'share' => $share,
                'position' => $candidate->declared_votes !== null ? $index + 1 : null,
                'is_demo' => $candidate->is_demo,
                'source' => $candidate->resultsSource ? [
                    'name' => $candidate->resultsSource->name,
                    'publisher' => $candidate->resultsSource->publisher,
                    'url' => $candidate->resultsSource->url,
                    'retrieved_at' => $candidate->resultsSource->retrieved_at?->toIso8601String(),
                    'reliability_label' => $candidate->resultsSource->reliability->label(),
                ] : null,
            ];
        });

        $standing = $aggregator->standings($election);
        $liveById = collect($standing['candidates'])->filter(fn (array $candidate) => $candidate['id'] !== null)->keyBy('id');
        $candidates = $candidates->map(function (array $candidate) use ($liveById, $standing): array {
            $live = $liveById->get($candidate['id']);

            $candidate['live_votes'] = $live['live_votes'] ?? 0;
            $candidate['effective_votes'] = $live['votes'] ?? null;
            $candidate['effective_basis'] = $standing['basis'];

            return $candidate;
        });

        $ranked = $candidates->filter(fn (array $candidate) => $candidate['declared_votes'] !== null)->values();
        $leader = $ranked->first();
        $runnerUp = $ranked->get(1);

        $childLevel = match ($election->type) {
            ElectionType::Presidential => 'state',
            ElectionType::Governorship => 'lga',
            default => null,
        };
        $childFilters = $childLevel === 'lga' && $election->state_id
            ? ['state_id' => $election->state_id]
            : [];

        $children = $childLevel ? $aggregator->breakdown($election, $childLevel, $childFilters) : null;

        // Ballot-accounting totals for the whole election scope (national
        // for presidential, the election's state for governorships), merged
        // over the legacy election-level metric columns.
        $totals = $aggregator->scopeTotals(
            $election,
            $election->type === ElectionType::Governorship && $election->state_id
                ? ['state_id' => $election->state_id]
                : [],
        );
        $mergedRegistered = $totals['registered_voters'] > 0 ? $totals['registered_voters'] : $election->registered_voters;
        $mergedAccredited = $totals['accredited_voters'] ?? $election->accredited_voters;

        if ($children) {
            $children['rows'] = collect($children['rows'])->map(function (array $row) use ($election, $childLevel): array {
                $row['href'] = '/elections/'.$election->slug.'/'.($childLevel === 'state' ? 'states' : 'lgas').'/'.$row['code'];

                return $row;
            })->all();
        }

        return Inertia::render('elections/show', [
            'election' => [
                'slug' => $election->slug,
                'name' => $election->name,
                'type_label' => $election->type->label(),
                'status' => $election->status->value,
                'status_label' => $election->status->label(),
                'election_date' => $election->election_date?->toDateString(),
                'description' => $election->description,
                'is_demo' => $election->is_demo,
                'metrics' => [
                    'registered_voters' => $mergedRegistered,
                    'accredited_voters' => $mergedAccredited,
                    'total_votes_cast' => $totals['cast_votes'] ?? $election->total_votes_cast,
                    'ballots_issued' => $totals['ballots_issued'] ?? null,
                    'valid_votes' => $totals['valid_votes'] ?? $election->valid_votes,
                    'rejected_votes' => $totals['rejected_votes'] ?? $election->rejected_votes,
                    'total_units' => $election->total_units,
                    'reporting_units' => $election->reporting_units,
                    'turnout' => $mergedRegistered > 0 && $mergedAccredited !== null
                        ? round(($mergedAccredited / $mergedRegistered) * 100, 2)
                        : null,
                    'reporting' => $election->total_units > 0 && $election->reporting_units !== null
                        ? round(($election->reporting_units / $election->total_units) * 100, 2)
                        : null,
                ],
                'leader' => $leader ? [
                    'name' => $leader['name'],
                    'party' => $leader['party']['acronym'] ?? null,
                    'votes' => $leader['declared_votes'],
                    'share' => $leader['share'],
                ] : null,
                'margin' => $leader && $runnerUp && $leader['declared_votes'] !== null && $runnerUp['declared_votes'] !== null
                    ? $leader['declared_votes'] - $runnerUp['declared_votes']
                    : null,
                'live_leader' => $standing['leader'],
                'live_margin' => $standing['margin'],
            ],
            'live' => [
                'basis' => $standing['basis'],
                'has_live' => $standing['has_live'],
                'reported_units' => $standing['reported_units'],
                'pending_votes' => $standing['pending_votes'],
                'verified_votes' => $standing['verified_votes'],
                'flagged_votes' => $standing['flagged_votes'],
                'live_votes' => $standing['live_votes'],
                'declared_votes' => $standing['declared_votes'],
                'valid_votes' => $standing['valid_votes'],
                'candidates' => array_slice($standing['candidates'], 0, 10),
            ],
            'children' => $children,
            'totals' => $totals,
            'candidates' => $candidates,
            'source' => $election->dataSource ? [
                'name' => $election->dataSource->name,
                'publisher' => $election->dataSource->publisher,
                'url' => $election->dataSource->url,
                'retrieved_at' => $election->dataSource->retrieved_at?->toIso8601String(),
                'reliability_label' => $election->dataSource->reliability->label(),
            ] : null,
        ]);
    }
}
