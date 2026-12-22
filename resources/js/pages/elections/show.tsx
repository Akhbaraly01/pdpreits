import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarDays,
    ChevronRight,
    Database,
    ExternalLink,
    Info,
    MapPin,
    ShieldCheck,
    Trophy,
} from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { PublicLayout } from '@/layouts/PublicLayout';

type Party = {
    name: string | null;
    acronym: string | null;
    color: string | null;
};

type Candidate = {
    id: number;
    name: string;
    running_mate: string | null;
    slug: string;
    party: Party | null;
    state: string | null;
    declared_votes: number | null;
    share: number | null;
    position: number | null;
    is_demo: boolean;
    live_votes: number;
    effective_votes: number | null;
    effective_basis: 'live' | 'declared' | 'none';
    source: {
        name: string;
        publisher: string | null;
        url: string | null;
        retrieved_at: string | null;
        reliability_label: string;
    } | null;
};

type LiveStanding = {
    basis: 'live' | 'declared' | 'none';
    has_live: boolean;
    reported_units: number;
    pending_votes: number;
    verified_votes: number;
    flagged_votes: number;
    live_votes: number;
    declared_votes: number;
    valid_votes: number | null;
    candidates: Array<{
        key: string;
        id: number | null;
        name: string;
        party: Party | null;
        declared_votes: number | null;
        live_votes: number;
        votes: number | null;
        share: number | null;
        position: number | null;
    }>;
};

type ChildRow = {
    id: number;
    code: string;
    name: string;
    unit_count: number;
    registered_voters: number;
    reported_units: number;
    basis: 'live' | 'none';
    live_votes: number;
    votes: number | null;
    pending_votes: number;
    verified_votes: number;
    flagged_votes: number;
    leader: { name: string; party: string | null; votes: number } | null;
    href?: string;
};

type Children = {
    level: 'state' | 'lga';
    basis: 'live' | 'none';
    has_live: boolean;
    totals: {
        reported_units: number;
        unit_count: number;
        registered_voters: number;
        live_votes: number;
        votes: number | null;
        pending_votes: number;
        verified_votes: number;
        flagged_votes: number;
    };
    rows: ChildRow[];
};

type Election = {
    slug: string;
    name: string;
    type_label: string;
    status: string;
    status_label: string;
    election_date: string | null;
    description: string | null;
    is_demo: boolean;
    metrics: {
        registered_voters: number | null;
        accredited_voters: number | null;
        total_votes_cast: number | null;
        ballots_issued: number | null;
        valid_votes: number | null;
        rejected_votes: number | null;
        total_units: number | null;
        reporting_units: number | null;
        turnout: number | null;
        reporting: number | null;
    };
    leader: { name: string; party: string | null; votes: number; share: number | null } | null;
    margin: number | null;
    live_leader: { name: string; party: string | null; votes: number; share: number | null } | null;
    live_margin: number | null;
};

type Source = {
    name: string;
    publisher: string | null;
    url: string | null;
    retrieved_at: string | null;
    reliability_label: string;
};

type Props = {
    election: Election;
    live: LiveStanding;
    children: Children | null;
    candidates: Candidate[];
    source: Source | null;
};

const statusTone: Record<string, 'primary' | 'success' | 'warning' | 'neutral'> = {
    upcoming: 'primary',
    live: 'warning',
    collation: 'warning',
    declared: 'success',
    archived: 'neutral',
};

const numberFormatter = new Intl.NumberFormat('en-NG');
const dateFormatter = new Intl.DateTimeFormat('en-NG', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});
const dateTimeFormatter = new Intl.DateTimeFormat('en-NG', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
});

function formatNumber(value: number | null | undefined): string {
    return value === null || value === undefined ? '—' : numberFormatter.format(value);
}

function formatDate(value: string | null): string {
    return value ? dateFormatter.format(new Date(`${value}T00:00:00`)) : 'Date to be confirmed';
}

function formatDateTime(value: string | null): string | null {
    return value ? dateTimeFormatter.format(new Date(value)) : null;
}

