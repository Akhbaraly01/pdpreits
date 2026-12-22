import { Head, Link, router } from '@inertiajs/react';
import { ArrowUpRight, CalendarDays, Database, Filter, Vote } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { PublicLayout } from '@/layouts/PublicLayout';
import { cn } from '@/lib/cn';

type ElectionRow = {
    slug: string;
    name: string;
    type: string;
    type_label: string;
    scope: string;
    status: string;
    status_label: string;
    election_date: string | null;
    description: string | null;
    is_demo: boolean;
    candidate_count: number;
    data_source: string | null;
    state: { code: string; name: string } | null;
};

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type ElectionPage = {
    data: ElectionRow[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: PaginationLink[];
};

type TypeOption = {
    value: string;
    label: string;
    scope: string;
    count: number;
};

type Props = {
    elections: ElectionPage;
    filter: string;
    type_filter: string;
    total: number;
    types: TypeOption[];
    counts: {
        total: number;
        upcoming: number;
        live: number;
        declared: number;
        archived: number;
    };
};

const statusTone: Record<string, 'primary' | 'success' | 'warning' | 'neutral'> = {
    upcoming: 'primary',
    live: 'success',
    collation: 'warning',
    declared: 'success',
    archived: 'neutral',
};

const filters = [
    { key: 'all', label: 'All' },
    { key: 'upcoming', label: 'Upcoming' },
    { key: 'live', label: 'Live' },
    { key: 'declared', label: 'Declared' },
    { key: 'archived', label: 'Archived' },
] as const;

const scopes = ['Federal', 'State', 'Local'] as const;

const dateFormatter = new Intl.DateTimeFormat('en-NG', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});

const numberFormatter = new Intl.NumberFormat('en-NG');

function formatDate(value: string | null): string {
    if (!value) {
        return 'Date to be confirmed';
    }

    return dateFormatter.format(new Date(`${value}T00:00:00`));
}

function applyFilters(next: { status?: string; type?: string }) {
    const status = next.status ?? undefined;
    const type = next.type ?? undefined;
    const query: Record<string, string> = {};

    if (status && status !== 'all') {
        query.status = status;
    }

    if (type && type !== 'all') {
        query.type = type;
    }

    router.get('/elections', query, { preserveScroll: true, preserveState: true, replace: true });
}

function ElectionCard({ election }: { election: ElectionRow }) {
    return (
        <Link
            href={`/elections/${election.slug}`}
            className="glass group flex h-full flex-col rounded-3xl p-6 transition hover:border-primary/40"
        >
            <div className="flex flex-wrap items-center gap-2">
                <Badge tone={statusTone[election.status] ?? 'neutral'}>{election.status_label}</Badge>
                <Badge tone="neutral">{election.type_label}</Badge>
                {election.is_demo && <Badge tone="warning">Demo</Badge>}
            </div>

            <h3 className="mt-4 text-xl font-semibold tracking-tight">{election.name}</h3>

            <p className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted">
                <span className="inline-flex items-center gap-2">
                    <CalendarDays className="size-4" aria-hidden="true" />
                    {formatDate(election.election_date)}
                </span>
                {election.state && (
                    <span className="inline-flex items-center gap-1.5 font-medium text-foreground/80">
                        {election.state.code} · {election.state.name}
                    </span>
                )}
            </p>

            {election.description && (
                <p className="mt-3 line-clamp-3 text-sm leading-relaxed text-muted">{election.description}</p>
            )}

            <div className="mt-auto flex flex-wrap items-center justify-between gap-3 pt-5 text-xs text-muted">
                <span className="inline-flex items-center gap-1.5">
                    <Database className="size-3.5" aria-hidden="true" />
                    {election.data_source ?? 'Source pending'}
                </span>
                <span className="inline-flex items-center gap-1.5 font-semibold text-foreground">
                    {numberFormatter.format(election.candidate_count)}{' '}
                    {election.candidate_count === 1 ? 'candidate' : 'candidates'}
                    <ArrowUpRight
                        className="size-4 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5"
                        aria-hidden="true"
                    />
                </span>
            </div>
        </Link>
    );
}

function Pagination({ elections }: { elections: ElectionPage }) {
    if (elections.last_page <= 1) {
        return null;
    }

    return (
        <nav className="mt-10 flex flex-wrap items-center justify-between gap-4" aria-label="Election archive pages">
            <p className="text-sm text-muted">
                Showing {elections.from ?? 0}–{elections.to ?? 0} of {numberFormatter.format(elections.total)}
            </p>
            <div className="flex flex-wrap items-center gap-2">
                {elections.links.map((link, index) => {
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
                            className={cn(
                                'rounded-full px-3 py-1.5 text-sm font-semibold transition',
                                link.active
                                    ? 'bg-primary text-primary-foreground'
                                    : 'border border-border hover:border-primary/40',
                            )}
                            dangerouslySetInnerHTML={{ __html: link.label }}
                        />
                    );
                })}
            </div>
        </nav>
    );
}

