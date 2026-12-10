import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import AdminLayout from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Badge } from '@/components/ui/Badge';
import { Search, Plus, Edit2, Trash2, X } from 'lucide-react';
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

type PageLink = { url: string | null; label: string; active: boolean };

type Props = {
    parties: {
        data: PartyRow[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        links?: PageLink[];
    };
    filters: { search: string };
};

type PartyForm = {
    name: string;
    acronym: string;
    color: string;
    founded_year: string;
    ideology: string;
    is_active: string;
};

const emptyForm: PartyForm = { name: '', acronym: '', color: '#0b6b53', founded_year: '', ideology: '', is_active: 'true' };
const selectClass =
    'h-11 w-full rounded-xl border border-border/70 bg-input/80 px-3.5 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60';

export default function AdminParties({ parties, filters }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const flash = props.flash;
    const permissions = auth?.permissions ?? [];
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const can = (permission: string) => isSuperAdmin || permissions.includes(permission);
    const canManage = can('parties.parties.manage');

    const [search, setSearch] = useState(filters.search ?? '');
    const firstRender = useRef(true);
    const [mode, setMode] = useState<'create' | 'edit' | null>(null);
    const [editing, setEditing] = useState<PartyRow | null>(null);
    const [form, setForm] = useState<PartyForm>(emptyForm);
    const [formErrors, setFormErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const [deleting, setDeleting] = useState<PartyRow | null>(null);

    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;
            return;
        }
        const timeout = window.setTimeout(() => {
            const params: Record<string, string> = {};
            if (search.trim()) params.search = search.trim();
            router.get('/admin/parties', params, { preserveState: true, preserveScroll: true, replace: true });
        }, 400);
        return () => window.clearTimeout(timeout);
    }, [search]);

    const openCreate = () => {
        setEditing(null);
        setForm(emptyForm);
        setFormErrors({});
        setMode('create');
    };

    const openEdit = (party: PartyRow) => {
        setEditing(party);
        setForm({
            name: party.name,
            acronym: party.acronym,
            color: party.color ?? '#6b7280',
            founded_year: party.founded_year ? String(party.founded_year) : '',
            ideology: party.ideology ?? '',
            is_active: party.is_active ? 'true' : 'false',
        });
        setFormErrors({});
        setMode('edit');
    };

    const submitForm = (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        setFormErrors({});
        const payload = {
            name: form.name,
            acronym: form.acronym.toUpperCase(),
            color: form.color || null,
            founded_year: form.founded_year ? Number(form.founded_year) : null,
            ideology: form.ideology || null,
            is_active: form.is_active === 'true',
        };
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setMode(null);
                setEditing(null);
            },
            onError: (errors: Record<string, string>) => setFormErrors(errors),
            onFinish: () => setSaving(false),
        };
        if (mode === 'create') {
            router.post('/admin/parties', payload, options);
        } else if (editing) {
            router.put(`/admin/parties/${editing.id}`, payload, options);
        }
    };

    const confirmDelete = () => {
        if (!deleting) return;
        const target = deleting;
        setDeleting(null);
        router.delete(`/admin/parties/${target.id}`, { preserveScroll: true });
    };

    const fieldError = (name: string) =>
        formErrors[name] ? <p className="mt-1 text-xs text-danger">{formErrors[name]}</p> : null;

    return (
        <AdminLayout title="Parties">
            <Head title="Manage Parties" />

            {flash?.success && (
                <div className="mb-4 rounded-xl border border-success/30 bg-success/10 px-4 py-3 text-sm text-success">{flash.success}</div>
            )}
            {flash?.error && (
                <div className="mb-4 rounded-xl border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger">{flash.error}</div>
            )}

            <div className="mb-6 flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Elections</p>
                    <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">Political Parties</h1>
                    <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                        Register and manage political parties participating in elections. Deactivation, not deletion, is recommended for parties with candidates.
                    </p>
                </div>
                {canManage && (
                    <Button onClick={openCreate} className="flex items-center gap-2">
                        <Plus className="h-4 w-4" /> Add Party
                    </Button>
                )}
            </div>

            <div className="mb-6 max-w-md">
                <div className="relative">
                    <Search className="absolute left-2.5 top-3 h-4 w-4 text-muted-foreground" />
                    <Input
                        placeholder="Search by party name or acronym"
                        className="pl-9"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                    />
                </div>
            </div>

            <div className="glass-card overflow-hidden rounded-3xl">
                <div className="relative z-10 overflow-x-auto">
                    <table className="w-full min-w-[640px] text-sm">
                        <thead className="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 text-left">Party</th>
                                <th className="px-4 py-3 text-left">Acronym</th>
                                <th className="px-4 py-3 text-left">Candidates</th>
                                <th className="px-4 py-3 text-left">Officials</th>
                                <th className="px-4 py-3 text-left">Status</th>
                                {canManage && <th className="px-4 py-3 text-right">Actions</th>}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {parties.data.map((p) => (
                                <tr key={p.id} className="hover:bg-muted/30">
                                    <td className="px-4 py-3">
                                        <div className="flex items-center gap-3">
                                            <div
                                                className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-medium text-white shadow-[inset_0_1px_0_rgb(255_255_255/0.35)]"
                                                style={{ backgroundColor: p.color || '#6b7280' }}
                                            >
                                                {p.acronym.charAt(0)}
                                            </div>
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-medium text-foreground">{p.name}</p>
                                                {p.founded_year && <p className="text-xs text-muted-foreground">Founded {p.founded_year}</p>}
                                            </div>
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 font-mono text-sm text-muted-foreground">{p.acronym}</td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">{p.candidate_count}</td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">{p.user_count}</td>
                                    <td className="px-4 py-3">
                                        <Badge tone={p.is_active ? 'success' : 'danger'} size="sm">{p.is_active ? 'Active' : 'Inactive'}</Badge>
                                    </td>
                                    {canManage && (
                                        <td className="px-4 py-3 text-right">
                                            <div className="flex items-center justify-end gap-1">
                                                <Button variant="ghost" size="sm" onClick={() => openEdit(p)} aria-label={`Edit ${p.name}`} title="Edit party">
                                                    <Edit2 className="h-4 w-4" />
                                                </Button>
                                                <Button variant="ghost" size="sm" onClick={() => setDeleting(p)} aria-label={`Delete ${p.name}`} title="Delete party">
                                                    <Trash2 className="h-4 w-4 text-danger" />
                                                </Button>
                                            </div>
                                        </td>
                                    )}
                                </tr>
                            ))}
                            {parties.data.length === 0 && (
                                <tr>
                                    <td colSpan={canManage ? 6 : 5} className="px-4 py-10 text-center text-muted-foreground">
                                        No parties match this search.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {parties.total > 0 && (
                    <div className="relative z-10 flex flex-wrap items-center justify-between gap-3 border-t border-border bg-muted/30 px-4 py-3 text-sm">
                        <p className="text-muted-foreground">
                            Showing {((parties.current_page - 1) * parties.per_page) + 1} to {Math.min(parties.current_page * parties.per_page, parties.total)} of {parties.total} parties
                        </p>
                        {parties.links && parties.links.length > 3 && (
                            <nav className="flex flex-wrap items-center gap-1" aria-label="Party pages">
                                {parties.links.map((link, index) =>
                                    link.url ? (
                                        <Link key={index} href={link.url} className={`rounded-lg border px-3 py-1.5 text-sm ${link.active ? 'border-primary bg-primary text-primary-foreground' : 'border-border bg-card hover:bg-muted'}`} dangerouslySetInnerHTML={{ __html: link.label }} />
                                    ) : (
                                        <span key={index} className="rounded-lg border border-border px-3 py-1.5 text-sm text-muted-foreground" dangerouslySetInnerHTML={{ __html: link.label }} />
                                    ),
                                )}
                            </nav>
                        )}
                    </div>
                )}
            </div>

            {mode !== null && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4 backdrop-blur-sm" onClick={() => setMode(null)}>
                    <div className="glass-strong max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-3xl p-6 shadow-xl" onClick={(e) => e.stopPropagation()}>
                        <div className="mb-5 flex items-start justify-between gap-4">
                            <h3 className="text-lg font-semibold text-foreground">{mode === 'create' ? 'Add party' : `Edit ${editing?.name ?? 'party'}`}</h3>
                            <Button variant="ghost" size="sm" onClick={() => setMode(null)} disabled={saving} aria-label="Close"><X className="h-4 w-4" /></Button>
                        </div>
                        <form onSubmit={submitForm} className="space-y-4">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1 sm:col-span-2">
                                    <label className="text-xs font-medium text-foreground" htmlFor="party-name">Party name</label>
                                    <Input id="party-name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} disabled={saving} />
                                    {fieldError('name')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="party-acronym">Acronym</label>
                                    <Input id="party-acronym" value={form.acronym} onChange={(e) => setForm({ ...form, acronym: e.target.value.toUpperCase() })} disabled={saving} />
                                    {fieldError('acronym')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="party-color">Brand colour</label>
                                    <div className="flex gap-2">
                                        <input id="party-color" type="color" value={form.color} onChange={(e) => setForm({ ...form, color: e.target.value })} disabled={saving} className="h-11 w-14 shrink-0 cursor-pointer rounded-xl border border-border bg-input/80 p-1" />
                                        <Input value={form.color} onChange={(e) => setForm({ ...form, color: e.target.value })} disabled={saving} />
                                    </div>
                                    {fieldError('color')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="party-founded">Founded year</label>
                                    <Input id="party-founded" type="number" min={1900} max={2027} value={form.founded_year} onChange={(e) => setForm({ ...form, founded_year: e.target.value })} disabled={saving} />
                                    {fieldError('founded_year')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="party-status">Status</label>
                                    <select id="party-status" className={selectClass} value={form.is_active} onChange={(e) => setForm({ ...form, is_active: e.target.value })} disabled={saving}>
                                        <option value="true">Active</option>
                                        <option value="false">Inactive</option>
                                    </select>
                                    {fieldError('is_active')}
                                </div>
                                <div className="space-y-1 sm:col-span-2">
                                    <label className="text-xs font-medium text-foreground" htmlFor="party-ideology">Ideology</label>
                                    <Input id="party-ideology" value={form.ideology} onChange={(e) => setForm({ ...form, ideology: e.target.value })} disabled={saving} />
                                    {fieldError('ideology')}
                                </div>
                            </div>
                            <div className="flex flex-wrap justify-end gap-2 pt-2">
                                <Button type="button" variant="secondary" size="sm" onClick={() => setMode(null)} disabled={saving}>Cancel</Button>
                                <Button type="submit" variant="primary" size="sm" disabled={saving}>{saving ? 'Saving…' : mode === 'create' ? 'Create party' : 'Save changes'}</Button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {deleting !== null && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4 backdrop-blur-sm" onClick={() => setDeleting(null)}>
                    <div className="glass-strong w-full max-w-md rounded-3xl p-6 shadow-xl" onClick={(e) => e.stopPropagation()}>
                        <h3 className="text-lg font-semibold text-foreground">Delete {deleting.name}?</h3>
                        <p className="mt-2 text-sm text-muted-foreground">
                            Parties with candidates or officials cannot be deleted — deactivate this party instead to preserve the record.
                        </p>
                        <div className="mt-6 flex justify-end gap-2">
                            <Button variant="secondary" size="sm" onClick={() => setDeleting(null)}>Cancel</Button>
                            <Button variant="danger" size="sm" onClick={confirmDelete}><Trash2 className="mr-1 h-4 w-4" /> Delete party</Button>
                        </div>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
