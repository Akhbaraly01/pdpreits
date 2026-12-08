import { Head, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Badge } from '@/components/ui/Badge';
import {
    Users,
    ShieldCheck,
    BarChart3,
    FileText,
    Clock,
    Building2,
} from 'lucide-react';
import type { SharedProps } from '@/types';

type Props = {
    stats: {
        total_users: number;
        active_users: number;
        total_submissions: number;
        verified_submissions: number;
        pending_submissions: number;
        total_elections: number;
        total_parties: number;
    };
};

export default function AdminAnalytics({ stats }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const permissions = auth?.permissions ?? [];
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const can = (permission: string) => isSuperAdmin || permissions.includes(permission);

    const statCards = [
        { label: 'Total Users', value: stats.total_users, icon: Users, tone: 'primary' },
        { label: 'Active Users', value: stats.active_users, icon: Users, tone: 'success' },
        { label: 'Total Submissions', value: stats.total_submissions, icon: ShieldCheck, tone: 'primary' },
        { label: 'Verified Submissions', value: stats.verified_submissions, icon: ShieldCheck, tone: 'success' },
        { label: 'Pending Submissions', value: stats.pending_submissions, icon: Clock, tone: 'warning' },
        { label: 'Total Elections', value: stats.total_elections, icon: Building2, tone: 'primary' },
        { label: 'Total Parties', value: stats.total_parties, icon: Users, tone: 'primary' },
    ];

    return (
        <AdminLayout title="Analytics">
            <Head title="Analytics" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">
                    Command
                </p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                    Analytics
                </h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    View system-wide analytics and metrics for the election management system.
                </p>
            </div>

            <div className="grid gap-4 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6 mb-8">
                {statCards.map((card) => (
                    <div key={card.label} className="rounded-xl p-6 bg-card border border-border shadow-sm ring-1 ring-transparent">
                        <div className="flex items-center justify-between">
                            <div>
                                <p className="text-sm font-medium text-muted-foreground">{card.label}</p>
                                <p className="mt-1 text-3xl font-semibold tabular-nums">
                                    {card.value.toLocaleString()}
                                </p>
                            </div>
                            <card.icon className="size-5 shrink-0 text-muted-foreground" />
                        </div>
                        <Badge tone={card.tone} className="mt-3 inline-block">
                            {card.label}
                        </Badge>
                    </div>
                ))}
            </div>

            <div className="rounded-xl border border-border bg-card shadow-sm ring-1 ring-transparent p-8">
                <h3 className="text-sm font-semibold text-foreground mb-4">Charts & Reports</h3>
                <p className="text-sm text-muted-foreground">
                    Analytics charts and reports are coming soon. This area will include
                    submission trends, geographic coverage, and verification rates.
                </p>
            </div>
        </AdminLayout>
    );
}
