<?php

namespace App\Http\Controllers;

use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\Lga;
use App\Models\PollingUnitResult;
use App\Models\State;
use App\Models\Ward;
use App\Support\UnitHead;
use Inertia\Inertia;
use Inertia\Response;

class StateController extends Controller
{
    public function show(State $state): Response
    {
        $state->load(['lgas.wards.pollingUnits', 'candidates.party']);

        $elections = Election::query()
            ->visible()
            ->where(fn ($query) => $query->where('state_id', $state->id)->orWhereNull('state_id'))
            ->withCount('candidates')
            ->get()
            ->map(function (Election $election) use ($state): array {
            $results = PollingUnitResult::query()
                ->where('election_id', $election->id)
                ->whereHas('pollingUnit.ward.lga', fn ($q) => $q->where('state_id', $state->id))
                ->with('party:id,name,acronym,color')
                ->get()
                ->groupBy('party_id')
                ->map(fn ($partyResults) => [
                    'party' => $partyResults->first()->party?->only(['name', 'acronym', 'color']),
                    'votes' => $partyResults->sum('votes'),
                    'units' => $partyResults->count(),
                ])
                ->sortByDesc('votes')
                ->values();

            return [
                'slug' => $election->slug,
                'name' => $election->name,
                'type_label' => $election->type->label(),
                'status' => $election->status->value,
                'status_label' => $election->status->label(),
                'results' => $results,
            ];
        });

        $lgaTree = $state->lgas->map(function (Lga $lga) {
            return [
                'code' => $lga->code,
                'name' => $lga->name,
                'ward_count' => $lga->wards->count(),
                'polling_unit_count' => $lga->wards->sum(fn (Ward $ward) => $ward->pollingUnits->count()),
                'registered_voters' => $lga->wards->sum(fn (Ward $ward) => $ward->registered_voters ?? 0),
            ];
        });

        return Inertia::render('states/show', [
            'state' => [
                'code' => $state->code,
                'name' => $state->name,
                'capital' => $state->capital,
                'zone' => $state->geopolitical_zone,
                'registered_voters' => $state->wards->sum(fn (Ward $ward) => $ward->registered_voters ?? 0),
                'lga_count' => $state->lgas->count(),
                'ward_count' => $state->lgas->sum(fn (Lga $lga) => $lga->wards->count()),
                'polling_unit_count' => $state->lgas->sum(fn (Lga $lga) => $lga->wards->sum(fn (Ward $ward) => $ward->pollingUnits->count())),
            ],
            'lgas' => $lgaTree,
            'elections' => $elections,
            'head' => UnitHead::forState($state->id),
            'candidates' => $state->candidates->map(fn (ElectionCandidate $c) => [
                'name' => $c->name,
                'party' => $c->party?->only(['name', 'acronym', 'color']),
                'declared_votes' => $c->declared_votes,
                'slug' => $c->slug,
            ]),
        ]);
    }
}
