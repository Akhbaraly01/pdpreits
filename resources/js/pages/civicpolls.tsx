import { Head, router } from '@inertiajs/react';
import { BarChart3, TriangleAlert } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { PublicLayout } from '@/layouts/PublicLayout';

type PollOption = {
    id: number;
    label: string;
    candidate_name: string | null;
    party: { name: string | null; acronym: string | null } | null;
    votes: number;
    share: number;
};

type Poll = {
    slug: string;
    title: string;
    description: string | null;
    methodology_url: string | null;
    is_demo: boolean;
    status: string;
    accepting_votes: boolean;
    total_votes: number;
    voted_option_id: number | null;
    options: PollOption[];
};

export default function CivicPolls({ polls }: { polls: Poll[] }) {
    const vote = (poll: Poll, optionId: number) => {
        router.post(`/civicpolls/${poll.slug}/vote`, { poll_option_id: optionId }, { preserveScroll: true });
    };

    return (
        <PublicLayout>
            <Head title="Civic polls" />
            <main id="main-content" className="container-page py-10">
                <div className="max-w-3xl">
                    <h1 className="text-3xl font-semibold tracking-tight">Civic polls</h1>
                    <p className="mt-3 leading-relaxed text-muted">
                        Soundings of public opinion run by APM REITS. One vote per poll per
                        device; results update as votes arrive.
                    </p>
                </div>

                <div className="mt-6 flex items-start gap-3 rounded-2xl border border-warning/40 bg-warning/10 px-4 py-3" role="note">
                    <TriangleAlert className="mt-0.5 size-5 shrink-0 text-warning" aria-hidden="true" />
                    <p className="text-sm leading-relaxed">
                        <strong className="font-semibold">Opinion polls are not election results.</strong>{' '}
                        Poll figures below measure responses to APM REITS polls only and are kept
                        completely separate from collated election results. Official declarations
                        remain the sole responsibility of INEC.
                    </p>
                </div>

                {polls.length === 0 ? (
                    <div className="glass-card mt-8 rounded-3xl p-10 text-center text-sm text-muted">
                        No polls are open right now. Check back soon.
                    </div>
                ) : (
                    <div className="mt-8 space-y-6">
                        {polls.map((poll) => (
                            <section key={poll.slug} className="glass-card rounded-3xl p-5 sm:p-7" aria-label={poll.title}>
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <h2 className="text-xl font-semibold">{poll.title}</h2>
                                        {poll.description && <p className="mt-1 text-sm leading-relaxed text-muted">{poll.description}</p>}
                                    </div>
                                    <div className="flex shrink-0 gap-2">
                                        {poll.is_demo && <Badge tone="neutral" size="sm">Demo poll</Badge>}
                                        <Badge tone={poll.accepting_votes ? 'success' : 'neutral'} size="sm">
                                            {poll.accepting_votes ? 'Open' : 'Closed'}
                                        </Badge>
                                    </div>
                                </div>

                                <ul className="mt-5 space-y-3">
                                    {poll.options.map((option) => (
                                        <li key={option.id}>
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <span className="text-sm font-medium">
                                                    {option.label}
                                                    {option.party?.acronym && (
                                                        <span className="ml-2 text-xs font-normal text-muted">{option.party.acronym}</span>
                                                    )}
                                                </span>
                                                <span className="text-sm tabular-nums text-muted">
                                                    {option.share}% ({option.votes.toLocaleString()})
                                                </span>
                                            </div>
                                            <div className="mt-1.5 h-2.5 overflow-hidden rounded-full bg-foreground/10">
                                                <div className="h-full rounded-full bg-primary transition-all" style={{ width: `${Math.min(100, option.share)}%` }} />
                                            </div>
                                            <button
                                                type="button"
                                                disabled={!poll.accepting_votes || poll.voted_option_id !== null}
                                                onClick={() => vote(poll, option.id)}
                                                className="mt-2 min-h-11 rounded-full border border-primary/50 px-4 py-2 text-sm font-semibold text-primary transition hover:bg-primary hover:text-primary-foreground disabled:cursor-not-allowed disabled:border-border disabled:text-muted disabled:hover:bg-transparent"
                                            >
                                                {poll.voted_option_id === option.id
                                                    ? 'Your vote'
                                                    : poll.voted_option_id !== null
                                                        ? 'Vote cast'
                                                        : poll.accepting_votes
                                                            ? 'Vote for this option'
                                                            : 'Poll closed'}
                                            </button>
                                        </li>
                                    ))}
                                </ul>

                                <p className="mt-4 flex flex-wrap items-center gap-x-2 text-xs text-muted">
                                    <BarChart3 className="size-3.5" aria-hidden="true" />
                                    {poll.total_votes.toLocaleString()} votes cast
                                    {poll.methodology_url && (
                                        <>
                                            ·{' '}
                                            <a href={poll.methodology_url} className="inline-block py-1.5 underline underline-offset-2 hover:text-foreground">
                                                How this poll works
                                            </a>
                                        </>
                                    )}
                                </p>
                            </section>
                        ))}
                    </div>
                )}
            </main>
        </PublicLayout>
    );
}
