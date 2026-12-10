import { Head, Link, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Badge } from '@/components/ui/Badge';
import {
    Users,
    Search,
    Plus,
    Calendar,
    Edit2,
    Trash2,
    AlertCircle,
    Clock,
    Flag,
} from 'lucide-react';
import type { SharedProps } from '@/types';

type ElectionRow = {
    id: number;
    name: string;
    slug: string;
    type: string;
    type_label: string;
    status: string;
    status_label: string;
    election_date: string | null;
    candidate_count: number;
    is_demo: boolean;
    registered_voters: number | null;
    total_units: number | null;
    reporting_units: number | null;
};

type Props = {
    elections: {
        data: ElectionRow[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
    types: { value: string; label: string }[];
    statuses: { value: string; label: string }[];
    filters: { search: string };
};

const TYPE_BADGES: Record<string, string> = {
    presidential: 'primary',
    governorship: 'success',
    senatorial: 'blue',
    house_of_representatives: 'indigo',
    state_assembly: 'purple',
    local_government: 'rose',
};

const STATUS_BADGES: Record<string, string> = {
    upcoming: 'warning',
    live: 'success',
    collation: 'blue',
    declared: 'primary',
    archived: 'neutral',
};

export default function AdminElections({ elections, types, statuses, filters }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const permissions = auth?.permissions ?? [];
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const can = (permission: string) => isSuperAdmin || permissions.includes(permission);

    return (
        <AdminLayout title="Elections">
            <Head title="Manage Elections" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">
                    Elections
                </p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                    Elections
                </h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Configure election schedules, types, and status for the 2027 election cycle.
                </p>
            </div>

            <div className="flex flex-col lg:flex-row gap-4 mb-6 items-end">
                <div className="relative w-full lg:w-auto max-w-md">
                    <Search className="absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" />
                    <Input
                        placeholder="Search by election name or slug"
                        className="pl-9"
                        value={filters.search}
                        onChange={(e) => {}}
                    />
                </div>
                {can('elections.elections.manage') && (
                    <Button
                        onClick={() => {}}
                        className="ml-auto lg:ml-0 flex items-center gap-2"
                    >
                        <Plus className="h-4 w-4" />
                        Add Election
                    </Button>
                )}
            </div>

            <div className="rounded-xl border border-border bg-card shadow-sm ring-1 ring-transparent overflow-hidden">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[900px] text-sm">
                        <thead className="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 text-left">Election</th>
                                <th className="px-4 py-3 text-left">Type</th>
                                <th className="px-4 py-3 text-left">Status</th>
                                <th className="px-4 py-3 text-left">Date</th>
                                <th className="px-4 py-3 text-left">Candidates</th>
                                <th className="px-4 py-3 text-left">Registered Voters</th>
                                <th className="px-4 py-3 text-left">Reporting Units</th>
                                {can('elections.elections.manage') && <th className="px-4 py-3 text-right">Actions</th>}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {elections.data.map((e) => (
                                <tr key={e.id} className="hover:bg-muted/30">
                                    <td className="px-4 py-3">
                                        <div className="flex items-center gap-3">
                                            <div className="h-8 w-8 rounded-full bg-muted flex items-center justify-center text-sm font-medium">
                                                <Calendar className="h-4 w-4 text-muted-foreground" />
                                            </div>
                                            <div>
                                                <p className="text-sm font-medium text-foreground">{e.name}</p>
                                                <p className="text-xs text-muted-foreground font-mono">{e.slug}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge tone={TYPE_BADGES[e.type] ?? 'neutral'} size="sm">
                                            {e.type_label}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge
                                            tone={STATUS_BADGES[e.status] ?? 'neutral'}
                                            size="sm"
                                        >
                                            {e.status_label}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {e.election_date || '—'}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {e.candidate_count}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {e.registered_voters?.toLocaleString() || '—'}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {e.reporting_units?.toLocaleString() || '—'}
                                    </td>
                                    {can('elections.elections.manage') && (
                                        <td className="px-4 py-3 text-right">
                                            <div className="flex items-center justify-end gap-2">
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => {}}
                                                    className="text-muted-foreground hover:text-primary"
                                                >
                                                    <Edit2 className="h-4 w-4" />
                                                </Button>
                                                <Button
                                                    variant="destructive"
                                                    size="sm"
                                                    onClick={() => {}}
                                                    className="text-muted-foreground hover:bg-red-500/10 hover:text-red-600"
                                                >
                                                    <Trash2 className="h-4 w-4" />
                                                </Button>
                                            </div>
                                        </td>
                                    )}
                                </tr>
                            ))}
                            {elections.data.length === 0 && (
                                <tr>
                                    <td colSpan={can('elections.elections.manage') ? 8 : 7} className="px-4 py-8 text-center text-muted-foreground">
                                        No elections found.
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
