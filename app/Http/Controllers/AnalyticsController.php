<?php

namespace App\Http\Controllers;

use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\Party;
use App\Models\PollingUnit;
use App\Models\ResultSubmission;
use App\Modules\Results\Services\ResultAggregator;
use App\Enums\VerificationStatus;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AnalyticsController extends Controller
{
    public function __invoke(Request $request, ResultAggregator $aggregator): Response
    {
        $electionSlug = $request->query('election', '2027-presidential-election');
        $election = Election::query()
            ->visible()
            ->where('slug', $electionSlug)
            ->with(['candidates.party'])
            ->firstOrFail();

        $standing = $aggregator->standings($election);

        $candidates = $election->candidates->map(function ($c) use ($standing) {
            $live = null;
            foreach ($standing['candidates'] as $sc) {
                if ($sc['id'] === $c->id) {
                    $live = $sc;
                    break;
                }
            }

            return [
                'id' => $c->id,
                'name' => $c->name,
                'party' => $c->party?->only(['name', 'acronym', 'color']),
                'declared_votes' => $c->declared_votes,
                'live_votes' => $live['live_votes'] ?? 0,
                'votes' => $live['votes'] ?? null,
                'share' => $live['share'] ?? null,
                'position' => $live['position'] ?? null,
            ];
        })->values()->all();

        $totalRegistered = PollingUnit::query()->sum('registered_voters');
        $totalReported = $standing['reported_units'];
        $totalUnits = (int) ($election->total_units ?? 0);
        $totalLiveVotes = $standing['live_votes'];
        $totalValidVotes = $standing['valid_votes'];
        $totalPending = $standing['pending_votes'];
        $totalVerified = $standing['verified_votes'];
        $totalFlagged = $standing['flagged_votes'];

        $turnout = $totalRegistered > 0 ? round(($totalLiveVotes / $totalRegistered) * 100, 2) : null;
        $reporting = $totalUnits > 0 ? round(($totalReported / $totalUnits) * 100, 2) : null;

        $leader = $standing['leader'] ?? null;
        $margin = $standing['margin'] ?? null;

        return Inertia::render('analytics', [
            'election' => [
                'slug' => $election->slug,
                'name' => $election->name,
                'type_label' => $election->type->label(),
                'status' => $election->status->value,
                'status_label' => $election->status->label(),
                'election_date' => $election->election_date?->toDateString(),
            ],
            'standing' => [
                'basis' => $standing['basis'],
                'has_live' => $standing['has_live'],
                'reported_units' => $totalReported,
                'total_units' => $totalUnits,
                'live_votes' => $totalLiveVotes,
                'valid_votes' => $totalValidVotes,
                'pending_votes' => $totalPending,
                'verified_votes' => $totalVerified,
                'flagged_votes' => $totalFlagged,
                'turnout' => $turnout,
                'reporting' => $reporting,
                'leader' => $leader,
                'margin' => $margin,
            ],
            'candidates' => $candidates,
        ]);
    }
}