function liveShare(candidate: Candidate, live: LiveStanding): number | null {
    if (live.basis !== 'live' || live.valid_votes === null || live.valid_votes <= 0 || candidate.effective_votes === null) {
        return candidate.share;
    }

    return Math.round((candidate.effective_votes / live.valid_votes) * 10000) / 100;
}

function ChildrenSection({ children }: { children: Children }) {
    return (
        <section aria-labelledby="children-heading">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 id="children-heading" className="text-xl font-semibold tracking-tight">
                        {children.level === 'state' ? 'State results' : 'Local government results'}
                    </h2>
                    <p className="mt-1 text-sm text-muted">
                        {children.has_live
                            ? 'Live field totals by area. Open an area to see wards and polling units.'
                            : 'Area structure is available. No polling-unit field reports have been received yet.'}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2 text-xs text-muted">
                    <span className="rounded-full border border-border px-3 py-1">
                        {formatNumber(children.totals.unit_count)} units
                    </span>
                    <span className="rounded-full border border-border px-3 py-1">
                        {formatNumber(children.totals.reported_units)} reporting
                    </span>
                </div>
            </div>

            <ul className="mt-4 grid gap-3 sm:grid-cols-2">
                {children.rows.map((row) => (
                    <li key={row.id}>
                        <Link
                            href={row.href ?? '#'}
                            className="flex h-full items-center gap-4 rounded-2xl border border-border bg-card/50 px-5 py-4 transition hover:border-primary/40 hover:bg-primary/[0.03]"
                        >
                            <span className="min-w-0 flex-1">
                                <span className="flex items-center gap-2 font-semibold">
                                    <MapPin className="size-3.5 shrink-0 text-muted" aria-hidden="true" />
                                    <span className="truncate">{row.name}</span>
                                </span>
                                <span className="mt-1 block text-xs text-muted">
                                    {formatNumber(row.reported_units)} of {formatNumber(row.unit_count)} units reporting
                                </span>
                                {row.leader ? (
                                    <span className="mt-1 block truncate text-xs font-medium">
                                        {row.leader.name}
                                        {row.leader.party && <span className="text-muted"> · {row.leader.party}</span>}
                                        <span className="text-muted"> · {formatNumber(row.leader.votes)} field votes</span>
                                    </span>
                                ) : (
                                    <span className="mt-1 block text-xs text-muted">Awaiting first field report</span>
                                )}
                            </span>
                            <ChevronRight className="size-4 shrink-0 text-muted" aria-hidden="true" />
                        </Link>
                    </li>
                ))}
            </ul>
        </section>
    );
}

