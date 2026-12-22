import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, BarChart3, PieChart, Activity, Users, Clock, ShieldCheck, Trophy } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { PublicLayout } from '@/layouts/PublicLayout';
import type { SharedProps } from '@/types';

type Party = {
    name: string | null;
    acronym: string | null;
    color: string | null;
};

type Candidate = {
    id: number;
    name: string;
    party: Party | null;
    declared_votes: number | null;
    live_votes: number;
    votes: number | null;
    share: number | null;
    position: number | null;
};

type Standing = {
    basis: string;
    has_live: boolean;
    reported_units: number;
    total_units: number;
    live_votes: number;
    valid_votes: number | null;
    pending_votes: number;
    verified_votes: number;
    flagged_votes: number;
    turnout: number | null;
    reporting: number | null;
    leader: { name: string; party: string | null; votes: number; share: number | null } | null;
    margin: number | null;
};

type Election = {
    slug: string;
    name: string;
    type_label: string;
    status: string;
    status_label: string;
    election_date: string | null;
};

type Props = {
    election: Election;
    standing: Standing;
    candidates: Candidate[];
};

const numberFormatter = new Intl.NumberFormat('en-NG');

const statusTone: Record<string, 'primary' | 'success' | 'warning' | 'neutral'> = {
    upcoming: 'primary',
    live: 'warning',
    collation: 'warning',
    declared: 'success',
    archived: 'neutral',
};

function formatNumber(value: number | null | undefined): string {
    return value === null || value === undefined ? '—' : numberFormatter.format(value);
}

