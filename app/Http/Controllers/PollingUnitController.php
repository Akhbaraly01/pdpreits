<?php

namespace App\Http\Controllers;

use App\Models\Election;
use App\Models\PollingUnit;
use App\Models\PollingUnitResult;
use App\Support\UnitHead;
use Inertia\Inertia;
use Inertia\Response;

class PollingUnitController extends Controller
{
    public function show(PollingUnit $pollingUnit): Response
    {
        $pollingUnit->load(['ward.lga.state']);

        $elections = Election::query()->visible()->get()->map(function (Election $election) use ($pollingUnit): array {
            $results = PollingUnitResult::query()
                ->where('election_id', $election->id)
                ->where('polling_unit_id', $pollingUnit->id)
                ->with('party:id,name,acronym,color')
                ->get()
                ->map(fn ($result) => [
                    'party' => $result->party?->only(['name', 'acronym', 'color']),
                    'votes' => $result->votes,
                    'verification_status' => $result->verification_status->value,
                    'verification_label' => $result->verification_status->label(),
                ])
                ->sortByDesc('votes')
                ->values();

            $totalVotes = $results->sum('votes');

            return [
                'slug' => $election->slug,
                'name' => $election->name,
                'type_label' => $election->type->label(),
                'status' => $election->status->value,
                'status_label' => $election->status->label(),
                'total_votes' => $totalVotes,
                'results' => $results,
            ];
        });

        return Inertia::render('polling-units/show', [
            'polling_unit' => [
                'code' => $pollingUnit->code,
                'name' => $pollingUnit->name,
                'registered_voters' => $pollingUnit->registered_voters ?? 0,
                'status' => $pollingUnit->status,
                'ward' => $pollingUnit->ward?->only(['name', 'code']),
                'lga' => $pollingUnit->ward?->lga?->only(['name', 'code']),
                'state' => $pollingUnit->ward?->lga?->state?->only(['name', 'code']),
            ],
            'elections' => $elections,
            'head' => UnitHead::forPollingUnit($pollingUnit->id),
        ]);
    }
}