export default function ElectionShow({ election, live, children, candidates, source }: Props) {
    const hasMetrics = Object.entries(election.metrics).some(
        ([key, value]) => !['turnout', 'reporting'].includes(key) && value !== null,
    );
    const isUpcoming = election.status === 'upcoming';
    const useLive = live.basis === 'live';
    const activeLeader = useLive ? election.live_leader : election.leader;
    const activeMargin = useLive ? election.live_margin : election.margin;

    const livePositions = new Map(
        [...candidates]
            .filter((candidate) => candidate.effective_votes !== null)
            .sort((a, b) => (b.effective_votes ?? 0) - (a.effective_votes ?? 0))
            .map((candidate, index) => [candidate.id, index + 1]),
    );

    return (
        <PublicLayout>
            <Head title={election.name} />

            <section className="container-page py-16 sm:py-20">
                <Link
                    href="/elections"
                    className="inline-flex items-center gap-2 text-sm font-medium text-muted transition hover:text-foreground"
                >
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    All elections
                </Link>

                <div className="mt-6 max-w-3xl">
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge tone={statusTone[election.status] ?? 'neutral'}>{election.status_label}</Badge>
                        <Badge tone="neutral">{election.type_label}</Badge>
                        {live.has_live && <Badge tone="warning">Field reports</Badge>}
                        {election.is_demo && <Badge tone="warning">Demo data</Badge>}
                    </div>
                    <h1 className="mt-4 text-balance text-4xl font-semibold tracking-tight sm:text-5xl">
                        {election.name}
                    </h1>
                    <p className="mt-3 flex items-center gap-2 text-sm text-muted">
                        <CalendarDays className="size-4" aria-hidden="true" />
                        {formatDate(election.election_date)}
                    </p>
                    {election.description && (
                        <p className="mt-4 max-w-2xl text-base leading-relaxed text-muted">{election.description}</p>
                    )}
                </div>

                {activeLeader && (
                    <div className="mt-8 flex flex-wrap items-center gap-4 rounded-3xl border border-primary/20 bg-primary/5 px-6 py-5">
                        <Trophy className="size-6 text-primary" aria-hidden="true" />
                        <div className="min-w-0 flex-1">
                            <p className="text-xs font-semibold uppercase tracking-[0.15em] text-muted">
                                {useLive ? 'Leading field report' : 'Leading declared result'}
                            </p>
                            <p className="mt-1 text-lg font-semibold">
                                {activeLeader.name}
                                {activeLeader.party && <span className="text-muted"> · {activeLeader.party}</span>}
                            </p>
                        </div>
                        <div className="text-right">
                            <p className="text-xl font-semibold tabular-nums">
                                {numberFormatter.format(activeLeader.votes)}
                            </p>
                            <p className="text-xs text-muted">
                                {activeLeader.share !== null
                                    ? `${activeLeader.share}% of ${useLive ? 'field' : 'valid'} votes`
                                    : 'votes'}
                                {activeMargin !== null && <> · margin {numberFormatter.format(activeMargin)}</>}
                            </p>
                        </div>
                    </div>
                )}

                {live.has_live && (
                    <dl className="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                        {[
                            { label: 'Units reporting', value: live.reported_units },
                            { label: 'Field votes', value: live.live_votes },
                            { label: 'Pending review', value: live.pending_votes },
                            { label: 'Verified', value: live.verified_votes },
                            { label: 'Flagged', value: live.flagged_votes },
                        ].map((item) => (
                            <div key={item.label} className="rounded-2xl border border-border bg-card/50 px-5 py-4">
                                <dt className="text-xs font-semibold uppercase tracking-[0.12em] text-muted">
                                    {item.label}
                                </dt>
                                <dd className="mt-1.5 text-lg font-semibold tabular-nums">{formatNumber(item.value)}</dd>
                            </div>
                        ))}
                    </dl>
                )}

                <div className="mt-10 grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <div className="min-w-0 space-y-10">
                        <section aria-labelledby="standings-heading">
                            <div className="flex flex-wrap items-end justify-between gap-3">
                                <div>
                                    <h2 id="standings-heading" className="text-xl font-semibold tracking-tight">
                                        {useLive ? 'Field standings' : 'Declared standings'}
                                    </h2>
                                    <p className="mt-1 text-sm text-muted">
                                        {useLive
                                            ? 'Provisional totals from polling-unit field reports. They are not official declarations.'
                                            : isUpcoming
                                              ? 'All published candidates are listed. No votes have been recorded yet.'
                                              : 'All published candidates are listed; candidates without an imported result show no figure.'}
                                    </p>
                                </div>
                            </div>

                            {candidates.length === 0 ? (
                                <div className="glass mt-4 rounded-3xl px-6 py-12 text-center">
                                    <Info className="mx-auto size-7 text-muted" aria-hidden="true" />
                                    <h3 className="mt-3 text-base font-semibold">No verified candidate results yet</h3>
                                    <p className="mx-auto mt-2 max-w-lg text-sm leading-relaxed text-muted">
                                        {election.status === 'upcoming'
                                            ? 'This election has not been held. Results will appear only after they are published by an authoritative source and imported with provenance.'
                                            : 'Candidate-level figures for this election have not been imported. No estimates or unofficial numbers are shown.'}
                                    </p>
                                </div>
                            ) : (
                                <div className="glass mt-4 overflow-x-auto rounded-3xl">
                                    <table className="w-full min-w-[40rem] border-collapse text-left text-sm">
                                        <caption className="sr-only">
                                            {useLive ? 'Live field' : 'Declared'} candidate standings for {election.name}
                                        </caption>
                                        <thead>
                                            <tr className="border-b border-border text-xs uppercase tracking-[0.12em] text-muted">
                                                <th scope="col" className="px-5 py-3 font-semibold">
                                                    Pos.
                                                </th>
                                                <th scope="col" className="px-5 py-3 font-semibold">
                                                    Candidate
                                                </th>
                                                <th scope="col" className="px-5 py-3 text-right font-semibold">
                                                    {useLive ? 'Field votes' : 'Declared votes'}
                                                </th>
                                                {useLive && (
                                                    <th scope="col" className="px-5 py-3 text-right font-semibold">
                                                        Declared
                                                    </th>
                                                )}
                                                <th scope="col" className="px-5 py-3 text-right font-semibold">
                                                    Share
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {candidates.map((candidate) => {
                                                const position = useLive
                                                    ? livePositions.get(candidate.id) ?? null
                                                    : candidate.position;
                                                const recordedVotes = useLive
                                                    ? candidate.effective_votes
                                                    : candidate.declared_votes;
                                                const displayVotes =
                                                    recordedVotes ?? (isUpcoming ? 0 : null);
                                                const share = liveShare(candidate, live);
                                                const displayShare = share ?? (isUpcoming ? 0 : null);

                                                return (
                                                    <tr
                                                        key={candidate.id}
                                                        className="border-b border-border/70 last:border-0"
                                                    >
                                                        <td className="px-5 py-4 align-top">
                                                            {position ? (
                                                                <span className="inline-grid size-7 place-items-center rounded-full bg-foreground/5 text-xs font-semibold tabular-nums">
                                                                    {position}
                                                                </span>
                                                            ) : (
                                                                <span className="text-muted">—</span>
                                                            )}
                                                        </td>
                                                        <td className="px-5 py-4 align-top">
                                                            <div className="flex items-center gap-2">
                                                                <span
                                                                    aria-hidden="true"
                                                                    className="size-2.5 shrink-0 rounded-full bg-muted"
                                                                    style={
                                                                        candidate.party?.color
                                                                            ? { backgroundColor: candidate.party.color }
                                                                            : undefined
                                                                    }
                                                                />
                                                                <span className="font-semibold">{candidate.name}</span>
                                                            </div>
                                                            <p className="mt-1 pl-[1.125rem] text-xs text-muted">
                                                                {candidate.party?.name ?? 'Party pending'}
                                                                {candidate.running_mate && (
                                                                    <> · running mate {candidate.running_mate}</>
                                                                )}
                                                                {candidate.state && <> · {candidate.state}</>}
                                                            </p>
                                                        </td>
                                                        <td className="px-5 py-4 text-right align-top font-semibold tabular-nums">
                                                            {formatNumber(displayVotes)}
                                                        </td>
                                                        {useLive && (
                                                            <td className="px-5 py-4 text-right align-top tabular-nums text-muted">
                                                                {formatNumber(candidate.declared_votes)}
                                                            </td>
                                                        )}
                                                        <td className="px-5 py-4 text-right align-top tabular-nums text-muted">
                                                            {displayShare !== null ? `${displayShare}%` : '—'}
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </section>

                        {children && <ChildrenSection children={children} />}

                        <section aria-labelledby="metrics-heading">
                            <h2 id="metrics-heading" className="text-xl font-semibold tracking-tight">
                                Election metrics
                            </h2>
                            {hasMetrics ? (
                                <dl className="mt-4 grid gap-3 sm:grid-cols-2">
                                    {[
                                        { label: 'Registered voters', value: election.metrics.registered_voters },
                                        { label: 'Accredited voters', value: election.metrics.accredited_voters },
                                        { label: 'Total votes cast', value: election.metrics.total_votes_cast },
                                        { label: 'Ballots issued', value: election.metrics.ballots_issued },
                                        { label: 'Valid votes', value: election.metrics.valid_votes },
                                        { label: 'Rejected votes', value: election.metrics.rejected_votes },
                                        { label: 'Polling units', value: election.metrics.total_units },
                                    ].map((metric) => (
                                        <div
                                            key={metric.label}
                                            className="rounded-2xl border border-border bg-card/50 px-5 py-4"
                                        >
                                            <dt className="text-xs font-semibold uppercase tracking-[0.12em] text-muted">
                                                {metric.label}
                                            </dt>
                                            <dd className="mt-1.5 text-lg font-semibold tabular-nums">
                                                {formatNumber(metric.value)}
                                            </dd>
                                        </div>
                                    ))}
                                    <div className="rounded-2xl border border-border bg-card/50 px-5 py-4">
                                        <dt className="text-xs font-semibold uppercase tracking-[0.12em] text-muted">
                                            Accredited / registered
                                        </dt>
                                        <dd className="mt-1.5 text-lg font-semibold tabular-nums">
                                            {election.metrics.turnout !== null
                                                ? `${election.metrics.turnout}%`
                                                : '—'}
                                        </dd>
                                    </div>
                                    <div className="rounded-2xl border border-border bg-card/50 px-5 py-4">
                                        <dt className="text-xs font-semibold uppercase tracking-[0.12em] text-muted">
                                            Field units reporting
                                        </dt>
                                        <dd className="mt-1.5 text-lg font-semibold tabular-nums">
                                            {formatNumber(live.reported_units)}
                                            {election.metrics.total_units !== null && (
                                                <span className="text-sm font-normal text-muted">
                                                    {' '}
                                                    of {formatNumber(election.metrics.total_units)}
                                                </span>
                                            )}
                                        </dd>
                                    </div>
                                </dl>
                            ) : (
                                <p className="mt-3 rounded-2xl border border-dashed border-border px-5 py-4 text-sm text-muted">
                                    No aggregate metrics have been imported for this election.
                                </p>
                            )}
                        </section>
                    </div>

                    <aside className="space-y-4">
                        <div className="glass rounded-3xl p-6">
                            <h2 className="flex items-center gap-2 text-sm font-semibold">
                                <Database className="size-4 text-primary" aria-hidden="true" />
                                Provenance
                            </h2>
                            {source ? (
                                <div className="mt-4 space-y-3 text-sm">
                                    <div>
                                        <p className="text-xs uppercase tracking-[0.12em] text-muted">Dataset</p>
                                        <p className="mt-1 font-medium">{source.name}</p>
                                    </div>
                                    {source.publisher && (
                                        <div>
                                            <p className="text-xs uppercase tracking-[0.12em] text-muted">Publisher</p>
                                            <p className="mt-1">{source.publisher}</p>
                                        </div>
                                    )}
                                    <div>
                                        <p className="text-xs uppercase tracking-[0.12em] text-muted">Reliability</p>
                                        <p className="mt-1">{source.reliability_label}</p>
                                    </div>
                                    {formatDateTime(source.retrieved_at) && (
                                        <div>
                                            <p className="text-xs uppercase tracking-[0.12em] text-muted">
                                                Retrieved
                                            </p>
                                            <p className="mt-1">{formatDateTime(source.retrieved_at)}</p>
                                        </div>
                                    )}
                                    {source.url && (
                                        <a
                                            href={source.url}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="inline-flex items-center gap-1.5 font-semibold text-primary hover:underline"
                                        >
                                            Open source
                                            <ExternalLink className="size-3.5" aria-hidden="true" />
                                        </a>
                                    )}
                                </div>
                            ) : (
                                <p className="mt-3 text-sm text-muted">Source not recorded for this election.</p>
                            )}
                        </div>

                        <div className="rounded-3xl border border-border bg-card/50 p-6">
                            <h2 className="flex items-center gap-2 text-sm font-semibold">
                                <ShieldCheck className="size-4 text-primary" aria-hidden="true" />
                                How to read this
                            </h2>
                            <ul className="mt-3 space-y-2 text-sm leading-relaxed text-muted">
                                <li>Declared figures are reproduced from the cited dataset, not estimated by this platform.</li>
                                <li>Field reports are provisional until reviewed. Rejected reports are excluded from totals.</li>
                                <li>Official declarations are published only at election level. No state, LGA, or ward split is invented.</li>
                                <li>INEC remains the sole authority for official election results.</li>
                            </ul>
                        </div>
                    </aside>
                </div>
            </section>
        </PublicLayout>
    );
}
