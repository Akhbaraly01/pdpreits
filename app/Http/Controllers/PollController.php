<?php

namespace App\Http\Controllers;

use App\Enums\PollStatus;
use App\Models\Poll;
use App\Models\PollVote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public opinion polls (REQ-POLL-01). Polls are civic soundings only:
 * they are kept visually and semantically separate from official
 * results and never feed any standings or aggregation.
 */
class PollController extends Controller
{
    public function index(Request $request): Response
    {
        $polls = Poll::query()
            ->whereIn('status', [PollStatus::Open->value, PollStatus::Closed->value])
            ->with(['options.party', 'options' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])
            ->withCount('votes')
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (Poll $poll) use ($request) {
                $total = (int) $poll->votes_count;
                $votedOptionId = PollVote::query()
                    ->where('poll_id', $poll->id)
                    ->where('voter_fingerprint', $this->fingerprint($request, $poll))
                    ->value('poll_option_id');

                return [
                    'slug' => $poll->slug,
                    'title' => $poll->title,
                    'description' => $poll->description,
                    'methodology_url' => $poll->methodology_url,
                    'is_demo' => $poll->is_demo,
                    'status' => $poll->status->value,
                    'accepting_votes' => $poll->isAcceptingVotes(),
                    'total_votes' => $total,
                    'voted_option_id' => $votedOptionId === null ? null : (int) $votedOptionId,
                    'options' => $poll->options->map(function ($option) use ($total) {
                        $votes = (int) ($option->votes_count ?? $option->votes()->count());

                        return [
                            'id' => $option->id,
                            'label' => $option->label,
                            'candidate_name' => $option->candidate_name,
                            'party' => $option->party?->only(['name', 'acronym', 'color']),
                            'votes' => $votes,
                            'share' => $total > 0 ? round($votes / $total * 100, 1) : 0.0,
                        ];
                    })->values()->all(),
                ];
            })
            ->values()
            ->all();

        return Inertia::render('civicpolls', ['polls' => $polls]);
    }

    public function vote(Request $request, Poll $poll): RedirectResponse
    {
        $validated = $request->validate([
            'poll_option_id' => ['required', 'integer', 'exists:poll_options,id'],
        ]);

        $option = $poll->options()->findOrFail($validated['poll_option_id']);

        if (! $poll->isAcceptingVotes()) {
            throw ValidationException::withMessages([
                'poll_option_id' => 'This poll is not accepting votes.',
            ]);
        }

        $fingerprint = $this->fingerprint($request, $poll);

        $alreadyVoted = PollVote::query()
            ->where('poll_id', $poll->id)
            ->where('voter_fingerprint', $fingerprint)
            ->exists();

        if ($alreadyVoted) {
            throw ValidationException::withMessages([
                'poll_option_id' => 'You have already voted in this poll.',
            ]);
        }

        PollVote::create([
            'poll_id' => $poll->id,
            'poll_option_id' => $option->id,
            'ip_hash' => hash('sha256', (string) $request->ip()),
            'voter_fingerprint' => $fingerprint,
            'created_at' => now(),
        ]);

        return back()->with('success', 'Vote recorded. This poll measures public opinion — it is not an election result.');
    }

    private function fingerprint(Request $request, ?Poll $poll = null): string
    {
        // Per-poll fingerprint from IP + user agent: session-independent
        // (test clients and privacy modes rotate session ids), and only
        // the hash is ever stored — never the raw IP or agent string.
        return hash('sha256', (string) $request->ip().'|'.(string) $request->userAgent().'|'.($poll?->id ?? '*'));
    }
}
