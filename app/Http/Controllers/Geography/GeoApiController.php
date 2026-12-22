<?php

namespace App\Http\Controllers\Geography;

use App\Http\Controllers\Controller;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\Lga;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\Ward;
use Illuminate\Http\Request;

class GeoApiController extends Controller
{
    public function states(): array
    {
        return State::query()
            ->withCount(['lgas', 'wards'])
            ->withSum('wards', 'registered_voters')
            ->addSelect([
                'polling_unit_count' => PollingUnit::query()
                    ->selectRaw('count(*)')
                    ->join('wards', 'wards.id', '=', 'polling_units.ward_id')
                    ->join('lgas', 'lgas.id', '=', 'wards.lga_id')
                    ->whereColumn('lgas.state_id', 'states.id'),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn ($s) => [
                'code' => $s->code,
                'name' => $s->name,
                'latitude' => $s->latitude,
                'longitude' => $s->longitude,
                'lga_count' => (int) $s->lgas_count,
                'ward_count' => (int) $s->wards_count,
                'polling_unit_count' => (int) ($s->polling_unit_count ?? 0),
                'registered_voters' => (int) ($s->wards_sum_registered_voters ?? 0),
            ])
            ->toArray();
    }

    public function lgas(Request $request): array
    {
        $stateCode = $request->query('state');
        $state = State::query()->where('code', $stateCode)->firstOrFail();

        return $state->lgas()
            ->withCount('wards')
            ->withSum('wards', 'registered_voters')
            ->addSelect([
                'polling_unit_count' => PollingUnit::query()
                    ->selectRaw('count(*)')
                    ->join('wards', 'wards.id', '=', 'polling_units.ward_id')
                    ->whereColumn('wards.lga_id', 'lgas.id'),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn ($l) => [
                'id' => $l->id,
                'code' => $l->code,
                'name' => $l->name,
                'latitude' => $l->latitude,
                'longitude' => $l->longitude,
                'ward_count' => (int) $l->wards_count,
                'polling_unit_count' => (int) ($l->polling_unit_count ?? 0),
                'registered_voters' => (int) ($l->wards_sum_registered_voters ?? 0),
            ])
            ->toArray();
    }

    public function wards(Request $request): array
    {
        $lgaCode = $request->query('lga');
        $lga = Lga::query()->where('code', $lgaCode)->firstOrFail();

        return $lga->wards()
            ->withCount('pollingUnits')
            ->orderBy('name')
            ->get()
            ->map(fn ($w) => [
                'id' => $w->id,
                'code' => $w->code,
                'name' => $w->name,
                'polling_unit_count' => (int) $w->polling_units_count,
                'registered_voters' => (int) ($w->registered_voters ?? 0),
            ])
            ->toArray();
    }

    public function pollingUnits(Request $request): array
    {
        $wardCode = $request->query('ward');
        $ward = Ward::query()->where('code', $wardCode)->firstOrFail();

        return $ward->pollingUnits()
            ->orderBy('name')
            ->get()
            ->map(fn ($pu) => [
                'id' => $pu->id,
                'code' => $pu->code,
                'name' => $pu->name,
                'registered_voters' => $pu->registered_voters ?? 0,
                'status' => $pu->status,
                'latitude' => $pu->latitude,
                'longitude' => $pu->longitude,
            ])
            ->toArray();
    }

    public function elections(): array
    {
        return Election::query()
            ->visible()
            ->whereIn('status', ['archived', 'declared', 'live', 'collation'])
            ->orderByDesc('election_date')
            ->get()
            ->map(fn ($e) => [
                'slug' => $e->slug,
                'name' => $e->name,
                'type_label' => $e->type->label(),
                'status' => $e->status->value,
                'status_label' => $e->status->label(),
                'election_date' => $e->election_date?->toDateString(),
                'candidate_count' => $e->candidates()->count(),
            ])
            ->toArray();
    }

    public function electionCandidates(Request $request, string $election): array
    {
        $e = Election::query()->where('slug', $election)->firstOrFail();
        $stateCode = $request->query('state');

        $query = ElectionCandidate::query()->where('election_id', $e->id);

        if ($e->state_id !== null) {
            $query->where('state_id', $e->state_id);
        } elseif ($stateCode) {
            $state = State::query()->where('code', $stateCode)->firstOrFail();
            $query->where(function ($q) use ($state) {
                $q->whereNull('state_id')->orWhere('state_id', $state->id);
            });
        }

        return $query->with('party:id,name,acronym,color')
            ->orderBy('name')
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'party_id' => $c->party_id,
                'party' => $c->party?->only(['name', 'acronym', 'color']),
                'running_mate' => $c->running_mate,
                'declared_votes' => $c->declared_votes,
            ])
            ->toArray();
    }
}
