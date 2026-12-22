<?php

namespace App\Http\Controllers;

use App\Enums\ElectionType;
use App\Models\Election;
use App\Models\Lga;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\Ward;
use App\Modules\Results\Services\ResultAggregator;
use Inertia\Inertia;
use Inertia\Response;

class ElectionResultsController extends Controller
{
    public function state(Election $election, State $state, ResultAggregator $aggregator): Response
    {
        $election = $this->visibleElection($election);
        abort_unless($election->type === ElectionType::Presidential, 404);

        return $this->render($election, $state, null, null, null, 'state', $aggregator);
    }

    public function lga(Election $election, Lga $lga, ResultAggregator $aggregator): Response
    {
        $election = $this->visibleElection($election);
        $lga->load('state:id,code,name');

        abort_unless(in_array($election->type, [ElectionType::Presidential, ElectionType::Governorship], true), 404);

        if ($election->type === ElectionType::Governorship) {
            abort_unless((int) $election->state_id === (int) $lga->state_id, 404);
        }

        return $this->render($election, $lga->state, $lga, null, null, 'lga', $aggregator);
    }

    public function ward(Election $election, Ward $ward, ResultAggregator $aggregator): Response
    {
        $election = $this->visibleElection($election);
        $ward->load('lga.state:id,code,name');

        if ($election->type === ElectionType::Governorship) {
            abort_unless((int) $election->state_id === (int) $ward->lga->state_id, 404);
        }

        return $this->render($election, $ward->lga->state, $ward->lga, $ward, null, 'ward', $aggregator);
    }

    public function pollingUnit(Election $election, PollingUnit $pollingUnit, ResultAggregator $aggregator): Response
    {
        $election = $this->visibleElection($election);
        $pollingUnit->load('ward.lga.state:id,code,name');

        if ($election->type === ElectionType::Governorship) {
            abort_unless((int) $election->state_id === (int) $pollingUnit->ward->lga->state_id, 404);
        }

        return $this->render(
            $election,
            $pollingUnit->ward->lga->state,
            $pollingUnit->ward->lga,
            $pollingUnit->ward,
            $pollingUnit,
            'polling_unit',
            $aggregator,
        );
    }

    private function render(
        Election $election,
        State $state,
        ?Lga $lga,
        ?Ward $ward,
        ?PollingUnit $pollingUnit,
        string $level,
        ResultAggregator $aggregator,
    ): Response {
        $election->loadMissing(['candidates.party', 'state:id,code,name']);

        $scopeFilters = match ($level) {
            'state' => ['state_id' => $state->id],
            'lga' => ['lga_id' => $lga?->id],
            'ward' => ['ward_id' => $ward?->id],
            'polling_unit' => ['polling_unit_id' => $pollingUnit?->id],
        };

        $standing = $aggregator->scopedStandings($election, $scopeFilters);

        $children = match ($level) {
            'state' => $aggregator->breakdown($election, 'lga', ['state_id' => $state->id]),
            'lga' => $aggregator->breakdown($election, 'ward', ['lga_id' => $lga?->id]),
            'ward' => $aggregator->breakdown($election, 'polling_unit', ['ward_id' => $ward?->id]),
            'polling_unit' => null,
        };

        if ($children) {
            $segment = match ($children['level']) {
                'lga' => 'lgas',
                'ward' => 'wards',
                'polling_unit' => 'polling-units',
            };

            $children['rows'] = collect($children['rows'])->map(function (array $row) use ($election, $segment): array {
                $row['href'] = '/elections/'.$election->slug.'/'.$segment.'/'.$row['code'];

                return $row;
            })->all();
        }

        $detail = $level === 'polling_unit' ? $aggregator->pollingUnitDetail($election, $pollingUnit) : null;

        $breadcrumbs = [
            ['label' => 'Elections', 'href' => '/elections'],
            ['label' => $election->name, 'href' => '/elections/'.$election->slug],
        ];

        if ($level !== 'state' && $election->type === ElectionType::Presidential) {
            $breadcrumbs[] = [
                'label' => $state->name,
                'href' => '/elections/'.$election->slug.'/states/'.$state->code,
            ];
        }

        if ($level === 'ward' || $level === 'polling_unit') {
            $breadcrumbs[] = [
                'label' => $lga->name,
                'href' => '/elections/'.$election->slug.'/lgas/'.$lga->code,
            ];
        }

        if ($level === 'polling_unit') {
            $breadcrumbs[] = [
                'label' => $ward->name,
                'href' => '/elections/'.$election->slug.'/wards/'.$ward->code,
            ];
        }

        $currentLabel = match ($level) {
            'state' => $state->name,
            'lga' => $lga->name,
            'ward' => $ward->name,
            'polling_unit' => $pollingUnit->name,
        };

        return Inertia::render('results/scope', [
            'election' => [
                'slug' => $election->slug,
                'name' => $election->name,
                'type_label' => $election->type->label(),
                'status' => $election->status->value,
                'status_label' => $election->status->label(),
                'election_date' => $election->election_date?->toDateString(),
                'state' => $election->state?->only(['code', 'name']),
                'total_units' => (int) ($election->total_units ?? 0),
                'registered_voters' => (int) ($election->registered_voters ?? 0),
            ],
            'scope' => [
                'level' => $level,
                'label' => $currentLabel,
                'state' => $state->only(['code', 'name']),
                'lga' => $lga?->only(['code', 'name']),
                'ward' => $ward?->only(['code', 'name']),
                'polling_unit' => $pollingUnit ? [
                    'code' => $pollingUnit->code,
                    'name' => $pollingUnit->name,
                    'registered_voters' => $pollingUnit->registered_voters,
                ] : null,
            ],
            'breadcrumbs' => $breadcrumbs,
            'standing' => [
                'basis' => $standing['basis'],
                'has_live' => $standing['has_live'],
                'reported_units' => $standing['reported_units'],
                'pending_votes' => $standing['pending_votes'],
                'verified_votes' => $standing['verified_votes'],
                'flagged_votes' => $standing['flagged_votes'],
                'live_votes' => $standing['live_votes'],
                'declared_votes' => $standing['declared_votes'],
                'valid_votes' => $standing['valid_votes'],
                'leader' => $standing['leader'],
                'margin' => $standing['margin'],
                'candidates' => $standing['candidates'],
            ],
            'children' => $children,
            'detail' => $detail,
            'totals' => $aggregator->scopeTotals($election, $scopeFilters),
        ]);
    }

    private function visibleElection(Election $election): Election
    {
        return Election::query()
            ->visible()
            ->where('slug', $election->slug)
            ->firstOrFail();
    }
}
