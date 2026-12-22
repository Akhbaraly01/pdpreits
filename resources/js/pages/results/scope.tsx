import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarDays,
    ChevronRight,
    Info,
    LockKeyhole,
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

type StandingCandidate = {
    key: string;
    id: number | null;
    name: string;
    running_mate: string | null;
    slug: string | null;
    party: Party | null;
    state_id: number | null;
    declared_votes: number | null;
    live_votes: number;
    votes: number | null;
    share: number | null;
    position: number | null;
};

type ScopeTotals = {
    registered_voters: number;
    accredited_voters: number | null;
    ballots_issued: number | null;
    valid_votes: number | null;
    rejected_votes: number | null;
    cast_votes: number | null;
    turnout_percent: number | null;
    reporting_submissions: number;
};

type Standing = {
    basis: 'live' | 'declared' | 'none';
    has_live: boolean;
    reported_units: number;
    pending_votes: number;
    verified_votes: number;
    flagged_votes: number;
    live_votes: number;
    declared_votes: number;
    valid_votes: number | null;
    leader: { name: string; party: string | null; votes: number; share: number | null } | null;
    margin: number | null;
    candidates: StandingCandidate[];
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
    top_candidates: Array<{
        key: string;
        name: string;
        party: Party | null;
        votes: number;
    }>;
    href?: string;
};

