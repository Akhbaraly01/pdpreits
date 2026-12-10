import { Head, Link, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Badge } from '@/components/ui/Badge';
import {
    Users,
    UserCheck,
    ClipboardList,
    CheckCircle2,
    Clock,
    CalendarDays,
    Flag,
    Activity,
    Eye,
} from 'lucide-react';
import type { SharedProps } from '@/types';

type Stats = {
    total_users: number;
    active_users: number;
    total_submissions: number;
    verified_submissions: number;
    pending_submissions: number;
    under_review_submissions: number;
    rejected_submissions: number;
    total_elections: number;
    total_parties: number;
    verification_rate: number;
};

type TrendPoint = { day: string; count: number };
type StatusSlice = { status: string; label: string; count: number };
type TopElection = {
    id: number;
    name: string;
    slug: string;
    type_label: string;
    status_label: string;
    election_date: string | null;
    candidate_count: number;
    reporting_units: number;
    total_units: number;
};
type CoverageState = { code: string; name: string; polling_units: number; registered_voters: number };

type Props = {
    stats: Stats;
    trend: TrendPoint[];
    byStatus: StatusSlice[];
    topElections: TopElection[];
    coverageByState: CoverageState[];
};

const numberFormatter = new Intl.NumberFormat('en-NG');

const statusBarClass: Record<string, string> = {
    verified: 'bg-success',
    pending: 'bg-warning',
    under_review: 'bg-primary',
    rejected: 'bg-danger',
};

