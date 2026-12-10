import { Head, Link, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Badge } from '@/components/ui/Badge';
import {
    Users,
    Search,
    Plus,
    ShoppingCart,
    FileText,
    Edit2,
    AlertTriangle,
    CheckCircle2,
    Shield,
    MapPin,
} from 'lucide-react';
import type { SharedProps } from '@/types';

type SubmissionRow = {
    id: number;
    reference: string;
    status: string;
    status_label: string;
    election: { id: number; name: string } | null;
    polling_unit: { id: number; name: string; code: string } | null;
    ward: { id: number; name: string } | null;
    lga: { id: number; name: string } | null;
    state: { id: number; name: string } | null;
    submitter: { id: number; name: string } | null;
    registered_voters: number | null;
    accredited_voters: number | null;
    total_valid_votes: number | null;
    rejected_votes: number | null;
    evidence_count: number;
    results: { party: string | null; party_name: string | null; votes: number }[];
    created_at: string;
};

type Props = {
    submissions: {
        data: SubmissionRow[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
    elections: { id: number; name: string }[];
    statuses: { value: string; label: string }[];
    filters: { status: string; search: string; election_id: string };
};

const STATUS_BADGES: Record<string, string> = {
    pending: 'warning',
    under_review: 'blue',
    verified: 'success',
    rejected: 'danger',
};

export default function AdminSubmissions({ submissions, elections, statuses, filters }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const permissions = auth?.permissions ?? [];
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const can = (permission: string) => isSuperAdmin || permissions.includes(permission);

    return (
        <AdminLayout title="Submissions">
            <Head title="Submissions" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">
                    Operations
                </p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                    Submissions
                </h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Review and manage polling unit result submissions across all elections.
                </p>
            </div>

            <div className="flex flex-col lg:flex-row gap-4 mb-6 items-end">
                <div className="relative w-full lg:w-auto max-w-md">
                    <Search className="absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" />
                    <Input
                        placeholder="Search by reference, polling unit, or submitter"
                        className="pl-9"
                        value={filters.search}
                        onChange={(e) => {}}
                    />
                </div>
                <div className="relative w-full lg:w-auto max-w-md">
                    <AlertTriangle className="absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" />
                    <select
                        className="h-11 w-full rounded-xl border border-border bg-input px-9 pr-3.5 text-sm text-foreground shadow-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/25"
                        value={filters.status}
                        onChange={(e) => {}}
                    >
                        <option value="">All statuses</option>
                        {statuses.map((s) => (
                            <option key={s.value} value={s.value}>
                                {s.label}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="relative w-full lg:w-auto max-w-md">
                    <MapPin className="absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" />
                    <select
                        className="h-11 w-full rounded-xl border border-border bg-input px-9 pr-3.5 text-sm text-foreground shadow-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/25"
                        value={filters.election_id}
                        onChange={(e) => {}}
                    >
                        <option value="">All elections</option>
                        {elections.map((el) => (
                            <option key={el.id} value={el.id}>
                                {el.name}
                            </option>
                        ))}
                    </select>
                </div>
            </div>

            <div className="rounded-xl border border-border bg-card shadow-sm ring-1 ring-transparent overflow-hidden">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[820px] text-sm">
                        <thead className="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 text-left">Reference</th>
                                <th className="px-4 py-3 text-left">Election</th>
                                <th className="px-4 py-3 text-left">Polling Unit</th>
                                <th className="px-4 py-3 text-left">Submitter</th>
                                <th className="px-4 py-3 text-left">Status</th>
                                <th className="px-4 py-3 text-left">Valid Votes</th>
                                <th className="px-4 py-3 text-left">Evidence</th>
                                <th className="px-4 py-3 text-left">Date</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {submissions.data.map((s) => (
                                <tr key={s.id} className="hover:bg-muted/30">
                                    <td className="px-4 py-3">
                                        <span className="text-xs font-mono text-foreground">{s.reference}</span>
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {s.election?.name || '—'}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {s.polling_unit ? `${s.polling_unit.name} (${s.polling_unit.code})` : '—'}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {s.submitter?.name || '—'}
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge
                                            tone={STATUS_BADGES[s.status] ?? 'neutral'}
                                            size="sm"
                                        >
                                            {s.status_label}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground tabular-nums">
                                        {s.total_valid_votes?.toLocaleString() || '—'}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {s.evidence_count}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {new Date(s.created_at).toLocaleDateString()}
                                    </td>
                                </tr>
                            ))}
                            {submissions.data.length === 0 && (
                                <tr>
                                    <td colSpan={8} className="px-4 py-8 text-center text-muted-foreground">
                                        No submissions found.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </AdminLayout>
    );
}
