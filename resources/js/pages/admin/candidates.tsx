import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import AdminLayout from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Badge } from '@/components/ui/Badge';
import { Search, Plus, Edit2, Trash2, X } from 'lucide-react';
import type { SharedProps } from '@/types';

type CandidateRow = {
    id: number;
    full_name: string;
    name: string;
    slug: string;
    running_mate: string | null;
    bio: string | null;
    party_id: number | null;
    party_name: string | null;
    party_acronym: string | null;
    election_id: number | null;
    election_name: string | null;
    election_type: string | null;
    state_id: number | null;
    state: string | null;
    declared_votes: number | null;
    is_demo: boolean;
    photo_path: string | null;
    created_at: string | null;
};

type PageLink = { url: string | null; label: string; active: boolean };

type Props = {
    candidates: {
        data: CandidateRow[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        links?: PageLink[];
    };
    elections: { id: number; name: string }[];
    parties: { id: number; name: string; acronym: string }[];
    states: { id: number; name: string; code: string }[];
    filters: { search: string; election_id: string; party_id: string };
};

type CandidateForm = {
    name: string;
    election_id: string;
    party_id: string;
    state_id: string;
    running_mate: string;
    bio: string;
    declared_votes: string;
    is_demo: string;
};

const emptyForm: CandidateForm = {
    name: '',
    election_id: '',
    party_id: '',
    state_id: '',
    running_mate: '',
    bio: '',
    declared_votes: '',
    is_demo: 'false',
};

const selectClass =
    'h-11 w-full rounded-xl border border-border/70 bg-input/80 px-3.5 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60';

export default function AdminCandidates({ candidates, elections, parties, states, filters }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const flash = props.flash;
    const permissions = auth?.permissions ?? [];
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const can = (permission: string) => isSuperAdmin || permissions.includes(permission);
    const canManage = can('candidates.candidates.manage');

    const [search, setSearch] = useState(filters.search ?? '');
    const [electionFilter, setElectionFilter] = useState(filters.election_id || 'all');
    const [partyFilter, setPartyFilter] = useState(filters.party_id || 'all');
    const firstRender = useRef(true);
    const [mode, setMode] = useState<'create' | 'edit' | null>(null);
    const [editing, setEditing] = useState<CandidateRow | null>(null);
    const [form, setForm] = useState<CandidateForm>(emptyForm);
    const [formErrors, setFormErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const [deleting, setDeleting] = useState<CandidateRow | null>(null);

    const applyFilters = (overrides: { search?: string; election_id?: string; party_id?: string } = {}) => {
        const next = {
            search: overrides.search ?? search,
            election_id: overrides.election_id ?? electionFilter,
            party_id: overrides.party_id ?? partyFilter,
        };
        const params: Record<string, string> = {};
        if (next.search.trim()) params.search = next.search.trim();
        if (next.election_id && next.election_id !== 'all') params.election_id = next.election_id;
        if (next.party_id && next.party_id !== 'all') params.party_id = next.party_id;
        router.get('/admin/candidates', params, { preserveState: true, preserveScroll: true, replace: true });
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

    const openEdit = (candidate: CandidateRow) => {
        setEditing(candidate);
        setForm({
            name: candidate.name,
            election_id: candidate.election_id ? String(candidate.election_id) : '',
            party_id: candidate.party_id ? String(candidate.party_id) : '',
            state_id: candidate.state_id ? String(candidate.state_id) : '',
            running_mate: candidate.running_mate ?? '',
            bio: candidate.bio ?? '',
            declared_votes: candidate.declared_votes !== null ? String(candidate.declared_votes) : '',
            is_demo: candidate.is_demo ? 'true' : 'false',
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
            election_id: form.election_id ? Number(form.election_id) : null,
            party_id: form.party_id ? Number(form.party_id) : null,
            state_id: form.state_id ? Number(form.state_id) : null,
            running_mate: form.running_mate || null,
            bio: form.bio || null,
            declared_votes: form.declared_votes === '' ? null : Number(form.declared_votes),
            is_demo: form.is_demo === 'true',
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
            router.post('/admin/candidates', payload, options);
        } else if (editing) {
            router.put(`/admin/candidates/${editing.id}`, payload, options);
        }
    };

    const confirmDelete = () => {
        if (!deleting) return;
        const target = deleting;
        setDeleting(null);
        router.delete(`/admin/candidates/${target.id}`, { preserveScroll: true });
    };

    const fieldError = (name: string) =>
        formErrors[name] ? <p className="mt-1 text-xs text-danger">{formErrors[name]}</p> : null;

    return (
        <AdminLayout title="Candidates">
            <Head title="Manage Candidates" />

            {flash?.success && (
                <div className="mb-4 rounded-xl border border-success/30 bg-success/10 px-4 py-3 text-sm text-success">{flash.success}</div>
            )}
            {flash?.error && (
                <div className="mb-4 rounded-xl border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger">{flash.error}</div>
            )}

            <div className="mb-6 flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Elections</p>
                    <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">Candidates</h1>
                    <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                        Manage the official candidate register. Candidates with polling-unit results cannot be deleted.
                    </p>
                </div>
                {canManage && (
                    <Button onClick={openCreate} className="flex items-center gap-2">
                        <Plus className="h-4 w-4" /> Add Candidate
                    </Button>
                )}
            </div>

            <div className="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(220px,1fr)_220px_220px]">
                <div className="relative">
                    <Search className="absolute left-2.5 top-3 h-4 w-4 text-muted-foreground" />
                    <Input placeholder="Search by candidate name or party" className="pl-9" value={search} onChange={(e) => setSearch(e.target.value)} />
                </div>
                <select
                    aria-label="Filter by election"
                    className={selectClass}
                    value={electionFilter}
                    onChange={(e) => {
                        setElectionFilter(e.target.value);
                        applyFilters({ election_id: e.target.value });
                    }}
                >
                    <option value="all">All elections</option>
                    {elections.map((el) => (
                        <option key={el.id} value={el.id}>{el.name}</option>
                    ))}
                </select>
                <select
                    aria-label="Filter by party"
                    className={selectClass}
                    value={partyFilter}
                    onChange={(e) => {
                        setPartyFilter(e.target.value);
                        applyFilters({ party_id: e.target.value });
                    }}
                >
                    <option value="all">All parties</option>
                    {parties.map((p) => (
                        <option key={p.id} value={p.id}>{p.name} ({p.acronym})</option>
                    ))}
                </select>
            </div>

            <div className="glass-card overflow-hidden rounded-3xl">
                <div className="relative z-10 overflow-x-auto">
                    <table className="w-full min-w-[900px] text-sm">
                        <thead className="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 text-left">Candidate</th>
                                <th className="px-4 py-3 text-left">Party</th>
                                <th className="px-4 py-3 text-left">Election</th>
                                <th className="px-4 py-3 text-left">State</th>
                                <th className="px-4 py-3 text-left">Running Mate</th>
                                <th className="px-4 py-3 text-left">Declared Votes</th>
                                {canManage && <th className="px-4 py-3 text-right">Actions</th>}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {candidates.data.map((c) => (
                                <tr key={c.id} className="hover:bg-muted/30">
                                    <td className="px-4 py-3">
                                        <div className="flex items-center gap-3">
                                            {c.photo_path ? (
                                                <img src={c.photo_path} alt={c.full_name} className="h-8 w-8 rounded-full border border-border object-cover" />
                                            ) : (
                                                <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-muted text-sm font-medium">
                                                    {c.full_name.charAt(0)}
                                                </div>
                                            )}
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-medium text-foreground">{c.full_name}</p>
                                                {c.is_demo && <Badge tone="warning" size="sm">Demo</Badge>}
                                            </div>
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">{c.party_name ? `${c.party_name} (${c.party_acronym ?? ''})` : '—'}</td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">{c.election_name || '—'}</td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">{c.state || 'National'}</td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">{c.running_mate || '—'}</td>
                                    <td className="px-4 py-3 text-sm tabular-nums text-muted-foreground">{c.declared_votes !== null ? c.declared_votes.toLocaleString() : '—'}</td>
                                    {canManage && (
                                        <td className="px-4 py-3 text-right">
                                            <div className="flex items-center justify-end gap-1">
                                                <Button variant="ghost" size="sm" onClick={() => openEdit(c)} aria-label={`Edit ${c.full_name}`} title="Edit candidate">
                                                    <Edit2 className="h-4 w-4" />
                                                </Button>
                                                <Button variant="ghost" size="sm" onClick={() => setDeleting(c)} aria-label={`Delete ${c.full_name}`} title="Delete candidate">
                                                    <Trash2 className="h-4 w-4 text-danger" />
                                                </Button>
                                            </div>
                                        </td>
                                    )}
                                </tr>
                            ))}
                            {candidates.data.length === 0 && (
                                <tr>
                                    <td colSpan={canManage ? 7 : 6} className="px-4 py-10 text-center text-muted-foreground">
                                        No candidates match these filters.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {candidates.total > 0 && (
                    <div className="relative z-10 flex flex-wrap items-center justify-between gap-3 border-t border-border bg-muted/30 px-4 py-3 text-sm">
                        <p className="text-muted-foreground">
                            Showing {((candidates.current_page - 1) * candidates.per_page) + 1} to {Math.min(candidates.current_page * candidates.per_page, candidates.total)} of {candidates.total} candidates
                        </p>
                        {candidates.links && candidates.links.length > 3 && (
                            <nav className="flex flex-wrap items-center gap-1" aria-label="Candidate pages">
                                {candidates.links.map((link, index) =>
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
                            <h3 className="text-lg font-semibold text-foreground">{mode === 'create' ? 'Add candidate' : `Edit ${editing?.full_name ?? 'candidate'}`}</h3>
                            <Button variant="ghost" size="sm" onClick={() => setMode(null)} disabled={saving} aria-label="Close"><X className="h-4 w-4" /></Button>
                        </div>
                        <form onSubmit={submitForm} className="space-y-4">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1 sm:col-span-2">
                                    <label className="text-xs font-medium text-foreground" htmlFor="candidate-name">Candidate name</label>
                                    <Input id="candidate-name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} disabled={saving} />
                                    {fieldError('name')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="candidate-election">Election</label>
                                    <select id="candidate-election" className={selectClass} value={form.election_id} onChange={(e) => setForm({ ...form, election_id: e.target.value })} disabled={saving}>
                                        <option value="">Select election</option>
                                        {elections.map((el) => (
                                            <option key={el.id} value={el.id}>{el.name}</option>
                                        ))}
                                    </select>
                                    {fieldError('election_id')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="candidate-party">Party</label>
                                    <select id="candidate-party" className={selectClass} value={form.party_id} onChange={(e) => setForm({ ...form, party_id: e.target.value })} disabled={saving}>
                                        <option value="">Select party</option>
                                        {parties.map((p) => (
                                            <option key={p.id} value={p.id}>{p.name} ({p.acronym})</option>
                                        ))}
                                    </select>
                                    {fieldError('party_id')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="candidate-state">State (optional)</label>
                                    <select id="candidate-state" className={selectClass} value={form.state_id} onChange={(e) => setForm({ ...form, state_id: e.target.value })} disabled={saving}>
                                        <option value="">National / not state-specific</option>
                                        {states.map((s) => (
                                            <option key={s.id} value={s.id}>{s.name} ({s.code})</option>
                                        ))}
                                    </select>
                                    {fieldError('state_id')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="candidate-running-mate">Running mate</label>
                                    <Input id="candidate-running-mate" value={form.running_mate} onChange={(e) => setForm({ ...form, running_mate: e.target.value })} disabled={saving} />
                                    {fieldError('running_mate')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="candidate-votes">Declared votes</label>
                                    <Input id="candidate-votes" type="number" min={0} value={form.declared_votes} onChange={(e) => setForm({ ...form, declared_votes: e.target.value })} disabled={saving} />
                                    {fieldError('declared_votes')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="candidate-demo">Demo candidate?</label>
                                    <select id="candidate-demo" className={selectClass} value={form.is_demo} onChange={(e) => setForm({ ...form, is_demo: e.target.value })} disabled={saving}>
                                        <option value="false">No — official register</option>
                                        <option value="true">Yes — demonstration only</option>
                                    </select>
                                    {fieldError('is_demo')}
                                </div>
                                <div className="space-y-1 sm:col-span-2">
                                    <label className="text-xs font-medium text-foreground" htmlFor="candidate-bio">Bio</label>
                                    <textarea
                                        id="candidate-bio"
                                        rows={3}
                                        value={form.bio}
                                        onChange={(e) => setForm({ ...form, bio: e.target.value })}
                                        disabled={saving}
                                        className="w-full rounded-xl border border-border/70 bg-input/80 px-3.5 py-2.5 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60"
                                    />
                                    {fieldError('bio')}
                                </div>
                            </div>
                            <div className="flex flex-wrap justify-end gap-2 pt-2">
                                <Button type="button" variant="secondary" size="sm" onClick={() => setMode(null)} disabled={saving}>Cancel</Button>
                                <Button type="submit" variant="primary" size="sm" disabled={saving}>{saving ? 'Saving…' : mode === 'create' ? 'Create candidate' : 'Save changes'}</Button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {deleting !== null && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4 backdrop-blur-sm" onClick={() => setDeleting(null)}>
                    <div className="glass-strong w-full max-w-md rounded-3xl p-6 shadow-xl" onClick={(e) => e.stopPropagation()}>
                        <h3 className="text-lg font-semibold text-foreground">Delete {deleting.full_name}?</h3>
                        <p className="mt-2 text-sm text-muted-foreground">
                            Candidates with polling-unit results cannot be deleted. Correct the record instead to preserve the audit trail.
                        </p>
                        <div className="mt-6 flex justify-end gap-2">
                            <Button variant="secondary" size="sm" onClick={() => setDeleting(null)}>Cancel</Button>
                            <Button variant="danger" size="sm" onClick={confirmDelete}><Trash2 className="mr-1 h-4 w-4" /> Delete candidate</Button>
                        </div>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