export default function ElectionsIndex({ elections, filter, type_filter, total, types, counts }: Props) {
    const visibleCount = elections.data.length;
    const grouped = scopes
        .map((scope) => ({
            scope,
            items: elections.data.filter((election) => election.scope === scope),
        }))
        .filter((group) => group.items.length > 0);

    return (
        <PublicLayout>
            <Head title="Election archive" />

            <section className="container-page py-16 sm:py-20">
                <div className="max-w-3xl">
                    <p className="text-sm font-semibold uppercase tracking-[0.2em] text-primary">Election archive</p>
                    <h1 className="mt-3 text-balance text-4xl font-semibold tracking-tight sm:text-5xl">
                        Every contest, one record.
                    </h1>
                    <p className="mt-4 max-w-2xl text-base leading-relaxed text-muted">
                        Browse past and upcoming elections by status and level of government. Published figures carry
                        their source, retrieval date and verification state. Where no verified data has been imported,
                        nothing is shown.
                    </p>
                </div>

                <dl className="mt-10 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    {[
                        { label: 'Elections on record', value: counts.total },
                        { label: 'Upcoming', value: counts.upcoming },
                        { label: 'Live or collating', value: counts.live },
                        { label: 'Declared', value: counts.declared },
                        { label: 'Archived', value: counts.archived },
                    ].map((item) => (
                        <div key={item.label} className="glass rounded-2xl px-5 py-4">
                            <dt className="text-xs font-semibold uppercase tracking-[0.15em] text-muted">
                                {item.label}
                            </dt>
                            <dd className="mt-2 text-2xl font-semibold tabular-nums">
                                {numberFormatter.format(item.value)}
                            </dd>
                        </div>
                    ))}
                </dl>

                <div className="mt-10 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <nav className="flex flex-wrap items-center gap-2" aria-label="Filter elections by status">
                        <Filter className="mr-1 size-4 text-muted" aria-hidden="true" />
                        {filters.map((item) => (
                            <button
                                key={item.key}
                                type="button"
                                onClick={() => applyFilters({ status: item.key, type: type_filter })}
                                aria-current={filter === item.key ? 'page' : undefined}
                                className={cn(
                                    'rounded-full border px-4 py-2 text-sm font-medium transition',
                                    filter === item.key
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-card/60 text-muted hover:border-primary/40 hover:text-foreground',
                                )}
                            >
                                {item.label}
                            </button>
                        ))}
                    </nav>

                    <label className="flex min-w-0 items-center gap-2 text-sm">
                        <span className="shrink-0 text-muted">Level</span>
                        <select
                            value={type_filter}
                            onChange={(event) => applyFilters({ status: filter, type: event.target.value })}
                            className="glass-card min-w-0 max-w-full flex-1 rounded-3xl px-3 py-2 text-sm text-foreground outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/25 sm:flex-none"
                        >
                            <option value="all">All election types</option>
                            {types.map((type) => (
                                <option key={type.value} value={type.value}>
                                    {type.scope} · {type.label} ({type.count})
                                </option>
                            ))}
                        </select>
                    </label>
                </div>

                <p className="mt-6 text-sm text-muted" aria-live="polite">
                    {numberFormatter.format(total)} matching {total === 1 ? 'election' : 'elections'} · page{' '}
                    {elections.current_page} of {Math.max(elections.last_page, 1)} · {visibleCount} shown
                </p>

                {visibleCount === 0 ? (
                    <div className="glass mt-6 rounded-3xl px-6 py-16 text-center">
                        <Vote className="mx-auto size-8 text-muted" aria-hidden="true" />
                        <h2 className="mt-4 text-lg font-semibold">No elections match these filters</h2>
                        <p className="mx-auto mt-2 max-w-md text-sm text-muted">
                            Try another status or election type, or view the full archive.
                        </p>
                        <Link
                            href="/elections"
                            className="mt-6 inline-flex items-center gap-2 rounded-full bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground"
                        >
                            View all elections
                        </Link>
                    </div>
                ) : (
                    <div className="mt-6 space-y-10">
                        {grouped.map((group) => (
                            <section key={group.scope} aria-labelledby={`scope-${group.scope}`}>
                                <div className="flex flex-wrap items-baseline justify-between gap-2">
                                    <h2
                                        id={`scope-${group.scope}`}
                                        className="text-sm font-semibold uppercase tracking-[0.18em] text-muted"
                                    >
                                        {group.scope} contests
                                    </h2>
                                    <p className="text-sm text-muted">
                                        {numberFormatter.format(group.items.length)} on this page
                                    </p>
                                </div>
                                <ul className="mt-3 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                                    {group.items.map((election) => (
                                        <li key={election.slug}>
                                            <ElectionCard election={election} />
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        ))}
                    </div>
                )}

                <Pagination elections={elections} />
            </section>
        </PublicLayout>
    );
}