export default function AnalyticsPage({ election, standing, candidates }: Props) {
    const apmCandidate = candidates.find((c) => c.party?.acronym === 'APM');
    const isApmLeading = apmCandidate && standing.leader?.name === apmCandidate.name;

    const totalVotes = standing.valid_votes ?? standing.live_votes;
    const chartData = candidates
        .filter((c) => c.votes !== null && c.votes! > 0)
        .map((c) => ({
            name: c.party?.acronym || c.name,
            value: c.votes ?? 0,
            color: c.party?.color || '#64748b',
        }));

    return (
        <PublicLayout>
            <Head title={`Analytics · ${election.name}`} />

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
                        <Badge tone={statusTone[election.status] ?? 'neutral'}>
                            {election.status_label}
                        </Badge>
                        <Badge tone="neutral">{election.type_label}</Badge>
                        {standing.has_live && <Badge tone="warning">Live data</Badge>}
                    </div>
                    <h1 className="mt-4 text-balance text-4xl font-semibold tracking-tight sm:text-5xl">
                        Election Analytics
                    </h1>
                    <p className="mt-3 max-w-2xl text-sm leading-relaxed text-muted">
                        Statistical overview of {election.name}. Live figures are provisional field reports
                        under verification; declared figures are reproduced from cited sources.
                    </p>
                </div>

                {standing.leader && (
                    <div className="mt-8 flex flex-wrap items-center gap-4 rounded-3xl border border-primary/20 bg-primary/5 px-6 py-5">
                        <Trophy className="size-6 text-primary" aria-hidden="true" />
                        <div className="min-w-0 flex-1">
                            <p className="text-xs font-semibold uppercase tracking-[0.15em] text-muted">
                                {isApmLeading ? 'APM leading' : 'Leading candidate'}
                            </p>
                            <p className="mt-1 text-lg font-semibold">
                                {standing.leader.name}
                                {standing.leader.party && <span className="text-muted"> · {standing.leader.party}</span>}
                            </p>
                        </div>
                        <div className="text-right">
                            <p className="text-xl font-semibold tabular-nums">
                                {formatNumber(standing.leader.votes)}
                            </p>
                            <p className="text-xs text-muted">
                                {standing.leader.share !== null ? `${standing.leader.share}% of valid votes` : 'votes'}
                                {standing.margin !== null && <> · margin {formatNumber(standing.margin)}</>}
                            </p>
                        </div>
                    </div>
                )}

                <div className="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {[
                        { label: 'Units reporting', value: standing.reported_units, sub: `of ${formatNumber(standing.total_units)}` },
                        { label: 'Total votes', value: standing.live_votes, sub: standing.basis === 'live' ? 'field votes' : 'declared votes' },
                        { label: 'Valid votes', value: formatNumber(standing.valid_votes), sub: 'verified' },
                        { label: 'Turnout', value: standing.turnout !== null ? `${standing.turnout}%` : '—', sub: 'accredited / registered' },
                    ].map((item) => (
                        <div key={item.label} className="rounded-2xl border border-border bg-card/50 p-5">
                            <dt className="text-xs font-semibold uppercase tracking-[0.12em] text-muted">
                                {item.label}
                            </dt>
                            <dd className="mt-1.5 text-2xl font-semibold tabular-nums">{item.value}</dd>
                            <p className="mt-0.5 text-xs text-muted">{item.sub}</p>
                        </div>
                    ))}
                </div>

                <div className="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {[
                        { label: 'Pending review', value: standing.pending_votes, tone: 'warning' },
                        { label: 'Verified', value: standing.verified_votes, tone: 'success' },
                        { label: 'Flagged', value: standing.flagged_votes, tone: 'danger' },
                        { label: 'Reporting', value: standing.reporting !== null ? `${standing.reporting}%` : '—', tone: 'neutral' },
                    ].map((item) => (
                        <div key={item.label} className="rounded-2xl border border-border bg-card/50 p-5">
                            <dt className="text-xs font-semibold uppercase tracking-[0.12em] text-muted">
                                {item.label}
                            </dt>
                            <dd className="mt-1.5 text-2xl font-semibold tabular-nums text-{item.tone}">
                                {item.value}
                            </dd>
                        </div>
                    ))}
                </div>

                <div className="mt-12 grid gap-6 lg:grid-cols-3">
                    <div className="min-w-0 rounded-2xl border border-border bg-card/50 p-6 lg:col-span-2">
                        <div className="flex items-center justify-between mb-4">
                            <h2 className="text-sm font-semibold text-foreground">Candidate vote distribution</h2>
                            <Badge tone="neutral" size="sm">{standing.basis}</Badge>
                        </div>
                        <div className="h-64 w-full overflow-x-auto px-2 pb-4">
                            <div className="flex h-full min-w-[560px] items-end gap-2">
                            {chartData.map((item, idx) => {
                                const max = Math.max(...chartData.map((d) => d.value));
                                const height = max > 0 ? (item.value / max) * 60 : 0;
                                return (
                                    <div
                                        key={idx}
                                        className="flex flex-col items-center gap-1 w-full"
                                        style={{ flex: 1 }}
                                    >
                                        <div
                                            className="w-full rounded-t-lg transition-all duration-500"
                                            style={{
                                                backgroundColor: item.color,
                                                height: `${Math.max(height, 4)}px`,
                                            }}
                                        />
                                        <span className="text-[10px] text-muted leading-none">
                                            {item.name}
                                        </span>
                                        <span className="text-[10px] font-mono tabular-nums text-muted">
                                            {formatNumber(item.value)}
                                        </span>
                                    </div>
                                );
                            })}
                        </div>
                        </div>
                    </div>

                    <div className="rounded-2xl border border-border bg-card/50 p-6">
                        <h2 className="text-sm font-semibold text-foreground mb-4">Key metrics</h2>
                        <div className="space-y-3">
                            {[
                                { label: 'Basis', value: standing.basis === 'live' ? 'Live field reports' : 'Declared results' },
                                { label: 'Status', value: election.status_label },
                                { label: 'Election date', value: election.election_date ?? 'To be confirmed' },
                                { label: 'APM candidate', value: apmCandidate ? apmCandidate.name : 'Not on ballot' },
                                { label: 'APM position', value: apmCandidate?.position ?? '—' },
                                { label: 'APM votes', value: formatNumber(apmCandidate?.votes ?? null) },
                                { label: 'APM share', value: apmCandidate?.share !== null ? `${apmCandidate?.share}%` : '—' },
                            ].map((item) => (
                                <div key={item.label} className="flex justify-between text-sm">
                                    <span className="text-muted">{item.label}</span>
                                    <span className="text-foreground font-medium">{item.value}</span>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>

                <div className="mt-12 rounded-2xl border border-border bg-card/50 p-6">
                    <h2 className="text-sm font-semibold text-foreground mb-4">Candidate standings</h2>
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr className="border-b border-border text-xs uppercase tracking-wider text-muted">
                                    <th className="px-4 py-3 font-semibold">Pos.</th>
                                    <th className="px-4 py-3 font-semibold">Candidate</th>
                                    <th className="px-4 py-3 font-semibold">Party</th>
                                    <th className="px-4 py-3 text-right font-semibold">Votes</th>
                                    <th className="px-4 py-3 text-right font-semibold">Share</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border/70">
                                {candidates.map((c, idx) => {
                                    const position = c.position ?? idx + 1;
                                    const isApm = c.party?.acronym === 'APM';
                                    return (
                                        <tr
                                            key={c.id}
                                            className={`border-b border-border/70 last:border-0 ${isApm ? 'bg-primary/5' : ''}`}
                                        >
                                            <td className="px-4 py-3">
                                                <span className="inline-flex items-center justify-center w-6 h-6 rounded-full bg-foreground/5 text-[10px] font-semibold tabular-nums">
                                                    {position}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="flex items-center gap-2">
                                                    {c.party?.color && (
                                                        <span className="size-2.5 rounded-full" style={{ backgroundColor: c.party.color }} />
                                                    )}
                                                    <span className="font-semibold">{c.name}</span>
                                                </div>
                                                <p className="text-[10px] text-muted">
                                                    {c.party?.name || 'Party pending'}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3 text-muted">
                                                {c.party?.acronym || '—'}
                                            </td>
                                            <td className="px-4 py-3 text-right tabular-nums font-semibold">
                                                {formatNumber(c.votes ?? null)}
                                            </td>
                                            <td className="px-4 py-3 text-right text-muted tabular-nums">
                                                {c.share !== null ? `${c.share}%` : '—'}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                </div>

                <p className="mt-8 border-t border-border/70 pt-4 text-xs text-muted">
                    Live figures are provisional field reports under verification. Rejected reports are excluded
                    from totals. Declared figures are reproduced from cited sources. INEC remains the sole
                    authority for official election results.
                </p>
            </section>
        </PublicLayout>
    );
}
