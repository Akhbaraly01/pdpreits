<?php

namespace App\Http\Controllers\Discrepancy;

use App\Http\Controllers\Controller;
use App\Http\Requests\Discrepancy\StoreDiscrepancyReportRequest;
use App\Http\Requests\Discrepancy\UpdateDiscrepancyReportRequest;
use App\Models\DiscrepancyReport;
use App\Models\Election;
use App\Models\PollingUnit;
use App\Models\State;
use App\Support\AgentScope;
use App\Support\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DiscrepancyReportController extends Controller
{
    public function create(Request $request): Response
    {
        $elections = Election::query()
            ->visible()
            ->orderByDesc('election_date')
            ->get()
            ->map(fn ($e) => [
                'id' => $e->id,
                'name' => $e->name,
                'slug' => $e->slug,
                'type_label' => $e->type->label(),
                'status' => $e->status->value,
                'status_label' => $e->status->label(),
                'election_date' => $e->election_date?->toDateString(),
            ]);

        return Inertia::render('discrepancy/create', [
            'elections' => $elections,
            'states' => State::query()
                ->orderBy('name')
                ->get()
                ->map(fn ($s) => ['code' => $s->code, 'name' => $s->name]),
        ]);
    }

    public function store(StoreDiscrepancyReportRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $pollingUnit = PollingUnit::query()
            ->with('ward.lga')
            ->findOrFail($validated['polling_unit_id']);

        $report = DiscrepancyReport::create([
            'election_id' => $validated['election_id'],
            'polling_unit_id' => $pollingUnit->id,
            'state_id' => $pollingUnit->ward?->lga?->state_id,
            'lga_id' => $pollingUnit->ward?->lga_id,
            'ward_id' => $pollingUnit->ward_id,
            'reported_by' => $request->user()?->id,
            'reported_by_name' => $validated['reported_by_name'] ?? null,
            'reported_by_email' => $validated['reported_by_email'] ?? null,
            'description' => $validated['description'],
            'agent_reported_votes' => $validated['agent_reported_votes'] ?? null,
            'inec_reported_votes' => $validated['inec_reported_votes'] ?? null,
            'evidence_files' => $validated['evidence_files'] ?? null,
            'status' => 'pending',
        ]);

        AuditLogger::record(
            'discrepancy.reported',
            $report,
            null,
            [
                'election_id' => $report->election_id,
                'polling_unit_id' => $report->polling_unit_id,
                'reference' => $report->reference,
                'status' => $report->status,
            ],
            $request->user()?->id,
        );

        return redirect()
            ->route('discrepancies.show', $report)
            ->with('success', "Discrepancy report {$report->reference} submitted successfully.");
    }

    public function show(Request $request, DiscrepancyReport $report): Response
    {
        $this->assertCanAccessReport($request, $report);

        $report->load([
            'election', 'pollingUnit.ward.lga.state', 'reportedBy', 'reviewer',
        ]);

        $user = $request->user();

        return Inertia::render('discrepancy/show', [
            'report' => [
                'id' => $report->id,
                'reference' => $report->reference,
                'election' => $report->election?->only(['name', 'slug', 'type', 'status', 'election_date']),
                'polling_unit' => $report->pollingUnit?->only(['name', 'code', 'registered_voters', 'status']),
                'ward' => $report->pollingUnit?->ward?->only(['name', 'code']),
                'lga' => $report->pollingUnit?->ward?->lga?->only(['name', 'code']),
                'state' => $report->pollingUnit?->ward?->lga?->state?->only(['name', 'code']),
                'reported_by' => $report->reportedBy?->only(['name', 'email']),
                'reported_by_name' => $report->reported_by_name,
                'reported_by_email' => $report->reported_by_email,
                'description' => $report->description,
                'agent_reported_votes' => $report->agent_reported_votes,
                'inec_reported_votes' => $report->inec_reported_votes,
                'evidence_files' => collect($report->evidence_files ?? [])
                    ->map(fn ($path) => [
                        'path' => (string) $path,
                        'name' => basename((string) $path),
                    ])
                    ->values()
                    ->all(),
                'status' => $report->status->value,
                'status_label' => $report->status->label(),
                'reviewed_by' => $report->reviewer?->only(['name', 'email']),
                'reviewed_at' => $report->reviewed_at?->toIso8601String(),
                'review_notes' => $report->review_notes,
                'resolution' => $report->resolution,
                'resolution_label' => $report->resolution?->label(),
                'created_at' => $report->created_at->toIso8601String(),
                'can_review' => (bool) (($user?->canVerify() || $user?->isAdmin()) && $report->reported_by !== $user?->id),
                'can_delete' => (bool) $user?->canManageUsers(),
            ],
        ]);
    }

    public function index(Request $request): Response
    {
        $query = $this->scopeReports(DiscrepancyReport::query(), $request)
            ->with(['election', 'pollingUnit', 'reportedBy', 'reviewer'])
            ->latest('created_at');

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('resolution')) {
            $query->where('resolution', $request->query('resolution'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($q) use ($search): void {
                $q->where('reference', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('pollingUnit', fn ($pu) => $pu
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%"));
            });
        }

        $reports = $query->paginate(15)->through(fn ($r) => [
            'id' => $r->id,
            'reference' => $r->reference,
            'election' => $r->election?->name,
            'polling_unit' => $r->pollingUnit?->name,
            'status' => $r->status->value,
            'status_label' => $r->status->label(),
            'resolution' => $r->resolution,
            'resolution_label' => $r->resolution?->label(),
            'reported_by' => $r->reportedBy?->name,
            'created_at' => $r->created_at->toIso8601String(),
        ]);

        return Inertia::render('discrepancy/index', [
            'reports' => $reports,
            'statuses' => [
                ['value' => 'pending', 'label' => 'Pending'],
                ['value' => 'under_review', 'label' => 'Under Review'],
                ['value' => 'confirmed', 'label' => 'Confirmed'],
                ['value' => 'dismissed', 'label' => 'Dismissed'],
                ['value' => 'partially_confirmed', 'label' => 'Partially Confirmed'],
            ],
            'resolutions' => [
                ['value' => 'confirmed', 'label' => 'Confirmed'],
                ['value' => 'dismissed', 'label' => 'Dismissed'],
                ['value' => 'partially_confirmed', 'label' => 'Partially Confirmed'],
            ],
            'filters' => [
                'status' => $request->query('status', ''),
                'resolution' => $request->query('resolution', ''),
                'search' => $request->query('search', ''),
            ],
        ]);
    }

    public function update(UpdateDiscrepancyReportRequest $request, DiscrepancyReport $report): RedirectResponse
    {
        $this->assertCanAccessReport($request, $report);
        abort_if($report->reported_by === $request->user()?->id, 403, 'You cannot review your own discrepancy report.');

        $validated = $request->validated();

        $oldValues = [
            'status' => $report->status->value,
            'resolution' => $report->resolution,
            'review_notes' => $report->review_notes,
        ];

        $report->update([
            'status' => $validated['status'],
            'review_notes' => $validated['review_notes'] ?? null,
            'resolution' => $validated['resolution'] ?? null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        AuditLogger::record(
            'discrepancy.updated',
            $report,
            $oldValues,
            [
                'status' => $report->status->value,
                'resolution' => $report->resolution,
                'review_notes' => $report->review_notes,
            ],
            $request->user()->id,
        );

        return redirect()
            ->route('discrepancies.show', $report)
            ->with('success', "Discrepancy report {$report->reference} updated successfully.");
    }

    public function destroy(DiscrepancyReport $report, Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user?->canManageUsers()) {
            return back()->with('error', 'You do not have permission to delete this report.');
        }

        $reportName = $report->reference;
        $report->delete();

        AuditLogger::record(
            'discrepancy.deleted',
            null,
            ['reference' => $reportName, 'election_id' => $report->election_id],
            null,
            $request->user()->id,
        );

        return back()->with('success', "Discrepancy report {$reportName} deleted successfully.");
    }

    /**
     * Reports visible to the signed-in user: their own reports, plus every
     * report inside their placement. National roles and legacy unplaced
     * non-agent read-only accounts (e.g. viewers) see everything, matching
     * AgentScope::scopeSubmissions; placed officers are area-scoped and
     * unplaced field agents fail closed to their own reports.
     */
    private function scopeReports(Builder $query, Request $request): Builder
    {
        $user = $request->user();
        if ($user === null || $user->hierarchy()->isNational()) {
            return $query;
        }

        if (AgentScope::levelFor($user) === null && ! AgentScope::isAgentRole($user)) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user): void {
            $q->where('reported_by', $user->id);

            match (AgentScope::levelFor($user)) {
                'polling_unit' => $q->orWhere('polling_unit_id', $user->polling_unit_id),
                'ward' => $q->orWhere('ward_id', $user->ward_id),
                'lga' => $q->orWhere('lga_id', $user->lga_id),
                'state' => $q->orWhere('state_id', $user->state_id),
                default => null,
            };
        });
    }

    private function assertCanAccessReport(Request $request, DiscrepancyReport $report): void
    {
        $user = $request->user();
        abort_unless(
            $user !== null && ($report->reported_by === $user->id
                || $this->scopeReports(DiscrepancyReport::query()->whereKey($report->id), $request)->exists()),
            403,
            'This discrepancy report is outside your assigned area.',
        );
    }
}
