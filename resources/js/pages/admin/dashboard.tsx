import { Head, Link, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Badge } from '@/components/ui/Badge';
import {
    Users,
    Store,
    ShoppingCart,
    DollarSign,
    AlertTriangle,
    HelpCircle,
    Flag,
    Calendar,
    Clock,
    FileText,
    Map,
    Building2,
    UserCog,
} from 'lucide-react';
import type { SharedProps } from '@/types';
import { formatCurrency } from '@/lib/utils';

type Stats = {
    total_users: number;
    active_users: number;
    suspended_users: number;
    total_elections: number;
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
    total_polling_units: number;
};

type Props = {
    stats: Stats;
};

const statTone: Record<string, 'primary' | 'success' | 'warning' | 'danger' | 'neutral'> = {
    total_users: 'primary',
    active_users: 'success',
    suspended_users: 'danger',
    total_elections: 'primary',
    upcoming_elections: 'warning',
    archived_elections: 'neutral',
    total_submissions: 'primary',
    pending_submissions: 'warning',
    verified_submissions: 'success',
    rejected_submissions: 'danger',
    total_parties: 'primary',
    total_candidates: 'primary',
    total_audit_logs: 'primary',
};

const numberFormatter = new Intl.NumberFormat('en-NG');

const statCards = [
    { label: 'Total Users', key: 'total_users', icon: Users, tone: statTone.total_users, href: '/admin/users' },
    { label: 'Active Users', key: 'active_users', icon: Users, tone: statTone.active_users, href: '/admin/users' },
    { label: 'Suspended Users', key: 'suspended_users', icon: Users, tone: statTone.suspended_users, href: '/admin/users' },
    { label: 'Total Elections', key: 'total_elections', icon: Calendar, tone: statTone.total_elections, href: '/admin/elections' },
    { label: 'Upcoming Elections', key: 'upcoming_elections', icon: Clock, tone: statTone.upcoming_elections, href: '/admin/elections' },
    { label: 'Archived Elections', key: 'archived_elections', icon: FileText, tone: statTone.archived_elections, href: '/admin/elections' },
    { label: 'Total Submissions', key: 'total_submissions', icon: ShoppingCart, tone: statTone.total_submissions, href: '/admin/submissions' },
    { label: 'Pending Submissions', key: 'pending_submissions', icon: AlertTriangle, tone: statTone.pending_submissions, href: '/admin/submissions' },
    { label: 'Verified Submissions', key: 'verified_submissions', icon: CheckCircle2Icon, tone: statTone.verified_submissions, href: '/admin/submissions' },
    { label: 'Rejected Submissions', key: 'rejected_submissions', icon: AlertTriangle, tone: statTone.rejected_submissions, href: '/admin/submissions' },
    { label: 'Total Parties', key: 'total_parties', icon: Flag, tone: statTone.total_parties, href: '/admin/parties' },
    { label: 'Total Candidates', key: 'total_candidates', icon: UserCog, tone: statTone.total_candidates, href: '/admin/candidates' },
    { label: 'Audit Logs', key: 'total_audit_logs', icon: FileText, tone: statTone.total_audit_logs, href: '/admin/audit-logs' },
];

function CheckCircle2Icon({ className }: { className?: string }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" /></svg>;
}

const attentionItems = [
    { label: 'Pending Submissions', count: 0, href: '/admin/submissions', icon: AlertTriangle },
    { label: 'KYC Reviews', count: 0, href: '/admin/kyc', icon: HelpCircle },
    { label: 'Open Disputes', count: 0, href: '/admin/returns', icon: FileText },
    { label: 'Returns Awaiting Decision', count: 0, href: '/admin/returns', icon: FileText },
    { label: 'Open Tickets', count: 0, href: '/admin/support/tickets', icon: HelpCircle },
    { label: 'Withdrawals Awaiting Processing', count: 0, href: '/admin/payouts', icon: DollarSign },
    { label: 'Vendors Pending Verification', count: 0, href: '/admin/vendors', icon: Store },
    { label: 'Stock at Reorder Point', count: 0, href: '/admin/inventory', icon: BoxesIcon },
];

