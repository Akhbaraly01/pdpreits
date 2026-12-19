<?php

namespace App\Http\Controllers;

use App\Models\Faq;
use App\Models\MediaCitation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PublicContentController extends Controller
{
    public function privacy(): Response
    {
        return Inertia::render('privacy');
    }

    public function terms(): Response
    {
        return Inertia::render('terms');
    }

    public function coverage(): Response
    {
        $demoMode = (bool) config('transparency.demo_mode', false);

        $rows = \Illuminate\Support\Facades\DB::table('states')
            ->leftJoin('lgas', 'lgas.state_id', '=', 'states.id')
            ->leftJoin('wards', 'wards.lga_id', '=', 'lgas.id')
            ->leftJoin('polling_units', 'polling_units.ward_id', '=', 'wards.id')
            ->selectRaw('states.code, states.name, COUNT(DISTINCT polling_units.id) as polling_units, COALESCE(SUM(polling_units.registered_voters), 0) as registered_voters')
            ->groupBy('states.id', 'states.code', 'states.name')
            ->orderBy('states.name')
            ->get();

        // Reporting units per state in one joined aggregate (a whereIn with
        // every reporting unit would exceed the Postgres parameter limit).
        $reportingByState = \App\Models\PollingUnitResult::query()
            ->when(! $demoMode, fn ($q) => $q->where('polling_unit_results.is_demo', false))
            ->where('polling_unit_results.verification_status', '!=', 'rejected')
            ->join('polling_units', 'polling_units.id', '=', 'polling_unit_results.polling_unit_id')
            ->join('wards', 'wards.id', '=', 'polling_units.ward_id')
            ->join('lgas', 'lgas.id', '=', 'wards.lga_id')
            ->selectRaw('lgas.state_id, COUNT(DISTINCT polling_unit_results.polling_unit_id) as reported')
            ->groupBy('lgas.state_id')
            ->pluck('reported', 'state_id')
            ->all();

        $stateIds = \App\Models\State::query()->pluck('id', 'code')->all();

        $rows = $rows->map(function ($row) use ($reportingByState, $stateIds) {
            $reported = (int) ($reportingByState[$stateIds[$row->code] ?? 0] ?? 0);
            $total = (int) $row->polling_units;

            return [
                'code' => $row->code,
                'name' => $row->name,
                'polling_units' => $total,
                'reporting_units' => min($reported, $total),
                'coverage_percent' => $total > 0 ? round(min($reported, $total) / $total * 100, 1) : 0.0,
                'registered_voters' => (int) $row->registered_voters,
            ];
        })->values()->all();

        $totalUnits = array_sum(array_column($rows, 'polling_units'));
        $totalReported = array_sum(array_column($rows, 'reporting_units'));

        return Inertia::render('coverage', [
            'states' => $rows,
            'summary' => [
                'polling_units' => $totalUnits,
                'reporting_units' => $totalReported,
                'coverage_percent' => $totalUnits > 0 ? round($totalReported / $totalUnits * 100, 1) : 0.0,
                'registered_voters' => array_sum(array_column($rows, 'registered_voters')),
            ],
            'demo' => $demoMode,
        ]);
    }

    public function faq(Request $request): Response
    {
        $category = $request->query('category');

        $query = Faq::query()->active()->orderBy('sort_order')->orderBy('id');

        if ($category) {
            $query->where('category', $category);
        }

        return Inertia::render('faq', [
            'faqs' => $query->get()->all(),
            'categories' => Faq::query()->where('is_active', true)->distinct()->orderBy('category')->pluck('category')->all(),
            'activeCategory' => $category,
            'media' => MediaCitation::query()->active()->orderByDesc('published_at')->limit(6)->get()->all(),
        ]);
    }
}
