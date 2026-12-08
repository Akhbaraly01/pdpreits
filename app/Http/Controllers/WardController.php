<?php

namespace App\Http\Controllers;

use App\Models\Election;
use App\Models\PollingUnit;
use App\Models\PollingUnitResult;
use App\Models\Ward;
use App\Support\UnitHead;
use Inertia\Inertia;
use Inertia\Response;

class WardController extends Controller
{
    public function show(Ward $ward): Response
    {
        $ward->load(['lga.state', 'pollingUnits']);

        $elections = Election::query()->visible()->get()->map(function (Election $election) use ($ward): array {
            $results = PollingUnitResult::query()
                ->where('election_id', $election->id)
                ->whereHas('pollingUnit', fn ($q) => $q->where('ward_id', $ward->id))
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

        $puTree = $ward->pollingUnits->map(function (PollingUnit $pu) {
            return [
                'code' => $pu->code,
                'name' => $pu->name,
                'registered_voters' => $pu->registered_voters ?? 0,
                'status' => $pu->status,
            ];
        });

        return Inertia::render('wards/show', [
            'ward' => [
                'code' => $ward->code,
                'name' => $ward->name,
                'lga' => $ward->lga?->only(['name', 'code']),
                'state' => $ward->lga?->state?->only(['name', 'code']),
                'registered_voters' => $ward->registered_voters ?? 0,
                'polling_unit_count' => $ward->pollingUnits->count(),
            ],
            'polling_units' => $puTree,
            'elections' => $elections,
            'head' => UnitHead::forWard($ward->id),
        ]);
    }
}
