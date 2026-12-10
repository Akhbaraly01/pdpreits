import { Head, Link, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Select, SelectValue, SelectItem } from '@/components/ui/Select';
import { Badge } from '@/components/ui/Badge';
import {
    Users,
    Search,
    Plus,
    Shield,
    Building2,
    Phone,
    Mail,
    Clock,
    Edit2,
    Trash2,
    AlertCircle,
    CheckCircle2,
    X,
} from 'lucide-react';
import type { SharedProps } from '@/types';

type UserRow = {
    id: number;
    name: string;
    email: string;
    role: string;
    role_label: string;
    status: string;
    status_label: string;
    party: { name: string; acronym: string } | null;
    phone: string | null;
    last_login_at: string | null;
    created_at: string;
};

type Props = {
    users: {
        data: UserRow[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
    roles: { value: string; label: string }[];
    statuses: { value: string; label: string }[];
    filters: { search: string; role: string; status: string };
};

const ROLE_BADGES: Record<string, string> = {
    super_admin: 'danger',
    admin: 'primary',
    party_admin: 'primary',
    analyst_admin: 'blue',
    state_admin: 'indigo',
    lga_admin: 'cyan',
    situation_room_admin: 'rose',
    super_agent: 'orange',
    agent: 'amber',
    viewer: 'neutral',
};

const STATUS_BADGES: Record<string, 'success' | 'danger' | 'neutral'> = {
    active: 'success',
    suspended: 'danger',
};

export default function AdminUsers({ users, roles, statuses, filters }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const permissions = auth?.permissions ?? [];
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const can = (permission: string) => isSuperAdmin || permissions.includes(permission);
    const canManageUsers = can('users.users.manage');

    return (
        <AdminLayout title="Users">
            <Head title="Manage Users" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">
                    People
                </p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                    Users
                </h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Create, edit, suspend, and manage system users. Role changes are audited.
                </p>
            </div>

            <div className="flex flex-col lg:flex-row gap-4 mb-6 items-end">
                <div className="relative w-full lg:w-auto max-w-md">
                    <Search className="absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" />
                    <Input
                        id="search"
                        placeholder="Search by name, email, phone, or staff ID"
                        className="pl-9"
                        value={filters.search}
                        onChange={(e) => {}}
                    />
                </div>

                <div className="relative w-full lg:w-auto max-w-md">
                    <Clock className="absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" />
                                    <Select
                                        id="role"
                                        value={filters.role}
                                        onValueChange={() => {}}
                                    >
                                        <SelectValue placeholder="All roles" />
                                        <SelectItem value="all">All roles</SelectItem>
                                        {roles.map((r) => (
                                            <SelectItem key={r.value} value={r.value}>
                                                {r.label}
                                            </SelectItem>
                                        ))}
                                    </Select>
                                </div>

                                <div className="relative w-full lg:w-auto max-w-md">
                                    <Clock className="absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" />
                                    <Select
                                        id="status"
                                        value={filters.status}
                                        onValueChange={() => {}}
                                    >
                                        <SelectValue placeholder="All statuses" />
                                        <SelectItem value="all">All statuses</SelectItem>
                                        {statuses.map((s) => (
                                            <SelectItem key={s.value} value={s.value}>
                                                {s.label}
                                            </SelectItem>
                                        ))}
                                    </Select>
                </div>

                {canManageUsers && (
                    <Button onClick={() => {}} className="ml-auto lg:ml-0 flex items-center gap-2">
                        <Users className="h-4 w-4" />
                        Add User
                    </Button>
                )}
            </div>

            <div className="rounded-xl border border-border bg-card shadow-sm ring-1 ring-transparent overflow-hidden">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[820px] text-sm">
                        <thead className="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 text-left">Name</th>
                                <th className="px-4 py-3 text-left">Email</th>
                                <th className="px-4 py-3 text-left">Role</th>
                                <th className="px-4 py-3 text-left">Status</th>
                                <th className="px-4 py-3 text-left">Party</th>
                                <th className="px-4 py-3 text-left">Phone</th>
                                <th className="px-4 py-3 text-left">Last Login</th>
                                {canManageUsers && <th className="px-4 py-3 text-right">Actions</th>}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {users.data.map((u) => (
                                <tr key={u.id} className="hover:bg-muted/30">
                                    <td className="px-4 py-3">
                                        <div className="flex items-center gap-3">
                                            <div className="h-8 w-8 rounded-full bg-muted flex items-center justify-center text-sm font-medium">
                                                {(u.name?.charAt(0) || 'U').toUpperCase()}
                                            </div>
                                            <div>
                                                <p className="text-sm font-medium text-foreground">{u.name}</p>
                                                <p className="text-xs text-muted-foreground">{u.email}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">{u.email}</td>
                                    <td className="px-4 py-3">
                                        <Badge tone={ROLE_BADGES[u.role] ?? 'neutral'} size="sm">
                                            {u.role_label}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge tone={STATUS_BADGES[u.status] ?? 'neutral'} size="sm">
                                            {u.status_label}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {u.party ? `${u.party.name} (${u.party.acronym})` : '—'}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {u.phone || '—'}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {u.last_login_at || 'Never'}
                                    </td>
                                    {canManageUsers && (
                                        <td className="px-4 py-3 text-right">
                                            <div className="flex items-center justify-end gap-2">
                                                <Button variant="ghost" size="sm" onClick={() => {}}>
                                                    <Edit2 className="h-4 w-4" />
                                                </Button>
                                                {u.status === 'active' ? (
                                                    <Button variant="destructive" size="sm" onClick={() => {}}>
                                                        <AlertCircle className="h-4 w-4" />
                                                    </Button>
                                                ) : (
                                                    <Button variant="ghost" size="sm" onClick={() => {}}>
                                                        <CheckCircle2 className="h-4 w-4" />
                                                    </Button>
                                                )}
                                                <Button variant="ghost" size="sm" onClick={() => {}}>
                                                    <Trash2 className="h-4 w-4" />
                                                </Button>
                                            </div>
                                        </td>
                                    )}
                                </tr>
                            ))}
                            {users.data.length === 0 && (
                                <tr>
                                    <td colSpan={canManageUsers ? 8 : 7} className="px-4 py-8 text-center text-muted-foreground">
                                        No users found.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {users.total > users.per_page && (
                    <div className="border-t border-border bg-muted/30 px-4 py-3 flex items-center justify-between text-sm">
                        <p className="text-muted-foreground">
                            Showing {((users.current_page - 1) * users.per_page) + 1} to{' '}
                            {Math.min(users.current_page * users.per_page, users.total)} of {users.total} results
                        </p>
                    </div>
                )}
            </div>
        </AdminLayout>
    );
}
