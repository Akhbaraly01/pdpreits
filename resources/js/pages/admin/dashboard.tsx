import { Head, Link, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import AdminLayout from '@/layouts/AdminLayout';
import { api, errorMessage } from '@/lib/api';
import { Badge } from '@/components/ui/Badge';
import {
    Users,
    UserCheck,
    UserX,
    CalendarDays,
    Clock,
    Archive,
    ClipboardList,
    AlertTriangle,
    CheckCircle2,
    XCircle,
    Flag,
    UserCog,
    FileText,
    Map,
    Building2,
    Vote,
    Activity,
    KeyRound,
    ShieldCheck,
    ArrowRight,
    Eye,
    Search,
} from 'lucide-react';
import type { SharedProps } from '@/types';

type Stats = {
    total_users: number;
    total_agents: number;
    active_users: number;
    suspended_users: number;
    total_elections: number;
    active_elections: number;
    upcoming_elections: number;
    archived_elections: number;
    total_submissions: number;
    pending_submissions: number;
    verified_submissions: number;
    rejected_submissions: number;
    total_parties: number;
    total_candidates: number;
    total_audit_logs: number;
    total_states: number;
    total_lgas: number;
    total_wards: number;
    total_polling_units: number;
    registered_voters: number;
};

type Attention = {
    pending_submissions: number;
    under_review_submissions: number;
    open_discrepancies: number;
    flagged_results: number;
    suspended_users: number;
    expired_role_grants: number;
    expiring_role_grants_7d: number;
};

type Coverage = {
    total_units: number;
    reporting_units: number;
    coverage_percent: number;
    registered_voters: number;
};

type RecentSubmission = {
    id: number;
    reference: string;
    status: string;
    status_label: string;
    is_demo: boolean;
    reported_at: string | null;
    election: { id: number; name: string; slug: string } | null;
    polling_unit: { id: number; code: string; name: string } | null;
};

type RecentAuditLog = {
    id: number;
    action: string;
    actor: { id: number; name: string; email: string } | null;
    created_at: string | null;
};

type ExpiringGrant = {
    id: number;
    name: string;
    email: string;
    role_label: string | null;
    role_expires_at: string | null;
    expired: boolean;
};

type AdminAccessEntry = {
    id: number;
    name: string;
    email: string;
    role: string | null;
    role_label: string | null;
    status: string;
    status_label: string;
    suspended: boolean;
    enabled: boolean;
    is_self: boolean;
};

type Props = {
    stats: Stats;
    attention: Attention;
    coverage: Coverage;
    recentSubmissions: RecentSubmission[];
    recentAuditLogs: RecentAuditLog[];
    expiringGrants: ExpiringGrant[];
    adminAccess: AdminAccessEntry[];
};

const numberFormatter = new Intl.NumberFormat('en-NG');

const formatDateTime = (value: string | null): string =>
    value
        ? new Date(value).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' })
        : '—';

const initialsFor = (name: string): string =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('') || '?';

const statusTone = (status: string): 'success' | 'warning' | 'danger' | 'primary' | 'neutral' => {
    switch (status) {
        case 'verified':
            return 'success';
        case 'pending':
            return 'warning';
        case 'rejected':
            return 'danger';
        case 'under_review':
            return 'primary';
        default:
            return 'neutral';
    }
};

export default function AdminDashboard({
    stats,
    attention,
    coverage,
    recentSubmissions,
    recentAuditLogs,
    expiringGrants,
    adminAccess,
}: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const demoMode = props.demoMode;
    const flash = props.flash;
    const permissions = auth?.permissions ?? [];
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const can = (permission: string) => isSuperAdmin || permissions.includes(permission);
    const [accessEntries, setAccessEntries] = useState<AdminAccessEntry[]>(adminAccess);
    const [accessQuery, setAccessQuery] = useState('');
    const [accessBusyId, setAccessBusyId] = useState<number | null>(null);
    const [accessMessage, setAccessMessage] = useState<{ kind: 'success' | 'error'; text: string } | null>(null);

    const filteredAccessEntries = useMemo(() => {
        const query = accessQuery.trim().toLowerCase();
        if (!query) return accessEntries;
        return accessEntries.filter((entry) =>
            `${entry.name} ${entry.email} ${entry.role_label ?? ''} ${entry.role ?? ''} ${entry.status_label}`
                .toLowerCase()
                .includes(query),
        );
    }, [accessEntries, accessQuery]);

    const toggleAdminAccess = async (entry: AdminAccessEntry) => {
        if (accessBusyId !== null || entry.is_self || entry.role === 'super_admin') return;
        setAccessBusyId(entry.id);
        setAccessMessage(null);
        try {
            const response = await api.post<{ message: string; status: string }>(
                `/api/admin/users/${entry.id}/toggle-access`,
            );
            setAccessEntries((current) =>
                current.map((item) =>
                    item.id === entry.id
                        ? {
                              ...item,
                              status: response.status,
                              status_label: response.status === 'suspended' ? 'Suspended' : 'Active',
                              suspended: response.status === 'suspended',
                              enabled: response.status === 'active',
                          }
                        : item,
                ),
            );
            setAccessMessage({ kind: 'success', text: response.message });
        } catch (e) {
            setAccessMessage({ kind: 'error', text: errorMessage(e, 'Failed to update access') });
        } finally {
            setAccessBusyId(null);
        }
    };

    const primaryTiles = [
        { label: 'Total Users', value: stats.total_users, icon: Users, href: '/admin/users', permission: 'users.users.view' },
        { label: 'Total Agents', value: stats.total_agents, icon: UserCheck, href: '/admin/users', permission: 'users.users.view' },
        { label: 'Polling Units', value: stats.total_polling_units, icon: Map, href: '/admin/states', permission: 'state_summary.state_summary.view' },
        { label: 'Pending Submissions', value: attention.pending_submissions, icon: AlertTriangle, href: '/admin/submissions', permission: 'submissions.submissions.view' },
        { label: 'Discrepancies / Flags', value: attention.open_discrepancies + attention.flagged_results, icon: Flag, href: '/discrepancies', permission: 'discrepancies.discrepancies.view' },
        { label: 'Active Elections', value: stats.active_elections, icon: CalendarDays, href: '/admin/elections', permission: 'elections.elections.view' },
    ].filter((tile) => can(tile.permission));

    const tiles = [
        { label: 'Active Users', value: stats.active_users, icon: UserCheck, href: '/admin/users', permission: 'users.users.view' },
        { label: 'Suspended Users', value: stats.suspended_users, icon: UserX, href: '/admin/users', permission: 'users.users.view' },
        { label: 'Elections', value: stats.total_elections, icon: CalendarDays, href: '/admin/elections', permission: 'elections.elections.view' },
        { label: 'Upcoming', value: stats.upcoming_elections, icon: Clock, href: '/admin/elections', permission: 'elections.elections.view' },
        { label: 'Archived', value: stats.archived_elections, icon: Archive, href: '/admin/elections', permission: 'elections.elections.view' },
        { label: 'Verified Submissions', value: stats.verified_submissions, icon: CheckCircle2, href: '/admin/submissions', permission: 'submissions.submissions.view' },
        { label: 'Rejected Submissions', value: stats.rejected_submissions, icon: XCircle, href: '/admin/submissions', permission: 'submissions.submissions.view' },
        { label: 'Registered Voters', value: stats.registered_voters, icon: Vote, href: '/admin/states', permission: 'state_summary.state_summary.view' },
        { label: 'Wards', value: stats.total_wards, icon: Building2, href: '/admin/lgas', permission: 'lga_summary.lga_summary.view' },
        { label: 'Parties', value: stats.total_parties, icon: Flag, href: '/admin/parties', permission: 'parties.parties.view' },
        { label: 'Candidates', value: stats.total_candidates, icon: UserCog, href: '/admin/candidates', permission: 'candidates.candidates.view' },
        { label: 'Audit Logs', value: stats.total_audit_logs, icon: FileText, href: '/admin/audit-logs', permission: 'audit_logs.audit_logs.view' },
    ].filter((tile) => can(tile.permission));

    const attentionItems = [
        { label: 'Pending submissions', count: attention.pending_submissions, href: '/admin/submissions', permission: 'submissions.submissions.view' },
        { label: 'Under-review submissions', count: attention.under_review_submissions, href: '/admin/submissions', permission: 'submissions.submissions.view' },
        { label: 'Open discrepancies', count: attention.open_discrepancies, href: '/discrepancies', permission: 'discrepancies.discrepancies.view' },
        { label: 'Flagged polling-unit results', count: attention.flagged_results, href: '/admin/submissions', permission: 'submissions.submissions.view' },
        { label: 'Suspended users', count: attention.suspended_users, href: '/admin/users', permission: 'users.users.view' },
        { label: 'Expired role grants', count: attention.expired_role_grants, href: '/admin/rbac', permission: 'roles.permissions.manage' },
        { label: 'Role grants expiring in 7 days', count: attention.expiring_role_grants_7d, href: '/admin/rbac', permission: 'roles.permissions.manage' },
    ].filter((item) => can(item.permission));

    const quickActions = [
        { label: 'Review Submissions', description: 'Verify polling-unit reports', icon: ClipboardList, href: '/admin/submissions', permission: 'submissions.submissions.view' },
        { label: 'Situation Room', description: 'Live operations queue', icon: ShieldCheck, href: '/situation-room', permission: 'situation_room.situation_room.access' },
        { label: 'Enroll Officer', description: 'Place a user in the hierarchy', icon: Users, href: '/admin/enrollment', permission: 'users.users.manage' },
        { label: 'Manage Users', description: 'Create, edit, suspend, reset passwords', icon: UserCog, href: '/admin/users', permission: 'users.users.view' },
        { label: 'Roles & Permissions', description: 'Temporary grants and expiry', icon: KeyRound, href: '/admin/rbac', permission: 'roles.permissions.manage' },
        { label: 'Hierarchy', description: 'Heads, reports and oversight', icon: Activity, href: '/admin/hierarchy', permission: 'users.users.view' },
        { label: 'Elections', description: 'Schedule and configuration', icon: CalendarDays, href: '/admin/elections', permission: 'elections.elections.view' },
        { label: 'Candidates', description: 'Candidate register', icon: UserCog, href: '/admin/candidates', permission: 'candidates.candidates.view' },
        { label: 'Parties', description: 'Party registration', icon: Flag, href: '/admin/parties', permission: 'parties.parties.view' },
        { label: 'States & EC8D', description: 'State collation forms', icon: Map, href: '/admin/states', permission: 'state_summary.state_summary.view' },
        { label: 'LGAs & EC8C', description: 'LGA collation forms', icon: Building2, href: '/admin/lgas', permission: 'lga_summary.lga_summary.view' },
        { label: 'Audit Logs', description: 'Every admin action, recorded', icon: FileText, href: '/admin/audit-logs', permission: 'audit_logs.audit_logs.view' },
    ].filter((action) => can(action.permission));

    return (
        <AdminLayout title="Dashboard">
            <Head title="Admin Dashboard" />

            {flash?.success && (
                <div className="mb-4 rounded-xl border border-success/30 bg-success/10 px-4 py-3 text-sm text-success">
                    {flash.success}
                </div>
            )}
            {flash?.error && (
                <div className="mb-4 rounded-xl border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger">
                    {flash.error}
                </div>
            )}

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Administration</p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">Election Operations Dashboard</h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Users, elections, submissions, geography and audit activity in one place. Scoped to your role and area.
                </p>
                {auth?.scope && (
                    <div className="mt-3 flex flex-wrap items-center gap-2">
                        <span className="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-3 py-1 text-xs font-semibold text-foreground">
                            <Map className="h-3.5 w-3.5 text-primary" />
                            {auth.scope.label}
                        </span>
                        <Badge tone={auth.scope.is_national ? 'primary' : 'neutral'} size="sm">
                            {auth.scope.is_national ? 'National scope' : `${auth.role_label} scope`}
                        </Badge>
                        {demoMode && <Badge tone="warning" size="sm">Demo data visible</Badge>}
                    </div>
                )}
            </div>

            {primaryTiles.length > 0 && (
                <div className="mb-6 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3 xl:grid-cols-6">
                    {primaryTiles.map((card) => (
                        <Link
                            key={card.label}
                            href={card.href}
                            className="glass-card lift-3d group rounded-3xl p-4 sm:p-5"
                        >
                            <div className="flex items-start justify-between gap-2">
                                <div className="min-w-0">
                                    <p className="truncate text-xs font-medium text-muted-foreground sm:text-sm">{card.label}</p>
                                    <p className="mt-1 text-2xl font-semibold tabular-nums sm:text-3xl">
                                        {numberFormatter.format(card.value)}
                                    </p>
                                </div>
                                <span className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                    <card.icon className="h-5 w-5" />
                                </span>
                            </div>
                            <span className="mt-2 inline-flex items-center gap-1 text-xs font-medium text-primary opacity-0 transition group-hover:opacity-100">
                                Open <ArrowRight className="h-3 w-3" />
                            </span>
                        </Link>
                    ))}
                </div>
            )}

            {isSuperAdmin && (
                <section className="glass-card mb-6 rounded-3xl p-5 sm:p-6" aria-labelledby="admin-access-heading">
                    <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 id="admin-access-heading" className="flex items-center gap-2 text-lg font-semibold text-foreground">
                                <ShieldCheck className="h-5 w-5 text-primary" />
                                Admin &amp; Role Access
                            </h2>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Super admins can enable or suspend console access instantly. Your own and super-admin accounts cannot be toggled here.
                            </p>
                        </div>
                        <label className="relative block w-full sm:w-72">
                            <span className="sr-only">Filter admin access</span>
                            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                            <input
                                value={accessQuery}
                                onChange={(event) => setAccessQuery(event.target.value)}
                                placeholder="Filter by name, email or role…"
                                className="h-11 w-full rounded-full border border-border bg-input/80 pl-10 pr-4 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25"
                            />
                        </label>
                    </div>

                    {accessMessage && (
                        <div
                            className={`mb-4 rounded-2xl border px-4 py-3 text-sm font-medium ${
                                accessMessage.kind === 'success'
                                    ? 'border-success/30 bg-success/10 text-success'
                                    : 'border-danger/30 bg-danger/10 text-danger'
                            }`}
                            role="status"
                        >
                            {accessMessage.text}
                        </div>
                    )}

                    <div className="max-h-96 space-y-2 overflow-y-auto pr-1">
                        {filteredAccessEntries.length === 0 ? (
                            <p className="rounded-2xl border border-border bg-muted/30 px-4 py-6 text-center text-sm text-muted-foreground">
                                No admin accounts match this filter.
                            </p>
                        ) : (
                            filteredAccessEntries.map((entry) => {
                                const restricted = entry.is_self || entry.role === 'super_admin';
                                const busy = accessBusyId === entry.id;
                                return (
                                    <div key={entry.id} className="glass-card flex flex-col gap-3 rounded-2xl px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                                        <div className="flex min-w-0 items-center gap-3">
                                            <span className="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-primary/15 text-sm font-bold text-primary" aria-hidden="true">
                                                {initialsFor(entry.name)}
                                            </span>
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-semibold text-foreground">
                                                    {entry.name}
                                                    {entry.is_self && <span className="ml-2 text-xs font-medium text-muted-foreground">(you)</span>}
                                                </p>
                                                <p className="truncate text-xs text-muted-foreground">{entry.email}</p>
                                            </div>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2 sm:justify-end">
                                            <Badge tone={entry.role === 'super_admin' ? 'danger' : 'primary'} size="sm">
                                                {entry.role_label ?? entry.role ?? 'Role'}
                                            </Badge>
                                            <Badge tone={entry.enabled ? 'success' : 'danger'} size="sm">
                                                {entry.enabled ? 'Active' : 'Disabled'}
                                            </Badge>
                                            <button
                                                type="button"
                                                role="switch"
                                                aria-checked={entry.enabled}
                                                aria-label={`${entry.enabled ? 'Disable' : 'Enable'} access for ${entry.name}`}
                                                disabled={restricted || busy}
                                                onClick={() => void toggleAdminAccess(entry)}
                                                title={restricted ? 'Super-admin access is protected here' : entry.enabled ? 'Disable access' : 'Enable access'}
                                                className={`relative h-7 w-12 shrink-0 rounded-full transition after:absolute after:-inset-y-2 after:inset-x-0 after:content-[''] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-50 ${
                                                    entry.enabled ? 'bg-primary' : 'bg-muted'
                                                }`}
                                            >
                                                <span
                                                    className={`absolute top-1 h-5 w-5 rounded-full bg-white shadow transition-all ${
                                                        entry.enabled ? 'left-6' : 'left-1'
                                                    } ${busy ? 'animate-pulse' : ''}`}
                                                />
                                            </button>
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </div>
                </section>
            )}

            {tiles.length > 0 && (
                <div className="mb-6 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4 2xl:grid-cols-5">
                    {tiles.map((card) => (
                        <Link
                            key={card.label}
                            href={card.href}
                            className="glass-card lift-3d group rounded-3xl p-4 sm:p-5"
                        >
                            <div className="flex items-start justify-between gap-2">
                                <div className="min-w-0">
                                    <p className="truncate text-xs font-medium text-muted-foreground sm:text-sm">{card.label}</p>
                                    <p className="mt-1 text-2xl font-semibold tabular-nums sm:text-3xl">
                                        {numberFormatter.format(card.value)}
                                    </p>
                                </div>
                                <span className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                    <card.icon className="h-5 w-5" />
                                </span>
                            </div>
                            <span className="mt-2 inline-flex items-center gap-1 text-xs font-medium text-primary opacity-0 transition group-hover:opacity-100">
                                Open <ArrowRight className="h-3 w-3" />
                            </span>
                        </Link>
                    ))}
                </div>
            )}

            <div className="mb-6 grid gap-6 lg:grid-cols-3">
                <div className="glass-card rounded-3xl p-5 sm:p-6">
                    <h2 className="mb-1 text-lg font-semibold text-foreground">Needs Attention</h2>
                    <p className="mb-4 text-xs text-muted-foreground">Live election work queues for your permissions.</p>
                    {attentionItems.some((item) => item.count > 0) ? (
                        <ul className="divide-y divide-border">
                            {attentionItems.map((item) => (
                                <li key={item.label}>
                                    <Link href={item.href} className="flex items-center justify-between gap-3 py-3 hover:text-primary">
                                        <span className="flex items-center gap-2 text-sm text-foreground">
                                            <AlertTriangle className={`h-4 w-4 ${item.count > 0 ? 'text-warning' : 'text-muted-foreground'}`} />
                                            {item.label}
                                        </span>
                                        <Badge tone={item.count > 0 ? 'warning' : 'neutral'} size="sm">
                                            {numberFormatter.format(item.count)}
                                        </Badge>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <div className="flex items-center gap-3 py-4">
                            <span className="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-success/10">
                                <CheckCircle2 className="h-5 w-5 text-success" />
                            </span>
                            <div>
                                <p className="text-sm font-medium text-foreground">Nothing needs your attention</p>
                                <p className="text-xs text-muted-foreground">No open election work items in your assigned areas right now.</p>
                            </div>
                        </div>
                    )}
                </div>

                <div className="glass-card rounded-3xl p-5 sm:p-6">
                    <h2 className="mb-1 text-lg font-semibold text-foreground">Reporting Coverage</h2>
                    <p className="mb-4 text-xs text-muted-foreground">
                        {numberFormatter.format(coverage.reporting_units)} of {numberFormatter.format(coverage.total_units)} polling units reporting ({coverage.coverage_percent}%)
                    </p>
                    <div className="h-3 overflow-hidden rounded-full bg-muted" role="progressbar" aria-valuenow={coverage.coverage_percent} aria-valuemin={0} aria-valuemax={100}>
                        <div className="h-full rounded-full bg-primary transition-all" style={{ width: `${Math.min(100, coverage.coverage_percent)}%` }} />
                    </div>
                    <dl className="mt-5 space-y-3 text-sm">
                        <div className="flex items-center justify-between">
                            <dt className="text-muted-foreground">Registered voters</dt>
                            <dd className="font-mono font-medium">{numberFormatter.format(coverage.registered_voters)}</dd>
                        </div>
                        <div className="flex items-center justify-between">
                            <dt className="text-muted-foreground">States / LGAs</dt>
                            <dd className="font-mono font-medium">{numberFormatter.format(stats.total_states)} / {numberFormatter.format(stats.total_lgas)}</dd>
                        </div>
                        <div className="flex items-center justify-between">
                            <dt className="text-muted-foreground">Wards</dt>
                            <dd className="font-mono font-medium">{numberFormatter.format(stats.total_wards)}</dd>
                        </div>
                        <div className="flex items-center justify-between">
                            <dt className="text-muted-foreground">Demo mode</dt>
                            <dd><Badge tone={demoMode ? 'warning' : 'neutral'} size="sm">{demoMode ? 'Enabled' : 'Disabled'}</Badge></dd>
                        </div>
                    </dl>
                </div>

                <div className="glass-card rounded-3xl p-5 sm:p-6">
                    <h2 className="mb-1 text-lg font-semibold text-foreground">Role Grants Expiring</h2>
                    <p className="mb-4 text-xs text-muted-foreground">Temporary role access that has expired or ends soon.</p>
                    {expiringGrants.length > 0 ? (
                        <ul className="space-y-3">
                            {expiringGrants.map((grant) => (
                                <li key={grant.id} className="flex items-center justify-between gap-3">
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-medium text-foreground">{grant.name}</p>
                                        <p className="truncate text-xs text-muted-foreground">
                                            {grant.role_label} · until {formatDateTime(grant.role_expires_at)}
                                        </p>
                                    </div>
                                    <Badge tone={grant.expired ? 'danger' : 'warning'} size="sm">
                                        {grant.expired ? 'Expired' : 'Expiring'}
                                    </Badge>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="py-4 text-sm text-muted-foreground">No temporary role grants are recorded.</p>
                    )}
                    {can('roles.permissions.manage') && (
                        <Link href="/admin/rbac" className="mt-4 inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline">
                            Manage in Roles &amp; Permissions <ArrowRight className="h-3.5 w-3.5" />
                        </Link>
                    )}
                </div>
            </div>

            <div className="mb-6 grid gap-6 lg:grid-cols-3">
                <div className="glass-card min-w-0 rounded-3xl p-5 sm:p-6 lg:col-span-2">
                    <div className="mb-4 flex items-center justify-between gap-3">
                        <h2 className="text-lg font-semibold text-foreground">Recent Submissions</h2>
                        {can('submissions.submissions.view') && (
                            <Link href="/admin/submissions" className="inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline">
                                <Eye className="h-4 w-4" /> View queue
                            </Link>
                        )}
                    </div>
                    {recentSubmissions.length > 0 ? (
                        <div className="max-w-full overflow-x-auto">
                            <table className="w-full min-w-[640px] text-sm">
                                <thead className="text-left text-muted-foreground">
                                    <tr>
                                        <th className="py-2 pr-3 font-medium">Reference</th>
                                        <th className="py-2 pr-3 font-medium">Election</th>
                                        <th className="py-2 pr-3 font-medium">Polling Unit</th>
                                        <th className="py-2 pr-3 font-medium">Status</th>
                                        <th className="py-2 font-medium">Reported</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {recentSubmissions.map((submission) => (
                                        <tr key={submission.id} className="hover:bg-muted/40">
                                            <td className="py-2.5 pr-3">
                                                <span className="font-medium text-foreground">{submission.reference}</span>
                                                {submission.is_demo && <Badge tone="warning" size="sm" className="ml-2">Demo</Badge>}
                                            </td>
                                            <td className="max-w-[220px] truncate py-2.5 pr-3 text-muted-foreground">{submission.election?.name ?? '—'}</td>
                                            <td className="py-2.5 pr-3 text-muted-foreground">
                                                {submission.polling_unit ? `${submission.polling_unit.code} · ${submission.polling_unit.name}` : '—'}
                                            </td>
                                            <td className="py-2.5 pr-3">
                                                <Badge tone={statusTone(submission.status)} size="sm">{submission.status_label}</Badge>
                                            </td>
                                            <td className="whitespace-nowrap py-2.5 text-muted-foreground">{formatDateTime(submission.reported_at)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : (
                        <p className="py-6 text-sm text-muted-foreground">No submissions in your scope yet.</p>
                    )}
                </div>

                <div className="glass-card rounded-3xl p-5 sm:p-6">
                    <div className="mb-4 flex items-center justify-between gap-3">
                        <h2 className="text-lg font-semibold text-foreground">Recent Activity</h2>
                        {can('audit_logs.audit_logs.view') && (
                            <Link href="/admin/audit-logs" className="inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline">
                                <Eye className="h-4 w-4" /> Audit log
                            </Link>
                        )}
                    </div>
                    {recentAuditLogs.length > 0 ? (
                        <ul className="space-y-3">
                            {recentAuditLogs.map((log) => (
                                <li key={log.id} className="min-w-0">
                                    <p className="truncate text-sm font-medium text-foreground">{log.action}</p>
                                    <p className="truncate text-xs text-muted-foreground">
                                        {log.actor ? `${log.actor.name} · ` : ''}{formatDateTime(log.created_at)}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="py-6 text-sm text-muted-foreground">No audit activity recorded yet.</p>
                    )}
                </div>
            </div>

            {quickActions.length > 0 && (
                <div className="glass-card rounded-3xl p-5 sm:p-6">
                    <h2 className="mb-4 text-lg font-semibold text-foreground">Quick Actions</h2>
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {quickActions.map((action) => (
                            <Link
                                key={action.label}
                                href={action.href}
                                className="glass-card lift-3d group flex items-center justify-between gap-3 rounded-3xl p-4"
                            >
                                <div className="min-w-0">
                                    <p className="truncate font-medium text-foreground">{action.label}</p>
                                    <p className="truncate text-xs text-muted-foreground">{action.description}</p>
                                </div>
                                <action.icon className="size-5 shrink-0 text-muted-foreground transition group-hover:text-primary" />
                            </Link>
                        ))}
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