export default function AdminAnalytics({ stats, trend, byStatus, topElections, coverageByState }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const permissions = auth?.permissions ?? [];
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const can = (permission: string) => isSuperAdmin || permissions.includes(permission);

    const tiles = [
        { label: 'Total Users', value: stats.total_users, icon: Users, href: '/admin/users', permission: 'users.users.view' },
        { label: 'Active Users', value: stats.active_users, icon: UserCheck, href: '/admin/users', permission: 'users.users.view' },
        { label: 'Total Submissions', value: stats.total_submissions, icon: ClipboardList, href: '/admin/submissions', permission: 'submissions.submissions.view' },
        { label: 'Verified Submissions', value: stats.verified_submissions, icon: CheckCircle2, href: '/admin/submissions', permission: 'submissions.submissions.view' },
        { label: 'Pending Review', value: stats.pending_submissions + stats.under_review_submissions, icon: Clock, href: '/admin/submissions', permission: 'submissions.submissions.view' },
        { label: 'Elections', value: stats.total_elections, icon: CalendarDays, href: '/admin/elections', permission: 'elections.elections.view' },
        { label: 'Parties', value: stats.total_parties, icon: Flag, href: '/admin/parties', permission: 'parties.parties.view' },
    ].filter((tile) => can(tile.permission));

    const maxTrend = Math.max(1, ...trend.map((point) => point.count));
    const maxStatus = Math.max(1, ...byStatus.map((slice) => slice.count));
    const maxCoverage = Math.max(1, ...coverageByState.map((state) => state.registered_voters));

    return (
        <AdminLayout title="Analytics">
            <Head title="Analytics" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Command</p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">Election Analytics</h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Submission flow, verification health and polling-unit coverage — computed live from platform records.
                </p>
            </div>

            {tiles.length > 0 && (
                <div className="mb-6 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4 2xl:grid-cols-5">
                    {tiles.map((card) => (
                        <Link
                            key={card.label}
                            href={card.href}
                            className="glass-card lift-3d group rounded-3xl p-4 sm:p-5"
                        >
                            <div className="relative z-10 flex items-start justify-between gap-2">
                                <div className="min-w-0">
                                    <p className="truncate text-xs font-medium text-muted-foreground sm:text-sm">{card.label}</p>
                                    <p className="mt-1 text-2xl font-semibold tabular-nums sm:text-3xl">{numberFormatter.format(card.value)}</p>
                                </div>
                                <span className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                    <card.icon className="h-5 w-5" />
                                </span>
                            </div>
                        </Link>
                    ))}
                </div>
            )}

            <div className="mb-6 grid gap-6 lg:grid-cols-3">
                <div className="glass-card min-w-0 rounded-3xl p-5 sm:p-6 lg:col-span-2">
                    <div className="relative z-10 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 className="text-lg font-semibold text-foreground">Submission Trend</h2>
                            <p className="text-xs text-muted-foreground">Polling-unit reports received per day — last 14 days</p>
                        </div>
                        <Badge tone="primary" size="sm">
                            <Activity className="mr-1 h-3 w-3" />
                            {numberFormatter.format(trend.reduce((sum, point) => sum + point.count, 0))} in 14 days
                        </Badge>
                    </div>
                    <div className="relative z-10 mt-6 overflow-x-auto">
                        <div className="flex h-44 min-w-[560px] items-end gap-2" role="img" aria-label={`Submission trend, peak ${numberFormatter.format(maxTrend)} reports in one day`}>
                            {trend.map((point) => (
                                <div key={point.day} className="group flex min-w-0 flex-1 flex-col items-center gap-2" title={`${point.day}: ${numberFormatter.format(point.count)} submissions`}>
                                    <span className="text-[10px] font-medium tabular-nums text-muted opacity-0 transition group-hover:opacity-100">
                                        {numberFormatter.format(point.count)}
                                    </span>
                                    <div
                                        className="w-full rounded-t-xl bg-gradient-to-t from-primary/70 to-primary transition-all group-hover:from-primary group-hover:to-accent"
                                        style={{ height: `${Math.max(3, (point.count / maxTrend) * 120)}px` }}
                                    />
                                    <span className="text-[10px] tabular-nums text-muted">
                                        {new Date(`${point.day}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short' })}
                                    </span>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>

                <div className="glass-card rounded-3xl p-5 sm:p-6">
                    <div className="relative z-10">
                        <h2 className="text-lg font-semibold text-foreground">Verification Rate</h2>
                        <p className="text-xs text-muted-foreground">Share of all submissions fully verified</p>
                        <p className="mt-4 text-4xl font-semibold tabular-nums">{stats.verification_rate}%</p>
                        <div className="mt-3 h-3 overflow-hidden rounded-full bg-foreground/10" role="progressbar" aria-valuenow={stats.verification_rate} aria-valuemin={0} aria-valuemax={100}>
                            <div className="h-full rounded-full bg-gradient-to-r from-primary to-success transition-all" style={{ width: `${Math.min(100, stats.verification_rate)}%` }} />
                        </div>
                        <dl className="mt-5 space-y-3 text-sm">
                            <div className="flex items-center justify-between">
                                <dt className="text-muted-foreground">Verified</dt>
                                <dd className="font-mono font-medium">{numberFormatter.format(stats.verified_submissions)}</dd>
                            </div>
                            <div className="flex items-center justify-between">
                                <dt className="text-muted-foreground">Pending / under review</dt>
                                <dd className="font-mono font-medium">{numberFormatter.format(stats.pending_submissions + stats.under_review_submissions)}</dd>
                            </div>
                            <div className="flex items-center justify-between">
                                <dt className="text-muted-foreground">Rejected</dt>
                                <dd className="font-mono font-medium">{numberFormatter.format(stats.rejected_submissions)}</dd>
                            </div>
                        </dl>
                        {can('submissions.submissions.view') && (
                            <Link href="/admin/submissions" className="mt-5 inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline">
                                <Eye className="h-4 w-4" /> Open the review queue
                            </Link>
                        )}
                    </div>
                </div>
            </div>

            <div className="mb-6 grid gap-6 lg:grid-cols-3">
                <div className="glass-card rounded-3xl p-5 sm:p-6">
                    <div className="relative z-10">
                        <h2 className="mb-4 text-lg font-semibold text-foreground">Submissions by Status</h2>
                        <div className="space-y-4">
                            {byStatus.map((slice) => (
                                <div key={slice.status}>
                                    <div className="flex items-center justify-between text-sm">
                                        <span className="text-muted-foreground">{slice.label}</span>
                                        <span className="font-mono font-medium tabular-nums">{numberFormatter.format(slice.count)}</span>
                                    </div>
                                    <div className="mt-1.5 h-2.5 overflow-hidden rounded-full bg-foreground/10">
                                        <div className={`h-full rounded-full transition-all ${statusBarClass[slice.status] ?? 'bg-primary'}`} style={{ width: `${Math.min(100, (slice.count / maxStatus) * 100)}%` }} />
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>

                <div className="glass-card min-w-0 rounded-3xl p-5 sm:p-6 lg:col-span-2">
                    <h2 className="relative z-10 mb-4 text-lg font-semibold text-foreground">Latest Elections — Reporting Progress</h2>
                    {topElections.length > 0 ? (
                        <ul className="relative z-10 space-y-4">
                            {topElections.map((election) => {
                                const percent = election.total_units > 0 ? Math.round((election.reporting_units / election.total_units) * 100) : 0;
                                return (
                                    <li key={election.id}>
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <Link href={`/elections/${election.slug}`} className="min-w-0 truncate text-sm font-medium text-foreground hover:text-primary">
                                                {election.name}
                                            </Link>
                                            <span className="text-xs tabular-nums text-muted-foreground">
                                                {numberFormatter.format(election.reporting_units)} / {numberFormatter.format(election.total_units)} units · {percent}%
                                            </span>
                                        </div>
                                        <div className="mt-1.5 h-2.5 overflow-hidden rounded-full bg-foreground/10">
                                            <div className="h-full rounded-full bg-gradient-to-r from-primary to-accent transition-all" style={{ width: `${Math.min(100, percent)}%` }} />
                                        </div>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {election.type_label} · {election.status_label} · {election.election_date ?? 'Date TBC'} · {numberFormatter.format(election.candidate_count)} candidates
                                        </p>
                                    </li>
                                );
                            })}
                        </ul>
                    ) : (
                        <p className="relative z-10 text-sm text-muted-foreground">No elections recorded yet.</p>
                    )}
                </div>
            </div>

            <div className="glass-card rounded-3xl p-5 sm:p-6">
                <h2 className="relative z-10 text-lg font-semibold text-foreground">Largest States by Registered Voters</h2>
                <p className="relative z-10 mt-1 text-xs text-muted-foreground">2023 register baseline currently synced per polling unit.</p>
                <div className="relative z-10 mt-5 space-y-4">
                    {coverageByState.map((state) => (
                        <div key={state.code}>
                            <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                                <span className="font-medium text-foreground">
                                    <Link href={`/states/${state.code}`} className="hover:text-primary">{state.name}</Link>
                                    <span className="ml-2 font-mono text-xs text-muted-foreground">{state.code}</span>
                                </span>
                                <span className="tabular-nums text-muted-foreground">
                                    {numberFormatter.format(state.registered_voters)} voters · {numberFormatter.format(state.polling_units)} PUs
                                </span>
                            </div>
                            <div className="mt-1.5 h-2.5 overflow-hidden rounded-full bg-foreground/10">
                                <div className="h-full rounded-full bg-gradient-to-r from-primary to-accent transition-all" style={{ width: `${Math.min(100, (state.registered_voters / maxCoverage) * 100)}%` }} />
                            </div>
                        </div>
                    ))}
                    {coverageByState.length === 0 && <p className="text-sm text-muted-foreground">No state coverage recorded yet.</p>}
                </div>
            </div>
        </AdminLayout>
    );
}
