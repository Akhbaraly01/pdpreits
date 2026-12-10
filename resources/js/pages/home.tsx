import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Activity, ArrowRight, ArrowUpRight, CalendarDays, Eye, FileCheck, Filter, MapPin, Radio, ShieldCheck, Users, Vote } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { buttonStyles } from '@/components/ui/Button';
import { PublicLayout } from '@/layouts/PublicLayout';
import type { SharedProps } from '@/types';

type Party = {
    name: string | null;
    acronym: string | null;
    color: string | null;
};

type StandingRow = {
    id: number | null;
    name: string;
    party: Party | null;
    votes: number | null;
    share: number | null;
    position: number | null;
};

type ElectionCard = {
    state: { code: string; name: string } | null;
    href: string;
    awaiting: boolean;
    reason: string | null;
    election: {
        slug: string;
        name: string;
        type: string;
        type_label: string;
        status: string;
        status_label: string;
        election_date: string | null;
    } | null;
    candidate_count: number;
    basis: 'live' | 'declared' | 'none';
    has_live: boolean;
    reported_units: number;
    total_units: number;
    registered_voters: number;
    live_votes: number;
    declared_votes: number;
    valid_votes: number | null;
    leader: { name: string; party: string | null; votes: number; share: number | null } | null;
    standings: StandingRow[];
};

type Coverage = {
    states: number;
    lgas: number;
    wards: number;
    polling_units: number;
    registered_voters: number;
};

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type Explorer = {
    data: ElectionCard[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: PaginationLink[];
};

type FilterOptions = {
    states: { code: string; name: string }[];
    types: { value: string; label: string }[];
    elections: { slug: string; name: string; type_label: string; state_code: string | null; state_name: string | null }[];
};

type Props = {
    presidency: ElectionCard | null;
    stateCards: ElectionCard[];
    explorer: Explorer;
    filters: { state: string | null; type: string | null; election: string | null };
    filterOptions: FilterOptions;
    archive: { total: number; upcoming: number; archived: number };
    coverage: Coverage;
};

const numberFormatter = new Intl.NumberFormat('en-NG');
const dateFormatter = new Intl.DateTimeFormat('en-NG', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});

function formatDate(value: string | null): string {
    return value ? dateFormatter.format(new Date(`${value}T00:00:00`)) : 'Date to be confirmed';
}

function statusTone(status: string | undefined): 'neutral' | 'success' | 'warning' | 'primary' {
    if (status === 'live') {
        return 'warning';
    }

    if (status === 'declared' || status === 'archived') {
        return 'success';
    }

    if (status === 'collation') {
        return 'primary';
    }

    return 'neutral';
}

function cardStatus(card: ElectionCard): { label: string; tone: 'neutral' | 'success' | 'warning' | 'primary' } {
    if (card.awaiting) {
        return { label: 'Awaiting record', tone: 'neutral' };
    }

    if (card.basis === 'live') {
        return { label: 'Live reports', tone: 'warning' };
    }

    if (card.basis === 'declared') {
        return { label: 'Official declared', tone: 'success' };
    }

    return {
        label: card.election?.status_label ?? 'Upcoming',
        tone: statusTone(card.election?.status),
    };
}

function Standings({ rows, empty, collapsible = false }: { rows: StandingRow[]; empty: string; collapsible?: boolean }) {
    const [expanded, setExpanded] = useState(false);

    if (rows.length === 0) {
        return <p className="mt-4 rounded-2xl bg-foreground/[0.03] px-4 py-3 text-sm text-muted">{empty}</p>;
    }

    const visibleRows = collapsible && !expanded ? rows.slice(0, 4) : rows;
    const remaining = rows.length - 4;

    return (
        <>
            <ol className="mt-5 divide-y divide-border/70">
                {visibleRows.map((row, index) => (
                    <li key={`${row.id ?? row.name}-${index}`} className="flex items-center gap-3 py-2.5">
                        <span className="grid size-6 shrink-0 place-items-center rounded-full bg-foreground/5 text-[11px] font-semibold tabular-nums">
                            {row.position ?? index + 1}
                        </span>
                        <span
                            aria-hidden="true"
                            className="size-2.5 shrink-0 rounded-full bg-muted"
                            style={row.party?.color ? { backgroundColor: row.party.color } : undefined}
                        />
                        <span className="min-w-0 flex-1 truncate text-sm font-semibold">
                            {row.name}
                            {row.party?.acronym && <span className="font-normal text-muted"> · {row.party.acronym}</span>}
                        </span>
                        <span className="text-sm font-semibold tabular-nums">
                            {row.votes !== null ? numberFormatter.format(row.votes) : '—'}
                        </span>
                        <span className="w-14 text-right text-xs tabular-nums text-muted">
                            {row.share !== null ? `${row.share}%` : '—'}
                        </span>
                    </li>
                ))}
            </ol>
            {collapsible && remaining > 0 && (
                <button
                    type="button"
                    onClick={() => setExpanded((value) => !value)}
                    className="mt-3 text-sm font-semibold text-primary hover:underline"
                >
                    {expanded ? 'Show less' : `See more (${remaining} remaining)`}
                </button>
            )}
        </>
    );
}

