<?php

namespace App\Http\Controllers;

use App\Models\Election;
use App\Models\Lga;
use App\Models\Party;
use App\Models\State;
use App\Models\Ward;
use App\Modules\Results\Services\ResultAggregator;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MapController extends Controller
{
    public function __invoke(Request $request, ResultAggregator $aggregator): Response
    {
        $electionSlug = $request->query('election', '2027-presidential-election');
        $election = Election::query()
            ->visible()
            ->where('slug', $electionSlug)
            ->with(['candidates.party'])
            ->firstOrFail();

        $level = $request->query('level', 'state');
        $parentCode = $request->query('parent');

        $center = [9.0820, 8.6753];
        $zoom = 5;
        $features = [];

        if ($level === 'state') {
            $center = [9.0820, 8.6753];
            $zoom = 5;
            $features = $this->stateFeatures($election, $aggregator);
        } elseif ($level === 'lga') {
            $state = State::query()->where('code', $parentCode)->firstOrFail();
            $center = [$state->longitude ?? 8.6753, $state->latitude ?? 9.0820];
            $zoom = 6;
            $features = $this->lgaFeatures($election, $state, $aggregator);
        } elseif ($level === 'ward') {
            $lga = Lga::query()->where('code', $parentCode)->firstOrFail();
            $center = [$lga->longitude ?? 8.6753, $lga->latitude ?? 9.0820];
            $zoom = 8;
            $features = $this->wardFeatures($election, $lga, $aggregator);
        } elseif ($level === 'polling_unit') {
            $ward = Ward::query()->where('code', $parentCode)->firstOrFail();
            $center = [$ward->longitude ?? 8.6753, $ward->latitude ?? 9.0820];
            $zoom = 10;
            $features = $this->pollingUnitFeatures($election, $ward, $aggregator);
        }

        $candidates = $election->candidates->map(function ($c) {
            return [
                'id' => $c->id,
                'name' => $c->name,
                'party' => $c->party?->only(['name', 'acronym', 'color']),
            ];
        })->values()->all();

        return Inertia::render('map', [
            'election' => [
                'slug' => $election->slug,
                'name' => $election->name,
                'type_label' => $election->type->label(),
            ],
            'level' => $level,
            'parentCode' => $parentCode,
            'center' => $center,
            'zoom' => $zoom,
            'features' => $features,
            'candidates' => $candidates,
        ]);
    }

    private function stateFeatures(Election $election, ResultAggregator $aggregator): array
    {
        return \App\Models\State::query()
            ->orderBy('name')
            ->get()
            ->map(function ($state) use ($election, $aggregator) {
                $child = $aggregator->scopedStandings($election, ['state_id' => $state->id]);
                $leader = $child['leader'] ?? null;
                $partyColor = null;
                if ($leader && $leader['party']) {
                    $party = Party::query()->where('acronym', $leader['party'])->first();
                    $partyColor = $party?->color;
                }

                return [
                    'type' => 'Feature',
                    'id' => 'state-' . $state->code,
                    'level' => 'state',
                    'code' => $state->code,
                    'name' => $state->name,
                    'latitude' => $state->latitude,
                    'longitude' => $state->longitude,
                    'center' => $state->longitude && $state->latitude
                        ? [$state->longitude, $state->latitude]
                        : null,
                    'reported_units' => $child['reported_units'],
                    'live_votes' => $child['live_votes'],
                    'leader' => $leader,
                    'color' => $partyColor,
                    'href' => '/map?level=lga&parent=' . $state->code . '&election=' . $election->slug,
                ];
            })->toArray();
    }

    private function lgaFeatures(Election $election, State $state, ResultAggregator $aggregator): array
    {
        return $state->lgas()->orderBy('name')->get()->map(function ($lga) use ($election, $aggregator) {
            $child = $aggregator->scopedStandings($election, ['lga_id' => $lga->id]);
            $leader = $child['leader'] ?? null;
            $partyColor = null;
            if ($leader && $leader['party']) {
                $party = Party::query()->where('acronym', $leader['party'])->first();
                $partyColor = $party?->color;
            }

            return [
                'type' => 'Feature',
                'id' => 'lga-' . $lga->code,
                'level' => 'lga',
                'code' => $lga->code,
                'name' => $lga->name,
                'latitude' => $lga->latitude,
                'longitude' => $lga->longitude,
                'center' => $lga->longitude && $lga->latitude
                    ? [$lga->longitude, $lga->latitude]
                    : null,
                'state_code' => $state->code,
                'reported_units' => $child['reported_units'],
                'live_votes' => $child['live_votes'],
                'leader' => $leader,
                'color' => $partyColor,
                'href' => '/map?level=ward&parent=' . $lga->code . '&election=' . $election->slug,
            ];
        })->toArray();
    }

    private function wardFeatures(Election $election, Lga $lga, ResultAggregator $aggregator): array
    {
        return $lga->wards()->orderBy('name')->get()->map(function ($ward) use ($election, $aggregator) {
            $child = $aggregator->scopedStandings($election, ['ward_id' => $ward->id]);
            $leader = $child['leader'] ?? null;
            $partyColor = null;
            if ($leader && $leader['party']) {
                $party = Party::query()->where('acronym', $leader['party'])->first();
                $partyColor = $party?->color;
            }

            return [
                'type' => 'Feature',
                'id' => 'ward-' . $ward->code,
                'level' => 'ward',
                'code' => $ward->code,
                'name' => $ward->name,
                'latitude' => null,
                'longitude' => null,
                'center' => null,
                'lga_code' => $lga->code,
                'reported_units' => $child['reported_units'],
                'live_votes' => $child['live_votes'],
                'leader' => $leader,
                'color' => $partyColor,
                'href' => '/map?level=polling_unit&parent=' . $ward->code . '&election=' . $election->slug,
            ];
        })->toArray();
    }

    private function pollingUnitFeatures(Election $election, Ward $ward, ResultAggregator $aggregator): array
    {
        $pus = $ward->pollingUnits()->orderBy('name')->get();

        $submissions = \App\Models\ResultSubmission::query()
            ->where('election_id', $election->id)
            ->whereIn('polling_unit_id', $pus->pluck('id'))
            ->where('status', '!=', 'rejected')
            ->get()
            ->keyBy('polling_unit_id');

        return $pus->map(function ($pu) use ($election, $ward, $submissions) {
            $submission = $submissions->get($pu->id);
            $leader = null;
            $partyColor = null;
            $votes = 0;

            if ($submission) {
                $result = $submission->results()
                    ->where('verification_status', '!=', 'rejected')
                    ->orderByDesc('votes')
                    ->first();
                if ($result) {
                    $leader = [
                        'name' => $result->candidate?->name,
                        'party' => $result->party?->only(['name', 'acronym', 'color']),
                        'votes' => $result->votes,
                    ];
                    $votes = $result->votes;
                    $partyColor = $result->party?->color;
                }
            }

            return [
                'type' => 'Feature',
                'id' => 'pu-' . $pu->id,
                'level' => 'polling_unit',
                'code' => $pu->code,
                'name' => $pu->name,
                'latitude' => $pu->latitude,
                'longitude' => $pu->longitude,
                'center' => $pu->latitude && $pu->longitude
                    ? [$pu->longitude, $pu->latitude]
                    : null,
                'ward_code' => $ward->code,
                'registered_voters' => $pu->registered_voters ?? 0,
                'reported_units' => $submission ? 1 : 0,
                'live_votes' => $votes,
                'leader' => $leader,
                'color' => $partyColor,
                'href' => '/elections/' . $election->slug . '/polling-units/' . $pu->code,
            ];
        })->toArray();
    }
}
