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
    Clock,
    Map,
    FileText,
} from 'lucide-react';
import type { SharedProps } from '@/types';

type CandidateRow = {
    id: number;
    full_name: string;
    party_name: string | null;
    party_acronym: string | null;
    election_name: string | null;
    election_type: string | null;
    state: string | null;
    gender: string | null;
    age: number | null;
    occupation: string | null;
    photo_path: string | null;
    is_incumbent: boolean;
    created_at: string | null;
};

type Props = {
    candidates: {
        data: CandidateRow[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
    elections: { id: number; name: string }[];
    parties: { id: number; name: string; acronym: string }[];
    filters: { search: string; election_id: string; party_id: string };
};

export default function AdminCandidates({ candidates, elections, parties, filters }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const permissions = auth?.permissions ?? [];
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const can = (permission: string) => isSuperAdmin || permissions.includes(permission);

    return (
        <AdminLayout title="Candidates">
            <Head title="Manage Candidates" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">
                    Elections
                </p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                    Candidates
                </h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Manage registered candidates for the 2027 election cycle.
                </p>
            </div>

            <div className="flex flex-col lg:flex-row gap-4 mb-6 items-end">
                <div className="relative w-full lg:w-auto max-w-md">
                    <Search className="absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" />
                    <Input
                        placeholder="Search by candidate name or party"
                        className="pl-9"
                        value={filters.search}
                        onChange={(e) => {}}
                    />
                </div>
                <div className="relative w-full lg:w-auto max-w-md">
                    <Flag className="absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" />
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
                <div className="relative w-full lg:w-auto max-w-md">
                    <Building2 className="absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" />
                    <select
                        className="h-11 w-full rounded-xl border border-border bg-input px-9 pr-3.5 text-sm text-foreground shadow-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/25"
                        value={filters.party_id}
                        onChange={(e) => {}}
                    >
                        <option value="">All parties</option>
                        {parties.map((p) => (
                            <option key={p.id} value={p.id}>
                                {p.name} ({p.acronym})
                            </option>
                        ))}
                    </select>
                </div>
                {can('candidates.candidates.manage') && (
                    <Button
                        onClick={() => {}}
                        className="ml-auto lg:ml-0 flex items-center gap-2"
                    >
                        <Plus className="h-4 w-4" />
                        Add Candidate
                    </Button>
                )}
            </div>

            <div className="rounded-xl border border-border bg-card shadow-sm ring-1 ring-transparent overflow-hidden">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[900px] text-sm">
                        <thead className="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 text-left">Candidate</th>
                                <th className="px-4 py-3 text-left">Party</th>
                                <th className="px-4 py-3 text-left">Election</th>
                                <th className="px-4 py-3 text-left">State</th>
                                <th className="px-4 py-3 text-left">Gender</th>
                                <th className="px-4 py-3 text-left">Age</th>
                                <th className="px-4 py-3 text-left">Occupation</th>
                                {can('candidates.candidates.manage') && <th className="px-4 py-3 text-right">Actions</th>}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {candidates.data.map((c) => (
                                <tr key={c.id} className="hover:bg-muted/30">
                                    <td className="px-4 py-3">
                                        <div className="flex items-center gap-3">
                                            {c.photo_path ? (
                                                <img
                                                    src={c.photo_path}
                                                    alt={c.full_name}
                                                    className="h-8 w-8 rounded-full object-cover border border-border"
                                                />
                                            ) : (
                                                <div className="h-8 w-8 rounded-full bg-muted flex items-center justify-center text-sm font-medium">
                                                    {c.full_name.charAt(0)}
                                                </div>
                                            )}
                                            <div>
                                                <p className="text-sm font-medium text-foreground">{c.full_name}</p>
                                                <p className="text-xs text-muted-foreground">
                                                    {c.is_incumbent ? 'Incumbent' : 'Challenger'}
                                                </p>
                                            </div>
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {c.party_name || '—'}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {c.election_name || '—'}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {c.state || '—'}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {c.gender || '—'}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {c.age || '—'}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {c.occupation || '—'}
                                    </td>
                                    {can('candidates.candidates.manage') && (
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
                            {candidates.data.length === 0 && (
                                <tr>
                                    <td colSpan={can('candidates.candidates.manage') ? 9 : 8} className="px-4 py-8 text-center text-muted-foreground">
                                        No candidates found.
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