function CardMeta({ card }: { card: ElectionCard }) {
    if (card.awaiting) {
        return <p className="mt-3 text-sm leading-relaxed text-muted">{card.reason}</p>;
    }

    return (
        <div className="mt-3 space-y-1 text-sm text-muted">
            <p className="flex items-center gap-2">
                <CalendarDays className="size-4 shrink-0" aria-hidden="true" />
                {formatDate(card.election?.election_date ?? null)}
            </p>
            <p className="flex items-center gap-2">
                <MapPin className="size-4 shrink-0" aria-hidden="true" />
                {card.basis === 'live'
                    ? `${numberFormatter.format(card.reported_units)} of ${numberFormatter.format(card.total_units)} polling units reporting`
                    : `${numberFormatter.format(card.candidate_count)} candidates on the ballot`}
            </p>
        </div>
    );
}

function StateCard({ card }: { card: ElectionCard }) {
    const badge = cardStatus(card);

    return (
        <Link
            href={card.href}
            className="glass-card lift-3d group flex min-w-0 flex-col rounded-3xl p-5"
        >
            <div className="flex items-start justify-between gap-3">
                <div>
                    <p className="text-xs font-semibold uppercase tracking-[0.18em] text-muted">{card.state?.code}</p>
                    <h3 className="mt-1 text-lg font-semibold tracking-tight">{card.state?.name}</h3>
                    <p className="mt-0.5 line-clamp-1 text-sm text-muted">
                        {card.awaiting ? 'Governorship election record' : card.election?.name}
                    </p>
                </div>
                <Badge tone={badge.tone} size="sm">
                    {badge.label}
                </Badge>
            </div>

            <CardMeta card={card} />

            <Standings
                rows={card.standings}
                empty={
                    card.awaiting
                        ? 'No election has been published for this state yet.'
                        : card.basis === 'none'
                          ? 'No results have been reported for this election yet.'
                          : 'No candidate totals are available.'
                }
            />

            <span className="mt-auto inline-flex items-center gap-2 pt-5 text-sm font-semibold text-primary">
                {card.awaiting ? 'Open state record' : 'Open election record'}
                <ArrowUpRight className="size-4 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5" aria-hidden="true" />
            </span>
        </Link>
    );
}

function ResultCard({ card }: { card: ElectionCard }) {
    const badge = cardStatus(card);

    return (
        <Link
            href={card.href}
            className="glass-card lift-3d group flex min-w-0 flex-col rounded-3xl p-5"
        >
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="text-xs font-semibold uppercase tracking-[0.18em] text-muted">
                        {card.election?.type_label ?? 'Election'}
                        {card.state && <span> · {card.state.code}</span>}
                    </p>
                    <h3 className="mt-1 line-clamp-2 text-lg font-semibold tracking-tight">{card.election?.name}</h3>
                    <p className="mt-0.5 line-clamp-1 text-sm text-muted">
                        {card.state?.name ?? 'National election'}
                    </p>
                </div>
                <Badge tone={badge.tone} size="sm">
                    {badge.label}
                </Badge>
            </div>

            <CardMeta card={card} />

            <Standings
                rows={card.standings}
                empty={
                    card.basis === 'none'
                        ? 'No results have been reported for this election yet.'
                        : 'No candidate totals are available.'
                }
            />

            <span className="mt-auto inline-flex items-center gap-2 pt-5 text-sm font-semibold text-primary">
                Open election record
                <ArrowUpRight className="size-4 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5" aria-hidden="true" />
            </span>
        </Link>
    );
}