type Children = {
    level: 'state' | 'lga' | 'ward' | 'polling_unit';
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

type Detail = {
    basis: 'live' | 'none';
    has_live: boolean;
    reported_units: number;
    live_votes: number;
    votes: number | null;
    rejected_votes: number;
    pending_votes: number;
    verified_votes: number;
    flagged_votes: number;
    candidates: Array<{
        id: number;
        name: string;
        party: Party | null;
        declared_votes: number | null;
        live_votes: number;
        votes: number | null;
        share: number | null;
    }>;
    results: Array<{
        id: number;
        candidate_id: number | null;
        name: string;
        party: Party | null;
        votes: number;
        agent_name: string | null;
        status: string;
        status_label: string;
        is_rejected: boolean;
        submission_reference: string | null;
        reported_at: string | null;
    }>;
    submissions: Array<{
        id: number;
        reference: string;
        status: string;
        status_label: string;
        agent: string | null;
        reported_at: string | null;
        accredited_voters: number | null;
        total_valid_votes: number | null;
        rejected_votes: number | null;
        presiding_officer_name: string | null;
        result_announced_at: string | null;
        evidence: Array<{
            id: number;
            original_name: string;
            mime_type: string;
            size: number;
            sha256: string;
            captured_at: string | null;
            is_public: boolean;
        }>;
    }>;
};

type Props = {
    election: {
        slug: string;
        name: string;
        type_label: string;
        status: string;
        status_label: string;
        election_date: string | null;
        state: { code: string; name: string } | null;
        total_units: number;
        registered_voters: number;
    };
    scope: {
        level: 'state' | 'lga' | 'ward' | 'polling_unit';
        label: string;
        state: { code: string; name: string };
        lga: { code: string; name: string } | null;
        ward: { code: string; name: string } | null;
        polling_unit: { code: string; name: string; registered_voters: number | null } | null;
    };
    breadcrumbs: Array<{ label: string; href: string }>;
    standing: Standing;
    children: Children | null;
    detail: Detail | null;
    totals: ScopeTotals;
};

const statusTone: Record<string, 'primary' | 'success' | 'warning' | 'danger' | 'neutral'> = {
    upcoming: 'primary',
    live: 'warning',
    collation: 'warning',
    declared: 'success',
    archived: 'neutral',
};

const childLabels: Record<string, string> = {
    state: 'States',
    lga: 'Local governments',
    ward: 'Wards',
    polling_unit: 'Polling units',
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

function formatDateTime(value: string | null): string {
    return value ? dateTimeFormatter.format(new Date(value)) : '—';
}

function formatBytes(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function PartyDot({ party }: { party: Party | null }) {
    return (
        <span
            aria-hidden="true"
            className="size-2.5 shrink-0 rounded-full bg-muted"
            style={party?.color ? { backgroundColor: party.color } : undefined}
        />
    );
}

function CandidateStandings({
    candidates,
    basis,
}: {
    candidates: StandingCandidate[];
    basis: 'live' | 'declared' | 'none';
}) {
    if (basis === 'none') {
        return (
            <div className="glass mt-4 rounded-3xl px-6 py-12 text-center">
                <Info className="mx-auto size-7 text-muted" aria-hidden="true" />
                <h2 className="mt-3 text-base font-semibold">No field reports at this level yet</h2>
                <p className="mx-auto mt-2 max-w-lg text-sm leading-relaxed text-muted">
                    Candidate totals appear only when polling-unit reports cover this geography. Official
                    declarations are published at election level and are never split into invented geographic
                    totals.
                </p>
            </div>
        );
    }

    return (
        <div className="glass mt-4 overflow-x-auto rounded-3xl">
            <table className="w-full min-w-[38rem] border-collapse text-left text-sm">
                <caption className="sr-only">Live candidate standings for this scope</caption>
                <thead>
                    <tr className="border-b border-border text-xs uppercase tracking-[0.12em] text-muted">
                        <th scope="col" className="px-5 py-3 font-semibold">
                            Pos.
                        </th>
                        <th scope="col" className="px-5 py-3 font-semibold">
                            Candidate
                        </th>
                        <th scope="col" className="px-5 py-3 text-right font-semibold">
                            Field votes
                        </th>
                        <th scope="col" className="px-5 py-3 text-right font-semibold">
                            Share
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {candidates.map((candidate) => (
                        <tr key={candidate.key} className="border-b border-border/70 last:border-0">
                            <td className="px-5 py-4 align-top">
                                {candidate.position ? (
                                    <span className="inline-grid size-7 place-items-center rounded-full bg-foreground/5 text-xs font-semibold tabular-nums">
                                        {candidate.position}
                                    </span>
                                ) : (
                                    <span className="text-muted">—</span>
                                )}
                            </td>
                            <td className="px-5 py-4 align-top">
                                <div className="flex items-center gap-2">
                                    <PartyDot party={candidate.party} />
                                    <span className="font-semibold">{candidate.name}</span>
                                </div>
                                <p className="mt-1 pl-[1.125rem] text-xs text-muted">
                                    {candidate.party?.name ?? 'Unmapped party'}
                                    {candidate.running_mate && <> · running mate {candidate.running_mate}</>}
                                </p>
                            </td>
                            <td className="px-5 py-4 text-right align-top font-semibold tabular-nums">
                                {formatNumber(candidate.votes)}
                            </td>
                            <td className="px-5 py-4 text-right align-top tabular-nums text-muted">
                                {candidate.share !== null ? `${candidate.share}%` : '—'}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function ChildrenTable({ children }: { children: Children }) {
    const label = childLabels[children.level] ?? 'Areas';

    return (
        <section aria-labelledby="children-heading">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 id="children-heading" className="text-xl font-semibold tracking-tight">
                        {label}
                    </h2>
                    <p className="mt-1 text-sm text-muted">
                        {children.has_live
                            ? 'Live field totals by area. Open an area to continue down the hierarchy.'
                            : 'Area structure is available. No polling-unit reports have been received in this scope yet.'}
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

            <div className="glass mt-4 overflow-hidden rounded-3xl">
                <ul className="divide-y divide-border/70">
                    {children.rows.map((row) => (
                        <li key={row.id}>
                            <Link
                                href={row.href ?? '#'}
                                className="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-4 transition hover:bg-foreground/[0.03]"
                            >
                                <span className="min-w-0 flex-1">
                                    <span className="flex items-center gap-2 font-semibold">
                                        <MapPin className="size-3.5 shrink-0 text-muted" aria-hidden="true" />
                                        {row.name}
                                        <span className="text-xs font-normal text-muted">{row.code}</span>
                                    </span>
                                    <span className="mt-1 block text-xs text-muted">
                                        {formatNumber(row.registered_voters)} registered ·{' '}
                                        {children.level === 'polling_unit'
                                            ? row.reported_units > 0
                                                ? 'report received'
                                                : 'no report yet'
                                            : `${formatNumber(row.reported_units)} of ${formatNumber(row.unit_count)} units reporting`}
                                    </span>
                                </span>
                                <span className="text-right">
                                    {row.leader ? (
                                        <>
                                            <span className="block text-sm font-semibold">
                                                {row.leader.name}
                                                {row.leader.party && (
                                                    <span className="text-muted"> · {row.leader.party}</span>
                                                )}
                                            </span>
                                            <span className="mt-0.5 block text-xs tabular-nums text-muted">
                                                {formatNumber(row.leader.votes)} field votes
                                            </span>
                                            {row.top_candidates.length > 1 && (
                                                <span className="mt-1 block text-xs tabular-nums text-muted">
                                                    {row.top_candidates
                                                        .slice(1, 4)
                                                        .map((candidate) => `${candidate.name} ${formatNumber(candidate.votes)}`)
                                                        .join(' · ')}
                                                </span>
                                            )}
                                        </>
                                    ) : (
                                        <span className="text-xs text-muted">Awaiting report</span>
                                    )}
                                </span>
                                <ChevronRight className="size-4 shrink-0 text-muted" aria-hidden="true" />
                            </Link>
                        </li>
                    ))}
                </ul>
            </div>
        </section>
    );
}

function TotalsStrip({ totals, label }: { totals: ScopeTotals; label: string }) {
    const items = [
        { label: 'Registered voters', value: formatNumber(totals.registered_voters) },
        { label: 'Accredited voters', value: formatNumber(totals.accredited_voters) },
        {
            label: 'Turnout',
            value: totals.turnout_percent !== null ? `${totals.turnout_percent}%` : '—',
        },
        { label: 'Ballots issued', value: formatNumber(totals.ballots_issued) },
        { label: 'Valid votes', value: formatNumber(totals.valid_votes) },
        { label: 'Rejected votes', value: formatNumber(totals.rejected_votes) },
        { label: 'Cast votes (valid + rejected)', value: formatNumber(totals.cast_votes) },
        { label: 'Reporting submissions', value: formatNumber(totals.reporting_submissions) },
    ];

    return (
        <section aria-labelledby="scope-totals-heading" className="mt-8">
            <h2 id="scope-totals-heading" className="text-xl font-semibold tracking-tight">
                Ballot totals — {label}
            </h2>
            <dl className="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                {items.map((item) => (
                    <div key={item.label} className="rounded-2xl border border-border bg-card/50 px-5 py-4">
                        <dt className="text-xs font-semibold uppercase tracking-[0.12em] text-muted">{item.label}</dt>
                        <dd className="mt-1.5 text-lg font-semibold tabular-nums">{item.value}</dd>
                    </div>
                ))}
            </dl>
            <p className="mt-2 text-xs text-muted">
                Registered voters come from the polling-unit register for this scope; accredited,
                issued, valid and rejected figures sum the field submissions received here
                (rejected submissions excluded).
            </p>
        </section>
    );
}

function VerificationSummary({ detail }: { detail: Detail }) {
    const items = [
        { label: 'Field votes', value: detail.live_votes },
        { label: 'Pending', value: detail.pending_votes },
        { label: 'Verified', value: detail.verified_votes },
        { label: 'Flagged', value: detail.flagged_votes },
        { label: 'Rejected', value: detail.rejected_votes },
    ];

    return (
        <dl className="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
            {items.map((item) => (
                <div key={item.label} className="rounded-2xl border border-border bg-card/50 px-5 py-4">
                    <dt className="text-xs font-semibold uppercase tracking-[0.12em] text-muted">{item.label}</dt>
                    <dd className="mt-1.5 text-lg font-semibold tabular-nums">{formatNumber(item.value)}</dd>
                </div>
            ))}
        </dl>
    );
}

function SubmissionEvidence({ detail }: { detail: Detail }) {
    if (detail.submissions.length === 0) {
        return (
            <p className="mt-3 rounded-2xl border border-dashed border-border px-5 py-4 text-sm text-muted">
                No field submission is recorded for this polling unit yet.
            </p>
        );
    }

    return (
        <div className="mt-4 space-y-4">
            {detail.submissions.map((submission) => (
                <article key={submission.id} className="rounded-3xl border border-border bg-card/50 p-6">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p className="text-xs font-semibold uppercase tracking-[0.12em] text-muted">
                                Submission {submission.reference}
                            </p>
                            <p className="mt-1 text-lg font-semibold">{submission.status_label}</p>
                            <p className="mt-1 text-sm text-muted">
                                {submission.agent ?? 'Agent not recorded'} · reported{' '}
                                {formatDateTime(submission.reported_at)}
                            </p>
                        </div>
                        <Badge tone={submission.status === 'verified' ? 'success' : submission.status === 'rejected' ? 'danger' : 'warning'}>
                            {submission.status_label}
                        </Badge>
                    </div>

                    <dl className="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        {[
                            { label: 'Accredited voters', value: submission.accredited_voters },
                            { label: 'Valid votes', value: submission.total_valid_votes },
                            { label: 'Rejected ballots', value: submission.rejected_votes },
                            { label: 'Result announced', value: submission.result_announced_at, date: true },
                        ].map((item) => (
                            <div key={item.label} className="rounded-2xl border border-border/70 px-4 py-3">
                                <dt className="text-xs uppercase tracking-[0.12em] text-muted">{item.label}</dt>
                                <dd className="mt-1 font-semibold tabular-nums">
                                    {item.date ? formatDateTime(item.value as string | null) : formatNumber(item.value as number | null)}
                                </dd>
                            </div>
                        ))}
                    </dl>

                    {submission.presiding_officer_name && (
                        <p className="mt-3 text-sm text-muted">
                            Presiding officer: <span className="font-medium text-foreground">{submission.presiding_officer_name}</span>
                        </p>
                    )}

                    <div className="mt-5 rounded-2xl border border-border/70 bg-background/40 p-4">
                        <p className="flex items-center gap-2 text-sm font-semibold">
                            <LockKeyhole className="size-4 text-muted" aria-hidden="true" />
                            Evidence files
                        </p>
                        {submission.evidence.length === 0 ? (
                            <p className="mt-2 text-sm text-muted">No evidence file is attached to this submission.</p>
                        ) : (
                            <ul className="mt-2 space-y-2 text-sm">
                                {submission.evidence.map((file) => (
                                    <li key={file.id} className="flex flex-wrap items-center justify-between gap-2">
                                        <span className="min-w-0 break-all font-medium">{file.original_name}</span>
                                        <span className="text-xs text-muted">
                                            {formatBytes(file.size)} · {file.mime_type}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                        <p className="mt-3 flex items-center gap-2 text-xs leading-relaxed text-muted">
                            <ShieldCheck className="size-3.5 shrink-0" aria-hidden="true" />
                            Signed polling-officer forms are private. Sign in with a reviewer account to inspect the evidence.
                        </p>
                    </div>
                </article>
            ))}
        </div>
    );
}

export default function ResultsScope({ election, scope, breadcrumbs, standing, children, detail, totals }: Props) {
    const currentStanding = detail
        ? {
              basis: detail.basis,
              candidates: detail.candidates.map((candidate, index) => ({
                  key: `candidate:${candidate.id}`,
                  id: candidate.id,
                  name: candidate.name,
                  running_mate: null,
                  slug: null,
                  party: candidate.party,
                  state_id: null,
                  declared_votes: candidate.declared_votes,
                  live_votes: candidate.live_votes,
                  votes: candidate.votes,
                  share: candidate.share,
                  position: candidate.votes !== null ? index + 1 : null,
              })),
          }
        : standing;

    return (
        <PublicLayout>
            <Head title={`${scope.label} · ${election.name}`} />

            <section className="container-page py-16 sm:py-20">
                <Link
                    href="/elections"
                    className="inline-flex items-center gap-2 text-sm font-medium text-muted transition hover:text-foreground"
                >
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    All elections
                </Link>

                <nav aria-label="Breadcrumb" className="mt-4 flex flex-wrap items-center gap-1 text-sm text-muted">
                    {breadcrumbs.map((crumb, index) => (
                        <span key={crumb.href} className="flex items-center gap-1">
                            {index > 0 && <ChevronRight className="size-3.5" aria-hidden="true" />}
                            <Link href={crumb.href} className="transition hover:text-foreground">
                                {crumb.label}
                            </Link>
                        </span>
                    ))}
                </nav>

                <div className="mt-6 max-w-3xl">
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge tone={statusTone[election.status] ?? 'neutral'}>{election.status_label}</Badge>
                        <Badge tone="neutral">{election.type_label}</Badge>
                        <Badge tone="primary">{childLabels[scope.level] ?? scope.level}</Badge>
                    </div>
                    <h1 className="mt-4 text-balance text-4xl font-semibold tracking-tight sm:text-5xl">
                        {scope.label}
                    </h1>
                    <p className="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted">
                        <span>{election.name}</span>
                        <span aria-hidden="true">·</span>
                        <span className="flex items-center gap-1.5">
                            <CalendarDays className="size-4" aria-hidden="true" />
                            {formatDate(election.election_date)}
                        </span>
                    </p>
                    <p className="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted">
                        <span>{scope.state.name} State</span>
                        {scope.lga && (
                            <>
                                <span aria-hidden="true">·</span>
                                <span>{scope.lga.name} LGA</span>
                            </>
                        )}
                        {scope.ward && (
                            <>
                                <span aria-hidden="true">·</span>
                                <span>{scope.ward.name} Ward</span>
                            </>
                        )}
                        {scope.polling_unit && (
                            <>
                                <span aria-hidden="true">·</span>
                                <span>{scope.polling_unit.name}</span>
                            </>
                        )}
                    </p>
                </div>

                {standing.leader && currentStanding.basis === 'live' ? (
                    <div className="mt-8 flex flex-wrap items-center gap-4 rounded-3xl border border-warning/30 bg-warning/5 px-6 py-5">
                        <Trophy className="size-6 text-warning" aria-hidden="true" />
                        <div className="min-w-0 flex-1">
                            <p className="text-xs font-semibold uppercase tracking-[0.15em] text-muted">
                                Leading field report
                            </p>
                            <p className="mt-1 text-lg font-semibold">
                                {standing.leader.name}
                                {standing.leader.party && <span className="text-muted"> · {standing.leader.party}</span>}
                            </p>
                        </div>
                        <div className="text-right">
                            <p className="text-xl font-semibold tabular-nums">{formatNumber(standing.leader.votes)}</p>
                            <p className="text-xs text-muted">
                                {standing.leader.share !== null ? `${standing.leader.share}% of field votes` : 'field votes'}
                                {standing.margin !== null && <> · margin {formatNumber(standing.margin)}</>}
                            </p>
                        </div>
                    </div>
                ) : null}

                <TotalsStrip totals={totals} label={scope.label} />

                <div className="mt-10 grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <div className="min-w-0 space-y-10">
                        <section aria-labelledby="scope-standings-heading">
                            <div className="flex flex-wrap items-end justify-between gap-3">
                                <div>
                                    <h2 id="scope-standings-heading" className="text-xl font-semibold tracking-tight">
                                        {detail ? 'Polling-unit standing' : 'Candidate field totals'}
                                    </h2>
                                    <p className="mt-1 text-sm text-muted">
                                        {currentStanding.basis === 'live'
                                            ? 'Provisional totals from field reports in this scope. These are not official declarations.'
                                            : 'No field reports have been received in this scope.'}
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-2 text-xs text-muted">
                                    <span className="rounded-full border border-border px-3 py-1">
                                        {formatNumber(standing.reported_units)} units reporting
                                    </span>
                                    <span className="rounded-full border border-border px-3 py-1">
                                        {formatNumber(standing.live_votes)} field votes
                                    </span>
                                </div>
                            </div>

                            {detail && <VerificationSummary detail={detail} />}

                            <CandidateStandings candidates={currentStanding.candidates} basis={currentStanding.basis} />
                        </section>

                        {detail && (
                            <section aria-labelledby="submission-heading">
                                <h2 id="submission-heading" className="text-xl font-semibold tracking-tight">
                                    Field submission and evidence
                                </h2>
                                <p className="mt-1 text-sm text-muted">
                                    Each submission is traced to its polling unit, agent, and private evidence files.
                                </p>
                                <SubmissionEvidence detail={detail} />
                            </section>
                        )}

                        {children && <ChildrenTable children={children} />}
                    </div>

                    <aside className="space-y-4">
                        <div className="glass rounded-3xl p-6">
                            <h2 className="flex items-center gap-2 text-sm font-semibold">
                                <ShieldCheck className="size-4 text-primary" aria-hidden="true" />
                                How to read this
                            </h2>
                            <ul className="mt-3 space-y-2 text-sm leading-relaxed text-muted">
                                <li>Field reports are provisional until reviewed. Rejected reports are excluded from totals but stay visible on the polling-unit record.</li>
                                <li>Official declared results are imported only at election level with source provenance. This platform never invents a state, LGA, or ward split.</li>
                                <li>INEC remains the sole authority for official election results.</li>
                            </ul>
                        </div>

                        <div className="rounded-3xl border border-border bg-card/50 p-6 text-sm">
                            <h2 className="font-semibold">Scope record</h2>
                            <dl className="mt-3 space-y-3">
                                <div>
                                    <dt className="text-xs uppercase tracking-[0.12em] text-muted">Registered voters</dt>
                                    <dd className="mt-1 font-semibold tabular-nums">
                                        {formatNumber(
                                            scope.polling_unit?.registered_voters ?? children?.totals.registered_voters ?? election.registered_voters,
                                        )}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-xs uppercase tracking-[0.12em] text-muted">Polling units</dt>
                                    <dd className="mt-1 font-semibold tabular-nums">
                                        {formatNumber(children?.totals.unit_count ?? election.total_units)}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-xs uppercase tracking-[0.12em] text-muted">Election record</dt>
                                    <dd className="mt-1">
                                        <Link
                                            href={`/elections/${election.slug}`}
                                            className="font-semibold text-primary hover:underline"
                                        >
                                            Open full election record
                                        </Link>
                                    </dd>
                                </div>
                            </dl>
                        </div>
                    </aside>
                </div>
            </section>
        </PublicLayout>
    );
}