function BoxesIcon({ className }: { className?: string }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2V6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" /></svg>;
}

const ICONS: Record<string, typeof Users> = {
    users: Users,
    vendors: Store,
    orders: ShoppingCart,
    revenue: DollarSign,
    approvals: AlertTriangle,
    tickets: HelpCircle,
    candidates: UserCog,
};

const FALLBACK_ICON = Users;

export default function AdminDashboard({ stats }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const demoMode = props.demoMode;
    const permissions = auth?.permissions ?? [];
    const isSuperAdmin = auth?.is_super_admin ?? false;

    const can = (permission: string) => isSuperAdmin || permissions.includes(permission);

    const quickActions = [
        can('users.users.manage') && {
            label: 'Enroll Officer',
            description: 'Add a user with full placement',
            icon: Users,
            href: '/admin/enrollment',
        },
        can('users.users.manage') && {
            label: 'Manage Users',
            description: 'Create, edit, suspend users',
            icon: Users,
            href: '/admin/users',
        },
        {
            label: 'Hierarchy',
            description: 'Heads, reports and oversight',
            icon: NetworkIcon,
            href: '/admin/hierarchy',
        },
        can('roles.permissions.manage') && {
            label: 'Roles & Permissions',
            description: 'Configure access control',
            icon: KeyRound,
            href: '/admin/rbac',
        },
        can('parties.parties.view') && {
            label: 'Manage Parties',
            description: 'Political party registration',
            icon: Flag,
            href: '/admin/parties',
        },
        can('elections.elections.view') && {
            label: 'Manage Elections',
            description: 'Election schedule and config',
            icon: Calendar,
            href: '/admin/elections',
        },
        can('audit_logs.audit_logs.view') && {
            label: 'Audit Logs',
            description: 'View all system actions',
            icon: FileText,
            href: '/admin/audit-logs',
        },
        can('submissions.submissions.view') && {
            label: 'Submissions',
            description: 'Review polling-unit reports',
            icon: ShoppingCart,
            href: '/admin/submissions',
        },
        can('situation_room.situation_room.access') && {
            label: 'Situation Room',
            description: 'Review submissions',
            icon: ShieldCheck,
            href: '/situation-room',
        },
        can('submissions.submissions.create') && {
            label: 'Submit Result',
            description: 'Report polling unit figures',
            icon: ShoppingCart,
            href: '/submission/create',
        },
        can('state_summary.state_summary.view') && {
            label: 'States',
            description: 'State summaries & EC8D',
            icon: Map,
            href: '/admin/states',
        },
        can('lga_summary.lga_summary.view') && {
            label: 'LGAs',
            description: 'LGA summaries & EC8C',
            icon: Building2,
            href: '/admin/lgas',
        },
    ].filter(Boolean) as { label: string; description: string; icon: React.ComponentType<{ className?: string }>; href: string }[];

    const statTiles = [
        { label: 'Total Users', value: stats.total_users, icon: Users, tone: 'primary', href: '/admin/users' },
        { label: 'Total Elections', value: stats.total_elections, icon: Calendar, tone: 'primary', href: '/admin/elections' },
        { label: 'Total Submissions', value: stats.total_submissions, icon: ShoppingCart, tone: 'primary', href: '/admin/submissions' },
        { label: 'Pending Submissions', value: stats.pending_submissions, icon: AlertTriangle, tone: 'warning', href: '/admin/submissions' },
        { label: 'Verified Submissions', value: stats.verified_submissions, icon: Users, tone: 'success', href: '/admin/submissions' },
        { label: 'Rejected Submissions', value: stats.rejected_submissions, icon: AlertTriangle, tone: 'danger', href: '/admin/submissions' },
        { label: 'Total Parties', value: stats.total_parties, icon: Flag, tone: 'primary', href: '/admin/parties' },
        { label: 'Total Candidates', value: stats.total_candidates, icon: UserCog, tone: 'primary', href: '/admin/candidates' },
        { label: 'Audit Logs', value: stats.total_audit_logs, icon: FileText, tone: 'primary', href: '/admin/audit-logs' },
    ];

    const adminAccess = (props as any).adminAccess;

    return (
        <AdminLayout title="Dashboard">
            <Head title="Admin Dashboard" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">
                    Administration
                </p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                    Admin Dashboard
                </h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Manage users, parties, elections, candidates, and audit logs. All actions are audited.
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
                    </div>
                )}
            </div>

            <div className="grid gap-4 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6 mb-8">
                {statTiles.map((card) => (
                    <Link
                        key={card.label}
                        href={card.href}
                        className="glass rounded-3xl p-5 flex items-center justify-between hover:shadow-md transition"
                    >
                        <div>
                            <p className="text-sm font-medium text-muted-foreground">{card.label}</p>
                            <p className="mt-1 text-3xl font-semibold tabular-nums">
                                {numberFormatter.format(card.value)}
                            </p>
                        </div>
                        <card.icon className="size-5 shrink-0 text-muted-foreground" />
                        <Badge tone={card.tone} className="mt-3 inline-block">
                            {card.label}
                        </Badge>
                    </Link>
                ))}
            </div>

            {adminAccess && adminAccess.length > 0 && (
                <div className="mb-8 rounded-xl bg-card shadow-sm ring-1 ring-border p-6">
                    <div className="flex items-center justify-between border-b border-border pb-4 mb-4">
                        <div>
                            <h2 className="text-sm font-semibold text-foreground">Admin Access</h2>
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                Turn console access on or off for admin accounts (super admin only)
                            </p>
                        </div>
                        <span className="inline-flex items-center gap-1.5 rounded-full bg-indigo-50 px-2.5 py-1 text-xs font-semibold text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-200">
                            <UserCog className="h-3.5 w-3.5" /> Super admin only
                        </span>
                    </div>
                    <ul className="divide-y divide-border">
                        {adminAccess.map((account: any) => (
                            <li key={account.id} className="flex items-center gap-3 px-0 py-3.5">
                                <span className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-sm font-semibold text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-200">
                                    {account.name.charAt(0).toUpperCase()}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-sm font-medium text-foreground">
                                        {account.name}
                                        {account.is_self && <span className="ml-1.5 text-xs text-muted-foreground">(you)</span>}
                                    </p>
                                    <p className="truncate text-xs text-muted-foreground">{account.email}</p>
                                </div>
                                <div className="hidden flex-wrap gap-1 sm:flex">
                                    {account.roles.slice(0, 3).map((role: string) => (
                                        <span
                                            key={role}
                                            className="rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground"
                                        >
                                            {role.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase())}
                                        </span>
                                    ))}
                                </div>
                                <span
                                    className={`inline-flex w-20 justify-center rounded-full px-2 py-0.5 text-xs font-semibold ${
                                        account.suspended
                                            ? 'bg-red-50 text-red-600 dark:bg-red-900/40 dark:text-red-400'
                                            : 'bg-green-50 text-green-600 dark:bg-green-900/40 dark:text-green-400'
                                    }`}
                                >
                                    {account.suspended ? 'Suspended' : 'Active'}
                                </span>
                                <button
                                    role="switch"
                                    aria-checked={!account.suspended}
                                    aria-label={`Toggle access for ${account.name}`}
                                    disabled={account.is_self}
                                    title={
                                        account.is_self
                                            ? 'You cannot suspend your own account'
                                            : account.suspended
                                                ? 'Turn access on'
                                                : 'Turn access off'
                                    }
                                    onClick={() => {}}
                                    className={`relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors disabled:cursor-not-allowed disabled:opacity-40 ${
                                        !account.suspended ? 'bg-green-500' : 'bg-gray-300 dark:bg-gray-600'
                                    }`}
                                >
                                    <span
                                        className={`inline-block h-4 w-4 transform rounded-full bg-white transition-transform ${
                                            !account.suspended ? 'translate-x-6' : 'translate-x-1'
                                        }`}
                                    />
                                </button>
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            <div className="grid gap-6 lg:grid-cols-3">
                <div className="space-y-6 lg:col-span-2">
                    <div className="rounded-xl bg-card shadow-sm ring-1 ring-border p-6">
                        <h2 className="mb-4 text-lg font-semibold text-foreground">Quick Actions</h2>
                        <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                            {quickActions.map((action) => (
                                <Link
                                    key={action.label}
                                    href={action.href}
                                    className="flex items-center justify-between gap-3 rounded-2xl border border-border bg-card p-4 transition hover:bg-muted/50"
                                >
                                    <div className="min-w-0">
                                        <p className="truncate font-medium text-foreground">{action.label}</p>
                                        <p className="truncate text-xs text-muted-foreground">{action.description}</p>
                                    </div>
                                    <action.icon className="size-5 shrink-0 text-muted-foreground" />
                                </Link>
                            ))}
                        </div>
                    </div>

                    <div className="rounded-xl bg-card shadow-sm ring-1 ring-border p-6">
                        <h2 className="mb-4 text-lg font-semibold text-foreground">System Status</h2>
                        <div className="grid gap-x-8 gap-y-3 sm:grid-cols-2">
                            <div className="flex items-center justify-between">
                                <span className="text-sm text-muted-foreground">System Status</span>
                                <Badge tone="success">Operational</Badge>
                            </div>
                            <div className="flex items-center justify-between">
                                <span className="text-sm text-muted-foreground">Database</span>
                                <Badge tone="success">Connected</Badge>
                            </div>
                            <div className="flex items-center justify-between">
                                <span className="text-sm text-muted-foreground">Demo Mode</span>
                                <Badge tone={demoMode ? 'success' : 'neutral'}>
                                    {demoMode ? 'Enabled' : 'Disabled'}
                                </Badge>
                            </div>
                            <div className="flex items-center justify-between">
                                <span className="text-sm text-muted-foreground">Registration</span>
                                <Badge tone="neutral">Invite only</Badge>
                            </div>
                            <div className="flex items-center justify-between">
                                <span className="text-sm text-muted-foreground">Total States</span>
                                <span className="font-mono text-sm">{numberFormatter.format(stats.total_states)}</span>
                            </div>
                            <div className="flex items-center justify-between">
                                <span className="text-sm text-muted-foreground">Total LGAs</span>
                                <span className="font-mono text-sm">{numberFormatter.format(stats.total_lgas)}</span>
                            </div>
                            <div className="flex items-center justify-between">
                                <span className="text-sm text-muted-foreground">Total Polling Units</span>
                                <span className="font-mono text-sm">{numberFormatter.format(stats.total_polling_units)}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div className="lg:col-span-1">
                    <div className="rounded-xl bg-card shadow-sm ring-1 ring-border p-6">
                        <h2 className="mb-4 text-lg font-semibold text-foreground">Needs Attention</h2>
                        <p className="text-xs text-muted-foreground mb-4">
                            Live work queues for your role
                        </p>
                        <div className="flex items-center gap-3 px-0 py-4">
                            <span className="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-green-50 dark:bg-green-900/30">
                                <svg className="h-5 w-5 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" /></svg>
                            </span>
                            <div>
                                <p className="text-sm font-medium text-foreground">Nothing needs your attention</p>
                                <p className="text-xs text-muted-foreground">
                                    No open work items in your assigned areas right now.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}

function NetworkIcon({ className }: { className?: string }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M13 10V3L4 14h7v7l9-11h-7z" /></svg>;
}

function KeyRound({ className }: { className?: string }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 19V7l7-7 7 7v12a2 2 0 01-2 2H7a2 2 0 01-2-2zM9 19l-7-7 7-7" /></svg>;
}

function ShieldCheck({ className }: { className?: string }) {
    return <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>;
}
