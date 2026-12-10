import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import AdminLayout from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Badge } from '@/components/ui/Badge';
import { Search, Plus, Calendar, Edit2, Trash2, X } from 'lucide-react';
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

type PageLink = { url: string | null; label: string; active: boolean };

type Props = {
    elections: {
        data: ElectionRow[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        links?: PageLink[];
    };
    types: { value: string; label: string }[];
    statuses: { value: string; label: string }[];
    filters: { search: string; type: string; status: string };
};

type ElectionForm = {
    name: string;
    slug: string;
    type: string;
    status: string;
    election_date: string;
    description: string;
    is_demo: string;
};

const emptyForm: ElectionForm = {
    name: '',
    slug: '',
    type: 'governorship',
    status: 'upcoming',
    election_date: '',
    description: '',
    is_demo: 'false',
};

const slugify = (value: string) =>
    value.toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');

const selectClass =
    'h-11 w-full rounded-xl border border-border/70 bg-input/80 px-3.5 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60';

export default function AdminElections({ elections, types, statuses, filters }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const flash = props.flash;
    const permissions = auth?.permissions ?? [];
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const can = (permission: string) => isSuperAdmin || permissions.includes(permission);
    const canManage = can('elections.elections.manage');

    const [search, setSearch] = useState(filters.search ?? '');
    const [typeFilter, setTypeFilter] = useState(filters.type || 'all');
    const [statusFilter, setStatusFilter] = useState(filters.status || 'all');
    const firstRender = useRef(true);
    const [mode, setMode] = useState<'create' | 'edit' | null>(null);
    const [editing, setEditing] = useState<ElectionRow | null>(null);
    const [form, setForm] = useState<ElectionForm>(emptyForm);
    const [formErrors, setFormErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const [deleting, setDeleting] = useState<ElectionRow | null>(null);

    const applyFilters = (overrides: { search?: string; type?: string; status?: string } = {}) => {
        const next = {
            search: overrides.search ?? search,
            type: overrides.type ?? typeFilter,
            status: overrides.status ?? statusFilter,
        };
        const params: Record<string, string> = {};
        if (next.search.trim()) params.search = next.search.trim();
        if (next.type && next.type !== 'all') params.type = next.type;
        if (next.status && next.status !== 'all') params.status = next.status;
        router.get('/admin/elections', params, { preserveState: true, preserveScroll: true, replace: true });
    };

    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;
            return;
        }
        const timeout = window.setTimeout(() => applyFilters({ search }), 400);
        return () => window.clearTimeout(timeout);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    const openCreate = () => {
        setEditing(null);
        setForm(emptyForm);
        setFormErrors({});
        setMode('create');
    };

    const openEdit = (election: ElectionRow) => {
        setEditing(election);
        setForm({
            name: election.name,
            slug: election.slug,
            type: election.type,
            status: election.status,
            election_date: election.election_date ?? '',
            description: '',
            is_demo: election.is_demo ? 'true' : 'false',
        });
        setFormErrors({});
        setMode('edit');
    };

    const submitForm = (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        setFormErrors({});
        const payload = { ...form, slug: form.slug || slugify(form.name), is_demo: form.is_demo === 'true' };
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
            router.post('/admin/elections', payload, options);
        } else if (editing) {
            router.put(`/admin/elections/${editing.slug}`, payload, options);
        }
    };

    const confirmDelete = () => {
        if (!deleting) return;
        const target = deleting;
        setDeleting(null);
        router.delete(`/admin/elections/${target.slug}`, { preserveScroll: true });
    };

    const fieldError = (name: string) =>
        formErrors[name] ? <p className="mt-1 text-xs text-danger">{formErrors[name]}</p> : null;

    return (
        <AdminLayout title="Elections">
            <Head title="Manage Elections" />

            {flash?.success && (
                <div className="mb-4 rounded-xl border border-success/30 bg-success/10 px-4 py-3 text-sm text-success">{flash.success}</div>
            )}
            {flash?.error && (
                <div className="mb-4 rounded-xl border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger">{flash.error}</div>
            )}

            <div className="mb-6 flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Elections</p>
                    <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">Elections</h1>
                    <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                        Configure election schedules, types and status. Elections with candidates or results cannot be deleted — archive them instead.
                    </p>
                </div>
                {canManage && (
                    <Button onClick={openCreate} className="flex items-center gap-2">
                        <Plus className="h-4 w-4" /> Add Election
                    </Button>
                )}
            </div>

            <div className="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(220px,1fr)_200px_200px]">
                <div className="relative">
                    <Search className="absolute left-2.5 top-3 h-4 w-4 text-muted-foreground" />
                    <Input placeholder="Search by election name or slug" className="pl-9" value={search} onChange={(e) => setSearch(e.target.value)} />
                </div>
                <select
                    aria-label="Filter by type"
                    className={selectClass}
                    value={typeFilter}
                    onChange={(e) => {
                        setTypeFilter(e.target.value);
                        applyFilters({ type: e.target.value });
                    }}
                >
                    <option value="all">All types</option>
                    {types.map((t) => (
                        <option key={t.value} value={t.value}>{t.label}</option>
                    ))}
                </select>
                <select
                    aria-label="Filter by status"
                    className={selectClass}
                    value={statusFilter}
                    onChange={(e) => {
                        setStatusFilter(e.target.value);
                        applyFilters({ status: e.target.value });
                    }}
                >
                    <option value="all">All statuses</option>
                    {statuses.map((s) => (
                        <option key={s.value} value={s.value}>{s.label}</option>
                    ))}
                </select>
            </div>

            <div className="glass-card overflow-hidden rounded-3xl">
                <div className="relative z-10 overflow-x-auto">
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
                                {canManage && <th className="px-4 py-3 text-right">Actions</th>}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {elections.data.map((e) => (
                                <tr key={e.id} className="hover:bg-muted/30">
                                    <td className="px-4 py-3">
                                        <div className="flex items-center gap-3">
                                            <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-muted text-sm">
                                                <Calendar className="h-4 w-4 text-muted-foreground" />
                                            </div>
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-medium text-foreground">{e.name}</p>
                                                <p className="truncate font-mono text-xs text-muted-foreground">{e.slug}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">{e.type_label}</td>
                                    <td className="px-4 py-3">
                                        <Badge tone={e.status === 'live' ? 'success' : e.status === 'declared' || e.status === 'archived' ? 'primary' : e.status === 'collation' ? 'blue' : 'warning'} size="sm">
                                            {e.status_label}
                                        </Badge>
                                        {e.is_demo && <Badge tone="warning" size="sm" className="ml-2">Demo</Badge>}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">{e.election_date || '—'}</td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">{e.candidate_count}</td>
                                    <td className="px-4 py-3 text-sm tabular-nums text-muted-foreground">{e.registered_voters?.toLocaleString() || '—'}</td>
                                    <td className="px-4 py-3 text-sm tabular-nums text-muted-foreground">
                                        {e.reporting_units !== null && e.total_units ? `${e.reporting_units.toLocaleString()} / ${e.total_units.toLocaleString()}` : '—'}
                                    </td>
                                    {canManage && (
                                        <td className="px-4 py-3 text-right">
                                            <div className="flex items-center justify-end gap-1">
                                                <Button variant="ghost" size="sm" onClick={() => openEdit(e)} aria-label={`Edit ${e.name}`} title="Edit election">
                                                    <Edit2 className="h-4 w-4" />
                                                </Button>
                                                <Button variant="ghost" size="sm" onClick={() => setDeleting(e)} aria-label={`Delete ${e.name}`} title="Delete election">
                                                    <Trash2 className="h-4 w-4 text-danger" />
                                                </Button>
                                            </div>
                                        </td>
                                    )}
                                </tr>
                            ))}
                            {elections.data.length === 0 && (
                                <tr>
                                    <td colSpan={canManage ? 8 : 7} className="px-4 py-10 text-center text-muted-foreground">
                                        No elections match these filters.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {elections.total > 0 && (
                    <div className="relative z-10 flex flex-wrap items-center justify-between gap-3 border-t border-border bg-muted/30 px-4 py-3 text-sm">
                        <p className="text-muted-foreground">
                            Showing {((elections.current_page - 1) * elections.per_page) + 1} to {Math.min(elections.current_page * elections.per_page, elections.total)} of {elections.total} elections
                        </p>
                        {elections.links && elections.links.length > 3 && (
                            <nav className="flex flex-wrap items-center gap-1" aria-label="Election pages">
                                {elections.links.map((link, index) =>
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
                            <h3 className="text-lg font-semibold text-foreground">{mode === 'create' ? 'Add election' : `Edit ${editing?.name ?? 'election'}`}</h3>
                            <Button variant="ghost" size="sm" onClick={() => setMode(null)} disabled={saving} aria-label="Close"><X className="h-4 w-4" /></Button>
                        </div>
                        <form onSubmit={submitForm} className="space-y-4">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1 sm:col-span-2">
                                    <label className="text-xs font-medium text-foreground" htmlFor="election-name">Election name</label>
                                    <Input
                                        id="election-name"
                                        value={form.name}
                                        onChange={(e) => {
                                            const name = e.target.value;
                                            setForm((current) => ({ ...current, name, slug: mode === 'create' ? slugify(name) : current.slug }));
                                        }}
                                        disabled={saving}
                                    />
                                    {fieldError('name')}
                                </div>
                                <div className="space-y-1 sm:col-span-2">
                                    <label className="text-xs font-medium text-foreground" htmlFor="election-slug">Slug</label>
                                    <Input id="election-slug" value={form.slug} onChange={(e) => setForm({ ...form, slug: slugify(e.target.value) })} disabled={saving} />
                                    {fieldError('slug')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="election-type">Type</label>
                                    <select id="election-type" className={selectClass} value={form.type} onChange={(e) => setForm({ ...form, type: e.target.value })} disabled={saving}>
                                        {types.map((t) => (
                                            <option key={t.value} value={t.value}>{t.label}</option>
                                        ))}
                                    </select>
                                    {fieldError('type')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="election-status">Status</label>
                                    <select id="election-status" className={selectClass} value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })} disabled={saving}>
                                        {statuses.map((s) => (
                                            <option key={s.value} value={s.value}>{s.label}</option>
                                        ))}
                                    </select>
                                    {fieldError('status')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="election-date">Election date</label>
                                    <Input id="election-date" type="date" value={form.election_date} onChange={(e) => setForm({ ...form, election_date: e.target.value })} disabled={saving} />
                                    {fieldError('election_date')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="election-demo">Demo election?</label>
                                    <select id="election-demo" className={selectClass} value={form.is_demo} onChange={(e) => setForm({ ...form, is_demo: e.target.value })} disabled={saving}>
                                        <option value="false">No — official record</option>
                                        <option value="true">Yes — demonstration only</option>
                                    </select>
                                    {fieldError('is_demo')}
                                </div>
                                <div className="space-y-1 sm:col-span-2">
                                    <label className="text-xs font-medium text-foreground" htmlFor="election-description">Description</label>
                                    <textarea
                                        id="election-description"
                                        rows={3}
                                        value={form.description}
                                        onChange={(e) => setForm({ ...form, description: e.target.value })}
                                        disabled={saving}
                                        className="w-full rounded-xl border border-border/70 bg-input/80 px-3.5 py-2.5 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60"
                                    />
                                    {fieldError('description')}
                                </div>
                            </div>
                            <div className="flex flex-wrap justify-end gap-2 pt-2">
                                <Button type="button" variant="secondary" size="sm" onClick={() => setMode(null)} disabled={saving}>Cancel</Button>
                                <Button type="submit" variant="primary" size="sm" disabled={saving}>{saving ? 'Saving…' : mode === 'create' ? 'Create election' : 'Save changes'}</Button>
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
                            Elections with candidates or results cannot be deleted — archive this election instead to preserve the record.
                        </p>
                        <div className="mt-6 flex justify-end gap-2">
                            <Button variant="secondary" size="sm" onClick={() => setDeleting(null)}>Cancel</Button>
                            <Button variant="danger" size="sm" onClick={confirmDelete}><Trash2 className="mr-1 h-4 w-4" /> Delete election</Button>
                        </div>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
