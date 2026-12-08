<?php

namespace App\Http\Controllers;

use App\Enums\ElectionStatus;
use App\Enums\ElectionType;
use App\Models\Election;
use App\Models\Lga;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\Ward;
use App\Modules\Results\Services\ResultAggregator;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(Request $request, ResultAggregator $aggregator): Response
    {
        $states = State::query()
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        $typeValues = collect(ElectionType::cases())->map(fn (ElectionType $type) => $type->value)->all();
        $requestedType = $request->string('type')->toString();
        $requestedState = strtoupper($request->string('state')->toString());
        $requestedElection = $request->string('election')->toString();

        $selectedState = $requestedState !== '' ? $states->firstWhere('code', $requestedState) : null;
        $selectedType = in_array($requestedType, $typeValues, true) ? $requestedType : null;

        $baseQuery = Election::query()
            ->visible()
            ->when($selectedState, function ($query) use ($selectedState): void {
                $query->where(function ($query) use ($selectedState): void {
                    $query->where('state_id', $selectedState->id)
                        ->orWhere('type', ElectionType::Presidential->value);
                });
            })
            ->when($selectedType, fn ($query) => $query->where('type', $selectedType));

        $selectedElection = $requestedElection !== ''
            ? (clone $baseQuery)->where('slug', $requestedElection)->first()
            : null;

        $hasFilters = $selectedState !== null || $selectedType !== null || $selectedElection !== null;

        $presidential = null;
        $stateCards = collect();
        $standings = [];

        if (! $hasFilters) {
            $presidential = Election::query()
                ->visible()
                ->where('type', ElectionType::Presidential)
                ->whereHas('candidates')
                ->with('candidates.party')
                ->orderByDesc('election_date')
                ->first();

            $governorships = Election::query()
                ->visible()
                ->where('type', ElectionType::Governorship)
                ->with(['state:id,code,name', 'candidates.party'])
                ->orderByDesc('election_date')
                ->get()
                ->unique('state_id')
                ->keyBy('state_id');

            $highlightElections = collect()
                ->when($presidential, fn ($collection) => $collection->push($presidential))
                ->concat($governorships->values());

            $standings = $aggregator->standingsFor($highlightElections);

            $stateCards = $states->map(function (State $state) use ($governorships, $standings): array {
                $election = $governorships->get($state->id);

                if (! $election) {
                    return [
                        'state' => ['code' => $state->code, 'name' => $state->name],
                        'href' => '/states/'.$state->code,
                        'awaiting' => true,
                        'reason' => 'No governorship election is on record for this state.',
                        'election' => null,
                        'candidate_count' => 0,
                        'basis' => 'none',
                        'has_live' => false,
                        'reported_units' => 0,
                        'total_units' => 0,
                        'registered_voters' => 0,
                        'live_votes' => 0,
                        'declared_votes' => 0,
                        'valid_votes' => null,
                        'leader' => null,
                        'standings' => [],
                    ];
                }

                $card = $this->electionCard($election, $standings[$election->id]);
                $card['state'] = ['code' => $state->code, 'name' => $state->name];
                $card['href'] = '/elections/'.$election->slug;

                return $card;
            })->values();
        }

        $resultsQuery = (clone $baseQuery)
            ->with(['state:id,code,name', 'candidates.party'])
            ->when($selectedElection, fn ($query) => $query->whereKey($selectedElection->id))
            ->orderByDesc('election_date')
            ->orderBy('name');

        $results = $resultsQuery->paginate(24)->withQueryString();
        $resultStandings = $aggregator->standingsFor($results->getCollection());

        $results->setCollection(
            $results->getCollection()
                ->map(fn (Election $election) => $this->electionCard($election, $resultStandings[$election->id]))
                ->values()
        );

        $electionOptions = (clone $baseQuery)
            ->with('state:id,code,name')
            ->orderByDesc('election_date')
            ->orderBy('name')
            ->get(['id', 'slug', 'name', 'type', 'election_date', 'state_id'])
            ->map(fn (Election $election) => [
                'slug' => $election->slug,
                'name' => $election->name,
                'type_label' => $election->type->label(),
                'state_code' => $election->state?->code,
                'state_name' => $election->state?->name,
            ])
            ->values();

        return Inertia::render('home', [
            'presidency' => $presidential ? $this->electionCard($presidential, $standings[$presidential->id], null) : null,
            'stateCards' => $stateCards,
            'explorer' => $results,
            'filters' => [
                'state' => $selectedState?->code,
                'type' => $selectedType,
                'election' => $selectedElection?->slug,
            ],
            'filterOptions' => [
                'states' => $states->map(fn (State $state) => ['code' => $state->code, 'name' => $state->name])->values(),
                'types' => collect(ElectionType::cases())
                    ->map(fn (ElectionType $type) => ['value' => $type->value, 'label' => $type->label()])
                    ->values(),
                'elections' => $electionOptions,
            ],
            'archive' => [
                'total' => Election::query()->visible()->count(),
                'upcoming' => Election::query()->visible()->where('status', ElectionStatus::Upcoming)->count(),
                'archived' => Election::query()->visible()->where('status', ElectionStatus::Archived)->count(),
            ],
            'coverage' => [
                'states' => State::query()->count(),
                'lgas' => Lga::query()->count(),
                'wards' => Ward::query()->count(),
                'polling_units' => PollingUnit::query()->count(),
                'registered_voters' => (int) PollingUnit::query()->sum('registered_voters'),
            ],
        ]);
    }

    private function electionCard(Election $election, array $standing, ?int $limit = 4): array
    {
        $candidates = collect($standing['candidates']);
        $upcoming = $election->status === ElectionStatus::Upcoming;
        $rows = $limit === null ? $candidates : $candidates->take($limit);

        return [
            'state' => $election->state ? ['code' => $election->state->code, 'name' => $election->state->name] : null,
            'href' => '/elections/'.$election->slug,
            'awaiting' => false,
            'reason' => null,
            'election' => [
                'slug' => $election->slug,
                'name' => $election->name,
                'type' => $election->type->value,
                'type_label' => $election->type->label(),
                'status' => $election->status->value,
                'status_label' => $election->status->label(),
                'election_date' => $election->election_date?->toDateString(),
            ],
            'candidate_count' => $election->candidates->count(),
            'basis' => $standing['basis'],
            'has_live' => $standing['has_live'],
            'reported_units' => $standing['reported_units'],
            'total_units' => (int) ($election->total_units ?? 0),
            'registered_voters' => (int) ($election->registered_voters ?? 0),
            'live_votes' => $standing['live_votes'],
            'declared_votes' => $standing['declared_votes'],
            'valid_votes' => $standing['valid_votes'],
            'leader' => $standing['leader'],
            'standings' => $rows->map(fn (array $candidate) => [
                'id' => $candidate['id'],
                'name' => $candidate['name'],
                'party' => $candidate['party'],
                'votes' => $candidate['votes'] ?? ($upcoming ? 0 : null),
                'share' => $candidate['share'] ?? ($upcoming ? 0 : null),
                'position' => $candidate['position'],
            ])->values()->all(),
        ];
    }
}