function FilterBar({
    filters,
    options,
    onStateChange,
    onTypeChange,
    onElectionChange,
    onClear,
}: {
    filters: Props['filters'];
    options: FilterOptions;
    onStateChange: (value: string) => void;
    onTypeChange: (value: string) => void;
    onElectionChange: (value: string) => void;
    onClear: () => void;
}) {
    const hasFilters = Boolean(filters.state || filters.type || filters.election);

    return (
        <div className="glass-card mt-6 rounded-3xl p-5">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-center gap-2 text-sm font-semibold">
                    <Filter className="size-4 text-primary" aria-hidden="true" />
                    Filter the record
                </div>
                {hasFilters && (
                    <button
                        type="button"
                        onClick={onClear}
                        className="text-sm font-semibold text-primary hover:underline"
                    >
                        Clear filters
                    </button>
                )}
            </div>

            <div className="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <label className="space-y-2 text-sm">
                    <span className="font-medium">State</span>
                    <select
                        value={filters.state ?? ''}
                        onChange={(event) => onStateChange(event.target.value)}
                        className="w-full glass-card rounded-3xl px-3 py-2 text-sm text-foreground outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/25"
                    >
                        <option value="">All states and the FCT</option>
                        {options.states.map((state) => (
                            <option key={state.code} value={state.code}>
                                {state.name}
                            </option>
                        ))}
                    </select>
                </label>

                <label className="space-y-2 text-sm">
                    <span className="font-medium">Election type</span>
                    <select
                        value={filters.type ?? ''}
                        onChange={(event) => onTypeChange(event.target.value)}
                        className="w-full glass-card rounded-3xl px-3 py-2 text-sm text-foreground outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/25"
                    >
                        <option value="">All election types</option>
                        {options.types.map((type) => (
                            <option key={type.value} value={type.value}>
                                {type.label}
                            </option>
                        ))}
                    </select>
                </label>

                <label className="space-y-2 text-sm">
                    <span className="font-medium">Specific election</span>
                    <select
                        value={filters.election ?? ''}
                        onChange={(event) => onElectionChange(event.target.value)}
                        disabled={!filters.state}
                        className="w-full glass-card rounded-3xl px-3 py-2 text-sm text-foreground outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:cursor-not-allowed disabled:opacity-60"
                    >
                        <option value="">
                            {filters.state ? 'All matching elections' : 'Select a state first'}
                        </option>
                        {options.elections.map((election) => (
                            <option key={election.slug} value={election.slug}>
                                {election.name}
                            </option>
                        ))}
                    </select>
                </label>
            </div>
        </div>
    );
}

function Pagination({ explorer }: { explorer: Explorer }) {
    if (explorer.last_page <= 1) {
        return null;
    }

    return (
        <nav className="mt-8 flex flex-wrap items-center justify-between gap-4" aria-label="Results pages">
            <p className="text-sm text-muted">
                Showing {explorer.from ?? 0}–{explorer.to ?? 0} of {numberFormatter.format(explorer.total)}
            </p>
            <div className="flex flex-wrap items-center gap-2">
                {explorer.links.map((link, index) => {
                    if (!link.url) {
                        return (
                            <span
                                key={`${link.label}-${index}`}
                                className="rounded-full border border-border px-3 py-1.5 text-sm text-muted opacity-50"
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        );
                    }

                    return (
                        <Link
                            key={`${link.label}-${index}`}
                            href={link.url}
                            preserveScroll
                            className={
                                link.active
                                    ? 'rounded-full bg-primary px-3 py-1.5 text-sm font-semibold text-primary-foreground'
                                    : 'rounded-full border border-border px-3 py-1.5 text-sm font-semibold hover:border-primary/40'
                            }
                            dangerouslySetInnerHTML={{ __html: link.label }}
                        />
                    );
                })}
            </div>
        </nav>
    );
}

