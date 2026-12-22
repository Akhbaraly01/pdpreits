import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import AdminLayout from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Badge } from '@/components/ui/Badge';
import { api, errorMessage } from '@/lib/api';
import {
    Users,
    Search,
    Plus,
    Edit2,
    Trash2,
    UserX,
    UserCheck,
    Clock,
    Shield,
    X,
} from 'lucide-react';
import type { SharedProps } from '@/types';

type UserRow = {
    id: number;
    name: string;
    email: string;
    role: string;
    role_label: string;
    role_expires_at: string | null;
    role_expired: boolean;
    status: string;
    status_label: string;
    party: { id: number; name: string; acronym: string } | null;
    party_id: number | null;
    phone: string | null;
    state_id: number | null;
    lga_id: number | null;
    ward_id: number | null;
    polling_unit_id: number | null;
    scope_label: string;
    last_login_at: string | null;
    created_at: string;
};

type PageLink = { url: string | null; label: string; active: boolean };

type Props = {
    users: {
        data: UserRow[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        links?: PageLink[];
    };
    roles: { value: string; label: string }[];
    statuses: { value: string; label: string }[];
    parties: { id: number; name: string; acronym: string }[];
    states: { id: number; name: string; code: string }[];
    lgas: { id: number; name: string; code: string; state_id: number }[];
    filters: { search: string; role: string; status: string };
};

type UserForm = {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
    role: string;
    status: string;
    party_id: string;
    phone: string;
    state_id: string;
    lga_id: string;
    ward_id: string;
    polling_unit_id: string;
};

type GeoOption = {
    id: number;
    code: string;
    name: string;
};

const emptyForm: UserForm = {
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    role: 'viewer',
    status: 'active',
    party_id: '',
    phone: '',
    state_id: '',
    lga_id: '',
    ward_id: '',
    polling_unit_id: '',
};

const ROLE_BADGES: Record<string, 'danger' | 'primary' | 'blue' | 'indigo' | 'cyan' | 'rose' | 'orange' | 'amber' | 'neutral'> = {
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

const selectClass =
    'h-11 w-full rounded-lg border border-border bg-input px-3 text-sm text-foreground focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60';

const formatDateTime = (value: string | null): string =>
    value ? new Date(value).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' }) : 'Never';

export default function AdminUsers({ users, roles, statuses, parties, states, lgas, filters }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const flash = props.flash;
    const permissions = auth?.permissions ?? [];
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const can = (permission: string) => isSuperAdmin || permissions.includes(permission);
    const canManageUsers = can('users.users.manage');

    const [search, setSearch] = useState(filters.search ?? '');
    const [roleFilter, setRoleFilter] = useState(filters.role || 'all');
    const [statusFilter, setStatusFilter] = useState(filters.status || 'all');
    const firstSearchRender = useRef(true);

    const [mode, setMode] = useState<'create' | 'edit' | null>(null);
    const [editing, setEditing] = useState<UserRow | null>(null);
    const [form, setForm] = useState<UserForm>(emptyForm);
    const [formErrors, setFormErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const [deleting, setDeleting] = useState<UserRow | null>(null);
    const [busyId, setBusyId] = useState<number | null>(null);
    const [localError, setLocalError] = useState<string | null>(null);
    const [wardOptions, setWardOptions] = useState<GeoOption[]>([]);
    const [puOptions, setPuOptions] = useState<GeoOption[]>([]);

    const lgaOptions = lgas.filter((l) => !form.state_id || String(l.state_id) === form.state_id);

    // Cascading geography: wards load for the chosen LGA, polling units for the chosen ward.
    useEffect(() => {
        if (!mode || !form.lga_id) {
            setWardOptions([]);
            return;
        }
        const lga = lgas.find((l) => String(l.id) === form.lga_id);
        if (!lga?.code) return;
        let cancelled = false;
        api.get<GeoOption[]>(`/api/wards?lga=${encodeURIComponent(lga.code)}`)
            .then((data) => {
                if (!cancelled) setWardOptions(data);
            })
            .catch(() => {
                if (!cancelled) setWardOptions([]);
            });
        return () => {
            cancelled = true;
        };
    }, [mode, form.lga_id, lgas]);

    useEffect(() => {
        if (!mode || !form.ward_id) {
            setPuOptions([]);
            return;
        }
        const ward = wardOptions.find((w) => String(w.id) === form.ward_id);
        if (!ward?.code) return;
        let cancelled = false;
        api.get<GeoOption[]>(`/api/polling-units?ward=${encodeURIComponent(ward.code)}`)
            .then((data) => {
                if (!cancelled) setPuOptions(data);
            })
            .catch(() => {
                if (!cancelled) setPuOptions([]);
            });
        return () => {
            cancelled = true;
        };
    }, [mode, form.ward_id, wardOptions]);

    const applyFilters = (overrides: { search?: string; role?: string; status?: string } = {}) => {
        const next = {
            search: overrides.search ?? search,
            role: overrides.role ?? roleFilter,
            status: overrides.status ?? statusFilter,
        };
        const params: Record<string, string> = {};
        if (next.search.trim()) params.search = next.search.trim();
        if (next.role && next.role !== 'all') params.role = next.role;
        if (next.status && next.status !== 'all') params.status = next.status;
        router.get('/admin/users', params, { preserveState: true, preserveScroll: true, replace: true });
    };

    useEffect(() => {
        if (firstSearchRender.current) {
            firstSearchRender.current = false;
            return;
        }
        const timeout = window.setTimeout(() => applyFilters({ search }), 400);
        return () => window.clearTimeout(timeout);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    const openCreate = () => {
        setEditing(null);
        setForm(emptyForm);
        setWardOptions([]);
        setPuOptions([]);
        setFormErrors({});
        setLocalError(null);
        setMode('create');
    };

    const openEdit = (user: UserRow) => {
        setEditing(user);
        setForm({
            name: user.name,
            email: user.email,
            password: '',
            password_confirmation: '',
            role: user.role,
            status: user.status,
            party_id: user.party_id ? String(user.party_id) : '',
            phone: user.phone ?? '',
            state_id: user.state_id ? String(user.state_id) : '',
            lga_id: user.lga_id ? String(user.lga_id) : '',
            ward_id: user.ward_id ? String(user.ward_id) : '',
            polling_unit_id: user.polling_unit_id ? String(user.polling_unit_id) : '',
        });
        setFormErrors({});
        setLocalError(null);
        setMode('edit');
    };

    const closeModal = () => {
        setMode(null);
        setEditing(null);
        setFormErrors({});
        setSaving(false);
    };

    const submitForm = (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        setFormErrors({});
        const payload = {
            ...form,
            party_id: form.party_id ? Number(form.party_id) : null,
            state_id: form.state_id ? Number(form.state_id) : null,
            lga_id: form.lga_id ? Number(form.lga_id) : null,
            ward_id: form.ward_id ? Number(form.ward_id) : null,
            polling_unit_id: form.polling_unit_id ? Number(form.polling_unit_id) : null,
        };
        const options = {
            preserveScroll: true,
            onSuccess: () => closeModal(),
            onError: (errors: Record<string, string>) => {
                setFormErrors(errors);
                setSaving(false);
            },
            onFinish: () => setSaving(false),
        };
        if (mode === 'create') {
            router.post('/admin/users', payload, options);
        } else if (editing) {
            router.put(`/admin/users/${editing.id}`, payload, options);
        }
    };

    const toggleAccess = async (user: UserRow) => {
        if (busyId !== null) return;
        setBusyId(user.id);
        setLocalError(null);
        try {
            await api.post(`/api/admin/users/${user.id}/toggle-access`);
            router.reload({ only: ['users'] });
        } catch (error) {
            setLocalError(errorMessage(error, 'Failed to update access'));
        } finally {
            setBusyId(null);
        }
    };

    const confirmDelete = () => {
        if (!deleting) return;
        const target = deleting;
        setDeleting(null);
        router.delete(`/admin/users/${target.id}`, {
            preserveScroll: true,
            onError: () => setLocalError('Could not delete this user. Suspend the account instead if it has election activity.'),
        });
    };

    const fieldError = (name: string) =>
        formErrors[name] ? <p className="mt-1 text-xs text-danger">{formErrors[name]}</p> : null;

    return (
        <AdminLayout title="Users">
            <Head title="Manage Users" />

            {flash?.success && (
                <div className="mb-4 rounded-xl border border-success/30 bg-success/10 px-4 py-3 text-sm text-success">{flash.success}</div>
            )}
            {flash?.error && (
                <div className="mb-4 rounded-xl border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger">{flash.error}</div>
            )}
            {localError && (
                <div className="mb-4 rounded-xl border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger">{localError}</div>
            )}

            <div className="mb-6 flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">People</p>
                    <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">Users</h1>
                    <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                        Create, edit, reset passwords, suspend and manage election users. Role changes go through the guarded RBAC service and are audited.
                    </p>
                </div>
                {canManageUsers && (
                    <Button onClick={openCreate} className="flex items-center gap-2">
                        <Plus className="h-4 w-4" /> Add User
                    </Button>
                )}
            </div>

            <div className="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(220px,1fr)_200px_200px]">
                <div className="relative">
                    <Search className="absolute left-2.5 top-3 h-4 w-4 text-muted-foreground" />
                    <Input
                        id="search"
                        placeholder="Search by name, email or phone"
                        className="pl-9"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                    />
                </div>
                <select
                    aria-label="Filter by role"
                    className={selectClass}
                    value={roleFilter}
                    onChange={(e) => {
                        setRoleFilter(e.target.value);
                        applyFilters({ role: e.target.value });
                    }}
                >
                    <option value="all">All roles</option>
                    {roles.map((r) => (
                        <option key={r.value} value={r.value}>{r.label}</option>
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
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[860px] text-sm">
                        <thead className="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 text-left">User</th>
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
                                        <div className="flex min-w-0 items-center gap-3">
                                            <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-muted text-sm font-medium">
                                                {(u.name?.charAt(0) || 'U').toUpperCase()}
                                            </div>
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-medium text-foreground">
                                                    {u.name}
                                                    {auth?.id === u.id && <span className="ml-1 text-xs text-muted-foreground">(you)</span>}
                                                </p>
                                                <p className="truncate text-xs text-muted-foreground">{u.email}</p>
                                                <p className="truncate text-[11px] text-muted-foreground">{u.scope_label}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex flex-col items-start gap-1">
                                            <Badge tone={ROLE_BADGES[u.role] ?? 'neutral'} size="sm">{u.role_label}</Badge>
                                            {u.role_expired ? (
                                                <Badge tone="danger" size="sm">Access expired</Badge>
                                            ) : u.role_expires_at ? (
                                                <span className="flex items-center gap-1 text-[11px] text-muted-foreground">
                                                    <Clock className="h-3 w-3" /> Until {formatDateTime(u.role_expires_at)}
                                                </span>
                                            ) : null}
                                        </div>
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge tone={STATUS_BADGES[u.status] ?? 'neutral'} size="sm">{u.status_label}</Badge>
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {u.party ? `${u.party.name} (${u.party.acronym})` : '—'}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">{u.phone || '—'}</td>
                                    <td className="whitespace-nowrap px-4 py-3 text-sm text-muted-foreground">{formatDateTime(u.last_login_at)}</td>
                                    {canManageUsers && (
                                        <td className="px-4 py-3 text-right">
                                            <div className="flex items-center justify-end gap-1">
                                                <Button variant="ghost" size="sm" onClick={() => openEdit(u)} aria-label={`Edit ${u.name}`}>
                                                    <Edit2 className="h-4 w-4" />
                                                </Button>
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => toggleAccess(u)}
                                                    disabled={busyId === u.id || auth?.id === u.id}
                                                    aria-label={`${u.status === 'active' ? 'Suspend' : 'Restore'} ${u.name}`}
                                                    title={auth?.id === u.id ? 'You cannot suspend your own account' : u.status === 'active' ? 'Suspend access' : 'Restore access'}
                                                >
                                                    {u.status === 'active' ? (
                                                        <UserX className="h-4 w-4 text-danger" />
                                                    ) : (
                                                        <UserCheck className="h-4 w-4 text-success" />
                                                    )}
                                                </Button>
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => setDeleting(u)}
                                                    disabled={auth?.id === u.id}
                                                    aria-label={`Delete ${u.name}`}
                                                    title={auth?.id === u.id ? 'You cannot delete your own account' : 'Delete user'}
                                                >
                                                    <Trash2 className="h-4 w-4 text-danger" />
                                                </Button>
                                            </div>
                                        </td>
                                    )}
                                </tr>
                            ))}
                            {users.data.length === 0 && (
                                <tr>
                                    <td colSpan={canManageUsers ? 7 : 6} className="px-4 py-10 text-center text-muted-foreground">
                                        No users match these filters. Try clearing the search or choosing another role/status.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {users.total > 0 && (
                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-muted/30 px-4 py-3 text-sm">
                        <p className="text-muted-foreground">
                            Showing {((users.current_page - 1) * users.per_page) + 1} to {Math.min(users.current_page * users.per_page, users.total)} of {users.total} users
                        </p>
                        {users.links && users.links.length > 3 && (
                            <nav className="flex flex-wrap items-center gap-1" aria-label="Users pages">
                                {users.links.map((link, index) =>
                                    link.url ? (
                                        <Link
                                            key={index}
                                            href={link.url}
                                            className={`rounded-lg border px-3 py-1.5 text-sm ${link.active ? 'border-primary bg-primary text-primary-foreground' : 'border-border bg-card hover:bg-muted'}`}
                                            dangerouslySetInnerHTML={{ __html: link.label }}
                                        />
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
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4 backdrop-blur-sm" onClick={closeModal}>
                    <div className="glass-strong max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-3xl p-6 shadow-xl" onClick={(e) => e.stopPropagation()}>
                        <div className="mb-5 flex items-start justify-between gap-4">
                            <div>
                                <h3 className="flex items-center gap-2 text-lg font-semibold text-foreground">
                                    {mode === 'create' ? <Plus className="h-5 w-5 text-primary" /> : <Shield className="h-5 w-5 text-primary" />}
                                    {mode === 'create' ? 'Add user' : `Edit ${editing?.name ?? 'user'}`}
                                </h3>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {mode === 'create'
                                        ? 'The new user signs in with the password you set.'
                                        : 'Leave the password blank to keep the current one.'}
                                </p>
                            </div>
                            <Button variant="ghost" size="sm" onClick={closeModal} disabled={saving} aria-label="Close">
                                <X className="h-4 w-4" />
                            </Button>
                        </div>

                        <form onSubmit={submitForm} className="space-y-4">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="user-name">Full name</label>
                                    <Input id="user-name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} disabled={saving} />
                                    {fieldError('name')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="user-email">Email</label>
                                    <Input id="user-email" type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} disabled={saving} />
                                    {fieldError('email')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="user-password">
                                        {mode === 'create' ? 'Password' : 'New password (optional)'}
                                    </label>
                                    <Input id="user-password" type="password" value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} disabled={saving} autoComplete="new-password" />
                                    {fieldError('password')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="user-password-confirmation">Confirm password</label>
                                    <Input id="user-password-confirmation" type="password" value={form.password_confirmation} onChange={(e) => setForm({ ...form, password_confirmation: e.target.value })} disabled={saving} autoComplete="new-password" />
                                    {fieldError('password_confirmation')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="user-role">Role</label>
                                    <select id="user-role" className={selectClass} value={form.role} onChange={(e) => setForm({ ...form, role: e.target.value })} disabled={saving}>
                                        {roles.map((r) => (
                                            <option key={r.value} value={r.value}>{r.label}</option>
                                        ))}
                                    </select>
                                    {fieldError('role')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="user-status">Status</label>
                                    <select id="user-status" className={selectClass} value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })} disabled={saving}>
                                        {statuses.map((s) => (
                                            <option key={s.value} value={s.value}>{s.label}</option>
                                        ))}
                                    </select>
                                    {fieldError('status')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="user-party">Party (optional)</label>
                                    <select id="user-party" className={selectClass} value={form.party_id} onChange={(e) => setForm({ ...form, party_id: e.target.value })} disabled={saving}>
                                        <option value="">No party</option>
                                        {parties.map((p) => (
                                            <option key={p.id} value={p.id}>{p.name} ({p.acronym})</option>
                                        ))}
                                    </select>
                                    {fieldError('party_id')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="user-phone">Phone (optional)</label>
                                    <Input id="user-phone" value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} disabled={saving} />
                                    {fieldError('phone')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="user-state">Assigned state</label>
                                    <select
                                        id="user-state"
                                        className={selectClass}
                                        value={form.state_id}
                                        onChange={(e) => {
                                            setForm({ ...form, state_id: e.target.value, lga_id: '', ward_id: '', polling_unit_id: '' });
                                            setWardOptions([]);
                                            setPuOptions([]);
                                        }}
                                        disabled={saving}
                                    >
                                        <option value="">National / unassigned</option>
                                        {states.map((s) => (
                                            <option key={s.id} value={s.id}>{s.name}</option>
                                        ))}
                                    </select>
                                    {fieldError('state_id')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="user-lga">Assigned LGA</label>
                                    <select
                                        id="user-lga"
                                        className={selectClass}
                                        value={form.lga_id}
                                        onChange={(e) => {
                                            setForm({ ...form, lga_id: e.target.value, ward_id: '', polling_unit_id: '' });
                                            setPuOptions([]);
                                        }}
                                        disabled={saving || !form.state_id}
                                    >
                                        <option value="">{form.state_id ? 'Select LGA' : 'Select a state first'}</option>
                                        {lgaOptions.map((l) => (
                                            <option key={l.id} value={l.id}>{l.name}</option>
                                        ))}
                                    </select>
                                    {fieldError('lga_id')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="user-ward">Assigned ward</label>
                                    <select
                                        id="user-ward"
                                        className={selectClass}
                                        value={form.ward_id}
                                        onChange={(e) => setForm({ ...form, ward_id: e.target.value, polling_unit_id: '' })}
                                        disabled={saving || !form.lga_id}
                                    >
                                        <option value="">{form.lga_id ? 'Select ward' : 'Select an LGA first'}</option>
                                        {wardOptions.map((w) => (
                                            <option key={w.id} value={w.id}>{w.name}</option>
                                        ))}
                                    </select>
                                    {fieldError('ward_id')}
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="user-pu">Assigned polling unit</label>
                                    <select
                                        id="user-pu"
                                        className={selectClass}
                                        value={form.polling_unit_id}
                                        onChange={(e) => setForm({ ...form, polling_unit_id: e.target.value })}
                                        disabled={saving || !form.ward_id}
                                    >
                                        <option value="">{form.ward_id ? 'Select polling unit' : 'Select a ward first'}</option>
                                        {puOptions.map((p) => (
                                            <option key={p.id} value={p.id}>{p.name} ({p.code})</option>
                                        ))}
                                    </select>
                                    {fieldError('polling_unit_id')}
                                </div>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Field officers are locked to this assignment: agents never choose a location, and every
                                submission or EC8 form is filed under exactly this state → LGA → ward → polling unit.
                            </p>
                            <div className="flex flex-wrap justify-end gap-2 pt-2">
                                <Button type="button" variant="secondary" size="sm" onClick={closeModal} disabled={saving}>Cancel</Button>
                                <Button type="submit" variant="primary" size="sm" disabled={saving}>
                                    {saving ? 'Saving…' : mode === 'create' ? 'Create user' : 'Save changes'}
                                </Button>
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
                            This permanently removes the account. Users with election activity cannot be deleted — suspend them instead to preserve the audit trail.
                        </p>
                        <div className="mt-6 flex justify-end gap-2">
                            <Button variant="secondary" size="sm" onClick={() => setDeleting(null)}>Cancel</Button>
                            <Button variant="danger" size="sm" onClick={confirmDelete}>
                                <Trash2 className="mr-1 h-4 w-4" /> Delete user
                            </Button>
                        </div>
                    </div>
                </div>
            )}

            <p className="mt-4 flex items-center gap-2 text-xs text-muted-foreground">
                <Users className="h-3.5 w-3.5" />
                Temporary role expiry and per-permission grants are managed in Roles &amp; Permissions. Role changes here are audited.
            </p>
        </AdminLayout>
    );
}
