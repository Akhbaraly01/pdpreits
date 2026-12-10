import { Head, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Badge } from '@/components/ui/Badge';
import {
    Users,
    ShieldCheck,
    Building2,
    FileText,
    Clock,
    MapPin,
} from 'lucide-react';
import type { SharedProps } from '@/types';

type AssignmentRow = {
    id: number;
    user: { name: string | null; email: string | null } | null;
    election: { name: string | null } | null;
    state: { name: string | null } | null;
    lga: { name: string | null } | null;
    ward: { name: string | null } | null;
    polling_unit: { name: string | null } | null;
    assignment_type: string;
    assignment_type_label: string;
    status: string;
    status_label: string;
    notes: string | null;
    assigned_at: string | null;
    completed_at: string | null;
};

type Props = {
    assignments: {
        data: AssignmentRow[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
    statuses: { value: string; label: string }[];
    assignmentTypes: { value: string; label: string }[];
    filters: { status: string; assignment_type: string; user_id: string };
};

const STATUS_BADGES: Record<string, string> = {
    active: 'success',
    inactive: 'neutral',
    completed: 'primary',
    suspended: 'danger',
};

export default function AdminAgentAssignments({ assignments, statuses, assignmentTypes, filters }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const permissions = auth?.permissions ?? [];
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const can = (permission: string) => isSuperAdmin || permissions.includes(permission);

    return (
        <AdminLayout title="Agent Assignments">
            <Head title="Agent Assignments" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">
                    Operations
                </p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                    Agent Assignments
                </h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Assign field agents, super agents, and LGA agents to elections and geography.
                </p>
            </div>

            <div className="rounded-xl border border-border bg-card shadow-sm ring-1 ring-transparent overflow-hidden">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[820px] text-sm">
                        <thead className="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 text-left">Agent</th>
                                <th className="px-4 py-3 text-left">Election</th>
                                <th className="px-4 py-3 text-left">Type</th>
                                <th className="px-4 py-3 text-left">State</th>
                                <th className="px-4 py-3 text-left">LGA</th>
                                <th className="px-4 py-3 text-left">Status</th>
                                <th className="px-4 py-3 text-left">Assigned At</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {assignments.data.map((a) => (
                                <tr key={a.id} className="hover:bg-muted/30">
                                    <td className="px-4 py-3">
                                        <p className="text-sm font-medium text-foreground">
                                            {a.user?.name || '—'}
                                        </p>
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {a.election?.name || '—'}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {a.assignment_type_label}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {a.state?.name || '—'}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {a.lga?.name || '—'}
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge
                                            tone={STATUS_BADGES[a.status] ?? 'neutral'}
                                            size="sm"
                                        >
                                            {a.status_label}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {a.assigned_at || '—'}
                                    </td>
                                </tr>
                            ))}
                            {assignments.data.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="px-4 py-8 text-center text-muted-foreground">
                                        No agent assignments found.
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
