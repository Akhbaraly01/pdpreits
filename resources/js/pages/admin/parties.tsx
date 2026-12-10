import { Head, Link, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Badge } from '@/components/ui/Badge';
import {
    Users,
    Search,
    Plus,
    Flag,
    Building2,
    Edit2,
    Trash2,
    AlertCircle,
} from 'lucide-react';
import type { SharedProps } from '@/types';

type PartyRow = {
    id: number;
    name: string;
    acronym: string;
    color: string | null;
    logo_path: string | null;
    founded_year: number | null;
    ideology: string | null;
    is_active: boolean;
    candidate_count: number;
    user_count: number;
};

type Props = {
    parties: {
        data: PartyRow[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
    filters: { search: string };
};

const STATUS_BADGES: Record<string, 'success' | 'danger'> = {
    true: 'success',
    false: 'danger',
};

export default function AdminParties({ parties, filters }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const permissions = auth?.permissions ?? [];
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const can = (permission: string) => isSuperAdmin || permissions.includes(permission);

    return (
        <AdminLayout title="Parties">
            <Head title="Manage Parties" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">
                    Elections
                </p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                    Political Parties
                </h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Register and manage political parties participating in elections.
                </p>
            </div>

            <div className="flex flex-col lg:flex-row gap-4 mb-6 items-end">
                <div className="relative w-full lg:w-auto max-w-md">
                    <Search className="absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" />
                    <Input
                        placeholder="Search by party name or acronym"
                        className="pl-9"
                        value={filters.search}
                        onChange={(e) => {}}
                    />
                </div>
                {can('parties.parties.manage') && (
                    <Button
                        onClick={() => {}}
                        className="ml-auto lg:ml-0 flex items-center gap-2"
                    >
                        <Plus className="h-4 w-4" />
                        Add Party
                    </Button>
                )}
            </div>

            <div className="rounded-xl border border-border bg-card shadow-sm ring-1 ring-transparent overflow-hidden">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[640px] text-sm">
                        <thead className="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 text-left">Party</th>
                                <th className="px-4 py-3 text-left">Acronym</th>
                                <th className="px-4 py-3 text-left">Candidates</th>
                                <th className="px-4 py-3 text-left">Officials</th>
                                <th className="px-4 py-3 text-left">Status</th>
                                {can('parties.parties.manage') && <th className="px-4 py-3 text-right">Actions</th>}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {parties.data.map((p) => (
                                <tr key={p.id} className="hover:bg-muted/30">
                                    <td className="px-4 py-3">
                                        <div className="flex items-center gap-3">
                                            <div
                                                className="h-8 w-8 rounded-full flex items-center justify-center text-sm font-medium"
                                                style={{
                                                    backgroundColor: p.color || '#6b7280',
                                                    color: '#ffffff',
                                                }}
                                            >
                                                {p.acronym.charAt(0)}
                                            </div>
                                            <div>
                                                <p className="text-sm font-medium text-foreground">{p.name}</p>
                                                {p.founded_year && (
                                                    <p className="text-xs text-muted-foreground">Founded {p.founded_year}</p>
                                                )}
                                            </div>
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground font-mono">
                                        {p.acronym}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {p.candidate_count}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {p.user_count}
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge
                                            tone={STATUS_BADGES[String(p.is_active)]}
                                            size="sm"
                                        >
                                            {p.is_active ? 'Active' : 'Inactive'}
                                        </Badge>
                                    </td>
                                    {can('parties.parties.manage') && (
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
                            {parties.data.length === 0 && (
                                <tr>
                                    <td colSpan={can('parties.parties.manage') ? 6 : 5} className="px-4 py-8 text-center text-muted-foreground">
                                        No parties found.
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
