<?php

namespace App\Http\Controllers;

use App\Models\Election;
use App\Models\Lga;
use App\Models\PollingUnitResult;
use App\Models\Ward;
use App\Support\UnitHead;
use Inertia\Inertia;
use Inertia\Response;

class LgaController extends Controller
{
    public function show(Lga $lga): Response
    {
        $lga->load(['state', 'wards.pollingUnits']);

        $elections = Election::query()->visible()->get()->map(function (Election $election) use ($lga): array {
            $results = PollingUnitResult::query()
                ->where('election_id', $election->id)
                ->whereHas('pollingUnit.ward', fn ($q) => $q->where('lga_id', $lga->id))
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

        $wardTree = $lga->wards->map(function (Ward $ward) {
            return [
                'code' => $ward->code,
                'name' => $ward->name,
                'polling_unit_count' => $ward->pollingUnits->count(),
                'registered_voters' => $ward->registered_voters ?? 0,
            ];
        });

        return Inertia::render('lgas/show', [
            'lga' => [
                'code' => $lga->code,
                'name' => $lga->name,
                'state' => $lga->state?->only(['name', 'code']),
                'registered_voters' => $lga->wards->sum(fn (Ward $w) => $w->registered_voters ?? 0),
                'ward_count' => $lga->wards->count(),
                'polling_unit_count' => $lga->wards->sum(fn (Ward $w) => $w->pollingUnits->count()),
            ],
            'wards' => $wardTree,
            'elections' => $elections,
            'head' => UnitHead::forLga($lga->id),
        ]);
    }
}