export default function Home({ presidency, stateCards, explorer, filters, filterOptions, archive, coverage }: Props) {
    const { auth } = usePage<SharedProps>().props;
    const user = auth.user;
    const presidencyBadge = presidency ? cardStatus(presidency) : null;
    const [filterState, setFilterState] = useState(filters.state ?? '');
    const [filterType, setFilterType] = useState(filters.type ?? '');
    const [filterElection, setFilterElection] = useState(filters.election ?? '');
    const hasFilters = Boolean(filters.state || filters.type || filters.election);

    const applyFilters = (next: { state?: string; type?: string; election?: string }) => {
        const values = {
            state: next.state ?? filterState,
            type: next.type ?? filterType,
            election: next.election ?? filterElection,
        };

        const query: Record<string, string> = {};
        if (values.state) query.state = values.state;
        if (values.type) query.type = values.type;
        if (values.election) query.election = values.election;

        router.get('/', query, { preserveScroll: true, preserveState: true, replace: true });
    };

    const handleStateChange = (value: string) => {
        setFilterState(value);
        setFilterElection('');
        applyFilters({ state: value, election: '' });
    };

    const handleTypeChange = (value: string) => {
        setFilterType(value);
        setFilterElection('');
        applyFilters({ type: value, election: '' });
    };

    const handleElectionChange = (value: string) => {
        setFilterElection(value);
        applyFilters({ election: value });
    };

    const handleClear = () => {
        setFilterState('');
        setFilterType('');
        setFilterElection('');
        router.get('/', {}, { preserveScroll: true, preserveState: true, replace: true });
    };

    return (
        <PublicLayout>
            <Head title="Independent election intelligence" />

            <section className="container-page py-16 sm:py-24">
                <div className="grid items-center gap-10 lg:grid-cols-[1.12fr_0.88fr]">
                    <div className="max-w-3xl">
                        <Badge tone="primary">
                            <Radio className="size-3.5" aria-hidden="true" />
                            People's Redemption Party · Realtime Election Intelligence
                        </Badge>
                        <h1 className="mt-6 text-balance text-5xl font-semibold tracking-tight sm:text-6xl">
                            Nigeria votes.{' '}
                            <span className="bg-gradient-to-r from-primary via-primary to-lime-600 bg-clip-text text-transparent dark:to-accent">
                                PRP tracks it live.
                            </span>
                        </h1>
                        <p className="mt-6 max-w-2xl text-lg leading-relaxed text-muted">
                            From the first polling unit to the final collation, this is the People's Redemption
                            Party's realtime window on Nigerian elections — verified field reports, signed result
                            sheets and transparent tallies across all 36 states and the Federal Capital Territory.
                            No rumours. Only evidence.
                        </p>

                        <div className="mt-8 flex flex-wrap items-center gap-3">
                            {user?.can_access_situation_room ? (
                                <Link href="/situation-room" className={buttonStyles('primary', 'lg')}>
                                    Open the PRP situation room
                                    <ArrowRight className="size-4" aria-hidden="true" />
                                </Link>
                            ) : user ? (
                                <span className={buttonStyles('secondary', 'lg')}>Signed in as {user.name}</span>
                            ) : (
                                <Link href="/login" className={buttonStyles('primary', 'lg')}>
                                    Enter the PRP situation room
                                    <ArrowRight className="size-4" aria-hidden="true" />
                                </Link>
                            )}
                            <a href="#results" className={buttonStyles('secondary', 'lg')}>
                                Explore live results
                            </a>
                        </div>

                        <p className="mt-5 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-muted">
                            <span className="inline-flex items-center gap-1.5">
                                <ShieldCheck className="size-4 text-primary" aria-hidden="true" /> Signed evidence first
                            </span>
                            <span className="inline-flex items-center gap-1.5">
                                <Users className="size-4 text-primary" aria-hidden="true" /> Agents in every ward
                            </span>
                            <span className="inline-flex items-center gap-1.5">
                                <Eye className="size-4 text-primary" aria-hidden="true" /> INEC remains the sole authority
                            </span>
                        </p>
                    </div>

                    <div className="glass-card lift-3d animate-float-y rounded-[2rem] p-6 sm:p-7">
                        <div className="relative z-10">
                            <div className="flex items-center justify-between gap-3">
                                <p className="inline-flex items-center gap-2 text-sm font-semibold uppercase tracking-[0.18em] text-muted">
                                    <span className="relative flex size-2.5">
                                        <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-primary opacity-60" />
                                        <span className="relative inline-flex size-2.5 rounded-full bg-primary" />
                                    </span>
                                    Realtime operations
                                </p>
                                <Badge tone="primary" size="sm">
                                    <Vote className="size-3" aria-hidden="true" /> Live
                                </Badge>
                            </div>

                            <dl className="mt-6 space-y-4">
                                <div className="flex items-end justify-between gap-4">
                                    <div>
                                        <dd className="text-3xl font-semibold tabular-nums tracking-tight">
                                            {numberFormatter.format(coverage.polling_units)}
                                        </dd>
                                        <dt className="mt-0.5 text-sm text-muted">Polling units mapped nationwide</dt>
                                    </div>
                                    <Activity className="size-5 shrink-0 text-primary" aria-hidden="true" />
                                </div>
                                <div className="flex items-end justify-between gap-4">
                                    <div>
                                        <dd className="text-3xl font-semibold tabular-nums tracking-tight">
                                            {numberFormatter.format(coverage.registered_voters)}
                                        </dd>
                                        <dt className="mt-0.5 text-sm text-muted">Registered voters on record</dt>
                                    </div>
                                    <Users className="size-5 shrink-0 text-primary" aria-hidden="true" />
                                </div>
                                <div>
                                    <div className="flex items-center justify-between text-sm">
                                        <span className="text-muted">States &amp; FCT covered</span>
                                        <span className="font-semibold tabular-nums">{numberFormatter.format(coverage.states)} / 37</span>
                                    </div>
                                    <div className="mt-2 h-2.5 overflow-hidden rounded-full bg-foreground/10" role="progressbar" aria-valuenow={coverage.states} aria-valuemin={0} aria-valuemax={37}>
                                        <div className="h-full rounded-full bg-gradient-to-r from-primary to-accent transition-all" style={{ width: `${Math.min(100, (coverage.states / 37) * 100)}%` }} />
                                    </div>
                                </div>
                            </dl>

                            <p className="mt-6 border-t border-border/60 pt-4 text-xs leading-relaxed text-muted">
                                Every figure on this platform traces to a source. Live tallies are field reports
                                under verification; INEC declarations are reproduced exactly as published.
                            </p>
                        </div>
                    </div>
                </div>

                <div className="glass-card mt-10 overflow-hidden rounded-full py-3" aria-hidden="true">
                    <div className="animate-ticker flex w-max items-center gap-8 whitespace-nowrap px-6 text-sm font-medium text-muted">
                        {[0, 1].map((copy) => (
                            <span key={copy} className="flex items-center gap-8">
                                <span>{numberFormatter.format(coverage.polling_units)} polling units mapped</span>
                                <span className="text-primary">•</span>
                                <span>{numberFormatter.format(coverage.registered_voters)} registered voters on record</span>
                                <span className="text-primary">•</span>
                                <span>Realtime polling-unit reports</span>
                                <span className="text-primary">•</span>
                                <span>Signed evidence before verification</span>
                                <span className="text-primary">•</span>
                                <span>36 states + FCT covered</span>
                                <span className="text-primary">•</span>
                                <span>PRP agent network nationwide</span>
                                <span className="text-primary">•</span>
                            </span>
                        ))}
                    </div>
                </div>

                <div className="mt-16 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {[
                        {
                            icon: Radio,
                            title: 'Realtime from the polling unit',
                            body: 'As votes are counted, PRP agents send in polling-unit figures with signed evidence — no waiting for rumours or press summaries.',
                        },
                        {
                            icon: Vote,
                            title: 'Every vote, every unit',
                            body: 'From ward collation to state totals, the platform follows the same chain INEC uses — so PRP always knows where it stands.',
                        },
                        {
                            icon: FileCheck,
                            title: 'Signed evidence first',
                            body: 'No figure is published from thin air. Each report is filed with its signed result sheet before it reaches verification.',
                        },
                        {
                            icon: ShieldCheck,
                            title: 'Verified before it counts',
                            body: 'Trained reviewers check every submission and evidence file. Discrepancies are flagged, tracked and resolved on record.',
                        },
                        {
                            icon: Activity,
                            title: 'PRP situation room',
                            body: 'Campaign teams watch coverage, submissions and evidence in real time — and see exactly which units are still outstanding.',
                        },
                        {
                            icon: Eye,
                            title: 'An open, auditable record',
                            body: 'Every published number carries its source, freshness and verification state. INEC remains the sole authority for official results.',
                        },
                    ].map((item) => (
                        <div key={item.title} className="glass-card lift-3d group rounded-3xl p-6">
                            <span className="relative z-10 inline-flex size-11 items-center justify-center rounded-2xl bg-primary/12 text-primary shadow-[0_1px_0_rgb(255_255_255/0.35)_inset,0_10px_24px_-12px_rgb(0_0_0/0.45)] transition group-hover:scale-110 dark:bg-primary/20">
                                <item.icon className="size-5" aria-hidden="true" />
                            </span>
                            <h2 className="relative z-10 mt-4 text-base font-semibold">{item.title}</h2>
                            <p className="relative z-10 mt-2 text-sm leading-relaxed text-muted">{item.body}</p>
                        </div>
                    ))}
                </div>

                <div className="glass-card mt-6 rounded-3xl p-6 sm:p-7" aria-label="How realtime tracking works">
                    <div className="relative z-10">
                        <p className="text-sm font-semibold uppercase tracking-[0.2em] text-primary">How it works</p>
                        <div className="mt-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                            {[
                                { step: '01', icon: Users, title: 'Assign agents', body: 'PRP officers are placed in wards and polling units across Nigeria.' },
                                { step: '02', icon: Radio, title: 'Report live', body: 'Agents submit polling-unit figures with GPS, ballot accounting and evidence.' },
                                { step: '03', icon: ShieldCheck, title: 'Verify evidence', body: 'Reviewers confirm the signed sheets match the figures before counting them.' },
                                { step: '04', icon: Eye, title: 'Publish with proof', body: 'Verified tallies appear with full provenance — live, declared, or awaiting record.' },
                            ].map((item) => (
                                <div key={item.step} className="flex gap-3">
                                    <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-2xl bg-foreground/5 text-primary">
                                        <item.icon className="size-5" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <p className="text-xs font-semibold uppercase tracking-wider text-muted">Step {item.step}</p>
                                        <h3 className="mt-0.5 text-sm font-semibold">{item.title}</h3>
                                        <p className="mt-1 text-sm leading-relaxed text-muted">{item.body}</p>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>

                <section className="mt-16" aria-labelledby="coverage-heading">
                    <div className="flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <p className="text-sm font-semibold uppercase tracking-[0.2em] text-primary">
                                National coverage
                            </p>
                            <h2 id="coverage-heading" className="mt-2 text-3xl font-semibold tracking-tight">
                                Built for every state and the FCT
                            </h2>
                        </div>
                        <p className="max-w-md text-sm leading-relaxed text-muted">
                            The same workflow — assignment, submission, evidence, review and publication — applies
                            across the whole federation, not a single state.
                        </p>
                    </div>

                    <dl className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                        {[
                            { label: 'States and FCT', value: coverage.states },
                            { label: 'Local government areas', value: coverage.lgas },
                            { label: 'Wards', value: coverage.wards },
                            { label: 'Polling units', value: coverage.polling_units },
                            { label: 'Registered voters on record', value: coverage.registered_voters },
                        ].map((stat) => (
                            <div key={stat.label} className="glass-card lift-3d rounded-3xl p-6">
                                <dd className="text-3xl font-semibold tabular-nums tracking-tight">
                                    {numberFormatter.format(stat.value)}
                                </dd>
                                <dt className="mt-1 text-sm text-muted">{stat.label}</dt>
                            </div>
                        ))}
                    </dl>
                </section>

                <div id="results" className="mt-16 scroll-mt-24">
                    <div className="flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <p className="text-sm font-semibold uppercase tracking-[0.2em] text-primary">The record</p>
                            <h2 className="mt-2 text-3xl font-semibold tracking-tight">Live reports and official results</h2>
                            <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted">
                                Live reports are field submissions and remain labelled as such. Official declared
                                figures are reproduced from cited INEC records; INEC remains the sole authority.
                            </p>
                        </div>
                        <Link
                            href="/elections"
                            className="inline-flex items-center gap-2 text-sm font-semibold text-primary hover:underline"
                        >
                            Browse the archive
                            <ArrowUpRight className="size-4" aria-hidden="true" />
                        </Link>
                    </div>

                    <FilterBar
                        filters={filters}
                        options={filterOptions}
                        onStateChange={handleStateChange}
                        onTypeChange={handleTypeChange}
                        onElectionChange={handleElectionChange}
                        onClear={handleClear}
                    />

                    {!hasFilters && (
                        <>
                            {presidency && (
                                <section className="mt-8" aria-labelledby="presidency-heading">
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <div>
                                            <p className="text-xs font-semibold uppercase tracking-[0.18em] text-muted">The presidency</p>
                                            <h3 id="presidency-heading" className="mt-1 text-2xl font-semibold tracking-tight">
                                                {presidency.election?.name}
                                            </h3>
                                        </div>
                                        {presidencyBadge && (
                                            <Badge tone={presidencyBadge.tone}>
                                                {presidency.basis === 'declared' ? 'Official declared' : presidencyBadge.label}
                                            </Badge>
                                        )}
                                    </div>

                                    <div className="glass-card mt-4 rounded-3xl p-6">
                                        <div className="flex flex-wrap items-start justify-between gap-4">
                                            <div className="max-w-xl">
                                                <CardMeta card={presidency} />
                                                {presidency.leader && (
                                                    <p className="mt-3 text-sm text-muted">
                                                        Leading: <span className="font-semibold text-foreground">{presidency.leader.name}</span>
                                                        {presidency.leader.party && <span> · {presidency.leader.party}</span>}
                                                        <span className="tabular-nums">
                                                            {' '}
                                                            — {numberFormatter.format(presidency.leader.votes)} votes
                                                        </span>
                                                    </p>
                                                )}
                                            </div>
                                            <Link href={presidency.href} className={buttonStyles('secondary', 'sm')}>
                                                Full record
                                                <ArrowRight className="size-4" aria-hidden="true" />
                                            </Link>
                                        </div>

                                        <Standings
                                            rows={presidency.standings}
                                            collapsible
                                            empty={
                                                presidency.basis === 'none'
                                                    ? 'Results have not yet been reported for this election.'
                                                    : 'No candidate totals are available.'
                                            }
                                        />

                                        <p className="mt-4 border-t border-border/70 pt-4 text-xs text-muted">
                                            {archive.total} elections on record · {archive.upcoming} upcoming ·{' '}
                                            {archive.archived} archived. Figures are reproduced from cited sources; INEC
                                            remains the sole authority for official results.
                                        </p>
                                    </div>
                                </section>
                            )}

                            <section className="mt-12" aria-labelledby="states-heading">
                                <div className="flex flex-wrap items-end justify-between gap-3">
                                    <div>
                                        <p className="text-xs font-semibold uppercase tracking-[0.18em] text-muted">Governorships</p>
                                        <h3 id="states-heading" className="mt-1 text-2xl font-semibold tracking-tight">
                                            All 36 states and the Federal Capital Territory
                                        </h3>
                                    </div>
                                    <p className="text-sm text-muted">
                                        {numberFormatter.format(stateCards.length)} state records
                                    </p>
                                </div>

                                <div className="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                                    {stateCards.map((card) => (
                                        <StateCard key={card.state?.code ?? card.election?.slug} card={card} />
                                    ))}
                                </div>
                            </section>
                        </>
                    )}

                    {hasFilters && (
                        <section className="mt-8" aria-labelledby="explorer-heading">
                            <div className="flex flex-wrap items-end justify-between gap-3">
                                <div>
                                    <p className="text-xs font-semibold uppercase tracking-[0.18em] text-muted">Filtered record</p>
                                    <h3 id="explorer-heading" className="mt-1 text-2xl font-semibold tracking-tight">
                                        {numberFormatter.format(explorer.total)} matching election
                                        {explorer.total === 1 ? '' : 's'}
                                    </h3>
                                </div>
                                <p className="text-sm text-muted">
                                    Page {explorer.current_page} of {Math.max(explorer.last_page, 1)}
                                </p>
                            </div>

                            {explorer.data.length === 0 ? (
                                <p className="glass-card mt-4 rounded-3xl p-6 text-sm text-muted">
                                    No elections match these filters. Try a different state, election type or specific
                                    election.
                                </p>
                            ) : (
                                <div className="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                                    {explorer.data.map((card) => (
                                        <ResultCard key={card.election?.slug ?? card.href} card={card} />
                                    ))}
                                </div>
                            )}

                            <Pagination explorer={explorer} />

                            <p className="mt-6 border-t border-border/70 pt-4 text-xs text-muted">
                                {archive.total} elections on record · {archive.upcoming} upcoming ·{' '}
                                {archive.archived} archived. Figures are reproduced from cited sources; INEC remains
                                the sole authority for official results.
                            </p>
                        </section>
                    )}
                </div>
            </section>
        </PublicLayout>
    );
}
