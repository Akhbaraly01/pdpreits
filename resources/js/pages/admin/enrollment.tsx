import { Head, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import AdminLayout from '@/layouts/AdminLayout';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Input } from '@/components/ui/Input';
import { api, errorMessage } from '@/lib/api';
import {
    ArrowLeft,
    ArrowRight,
    KeyRound,
    MapPin,
    Phone,
    Plus,
    Search,
    UserPlus,
    UserRound,
    X,
} from 'lucide-react';
import type { SharedProps } from '@/types';

type EnrolledUser = {
    id: number;
    name: string;
    full_name: string;
    initials: string;
    email: string;
    phone: string | null;
    whatsapp_phone: string | null;
    role: string;
    role_label: string;
    status: string;
    status_label: string;
    enrollment_status: string;
    enrollment_status_label: string;
    staff_id: string | null;
    designation: string | null;
    state: { id: number; name: string } | null;
    lga: { id: number; name: string } | null;
    ward: { id: number; name: string } | null;
    polling_unit: { id: number; name: string } | null;
    supervisor: { id: number; name: string } | null;
    party: { name: string; acronym: string } | null;
};

type GeoRow = { id: number; name: string };

type Props = {
    users: {
        data: EnrolledUser[];
        current_page: number;
        last_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    roles: { value: string; label: string; placed: boolean }[];
    enrollmentStatuses: { value: string; label: string }[];
    credentialChannels: { value: string; label: string }[];
    geography: {
        states: GeoRow[];
        lgas: (GeoRow & { state_id: number })[];
        wards: (GeoRow & { lga_id: number })[];
        supervisors: { id: number; name: string; role: string }[];
    };
    filters: {
        search: string;
        role: string;
        state_id: string;
        lga_id: string;
        ward_id: string;
        enrollment_status: string;
    };
    scopeLabel: string;
    canManage: boolean;
};

const roleTone: Record<string, 'primary' | 'success' | 'warning' | 'danger' | 'neutral'> = {
    super_admin: 'danger',
    admin: 'danger',
    party_admin: 'primary',
    analyst_admin: 'primary',
    state_admin: 'primary',
    lga_admin: 'primary',
    situation_room_admin: 'warning',
    super_agent: 'warning',
    agent: 'neutral',
    viewer: 'neutral',
};

const enrollmentTone: Record<string, 'success' | 'danger' | 'warning' | 'primary' | 'neutral'> = {
    active: 'success',
    invited: 'primary',
    pending: 'warning',
    suspended: 'danger',
    archived: 'neutral',
};

const numberFormatter = new Intl.NumberFormat('en-NG');

const emptyForm = {
    first_name: '',
    middle_name: '',
    surname: '',
    email: '',
    phone: '',
    alternate_phone: '',
    whatsapp_phone: '',
    gender: '',
    date_of_birth: '',
    nin: '',
    pvc_number: '',
    staff_id: '',
    designation: '',
    address_line: '',
    city: '',
    address_state: '',
    postal_code: '',
    emergency_contact_name: '',
    emergency_contact_phone: '',
    emergency_contact_relationship: '',
    role: 'agent',
    state_id: '',
    lga_id: '',
    ward_id: '',
    polling_unit_id: '',
    supervisor_id: '',
    party_id: '',
    credential_channel: 'email',
    enrollment_status: 'active',
    notes: '',
    password: '',
};

type FormState = typeof emptyForm;

const selectClass =
    'w-full rounded-xl border border-border/70 bg-input/80 px-3 backdrop-blur-md py-2.5 text-sm text-foreground outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/25';

const labelClass = 'mb-1 block text-sm font-medium text-muted';

export default function AdminEnrollment({
    users,
    roles,
    enrollmentStatuses,
    credentialChannels,
    geography,
    filters,
    scopeLabel,
    canManage,
}: Props) {
    const page = usePage<SharedProps>();
    const [showModal, setShowModal] = useState(false);
    const [editing, setEditing] = useState<EnrolledUser | null>(null);
    const [form, setForm] = useState<FormState>(emptyForm);
    const [saving, setSaving] = useState(false);
    const [busyId, setBusyId] = useState<number | null>(null);
    const [localError, setLocalError] = useState<string | null>(null);
    const [confirmAction, setConfirmAction] = useState<{
        title: string;
        description: string;
        confirmLabel: string;
        action: () => Promise<void>;
    } | null>(null);
    const [search, setSearch] = useState(filters.search);
    const [pollingUnits, setPollingUnits] = useState<GeoRow[]>([]);
    const [step, setStep] = useState<0 | 1 | 2>(0);

    const urlObj = new URL(page.url, window.location.origin);

    const navigate = (params: Record<string, string>) => {
        router.get(urlObj.pathname, params, { preserveScroll: true, preserveState: true });
    };

    const setFilter = (key: string, value: string) => {
        const params = Object.fromEntries(urlObj.searchParams.entries());
        if (value) params[key] = value;
        else delete params[key];
        delete params['page'];
        navigate(params);
    };

    const lgaOptions = useMemo(
        () =>
            form.state_id
                ? geography.lgas.filter((l) => String(l.state_id) === form.state_id)
                : geography.lgas,
        [geography.lgas, form.state_id],
    );

    const wardOptions = useMemo(
        () =>
            form.lga_id ? geography.wards.filter((w) => String(w.lga_id) === form.lga_id) : geography.wards,
        [geography.wards, form.lga_id],
    );

    const selectedRole = roles.find((r) => r.value === form.role);
    const needsPlacement = selectedRole?.placed ?? false;

    const openCreate = () => {
        setEditing(null);
        setForm({ ...emptyForm, state_id: filters.state_id, lga_id: filters.lga_id, ward_id: filters.ward_id });
        setPollingUnits([]);
        setStep(0);
        setShowModal(true);
    };

    const openEdit = (user: EnrolledUser) => {
        setEditing(user);
        setForm({
            ...emptyForm,
            first_name: user.full_name.split(' ')[0] ?? '',
            middle_name: '',
            surname: user.full_name.split(' ').slice(1).join(' '),
            email: user.email,
            phone: user.phone ?? '',
            whatsapp_phone: user.whatsapp_phone ?? '',
            role: user.role,
            state_id: user.state ? String(user.state.id) : '',
            lga_id: user.lga ? String(user.lga.id) : '',
            ward_id: user.ward ? String(user.ward.id) : '',
            polling_unit_id: user.polling_unit ? String(user.polling_unit.id) : '',
            supervisor_id: user.supervisor ? String(user.supervisor.id) : '',
            staff_id: user.staff_id ?? '',
            designation: user.designation ?? '',
            enrollment_status: user.enrollment_status,
        });
        setPollingUnits([]);
        setStep(0);
        setShowModal(true);
    };

    const loadPollingUnits = async (wardId: string) => {
        if (!wardId) {
            setPollingUnits([]);
            return;
        }
        try {
            const res = await api.get<{ data: GeoRow[] }>(
                `/admin/geography?level=polling_units&parent_id=${wardId}`,
            );
            setPollingUnits(res.data ?? []);
        } catch {
            setPollingUnits([]);
        }
    };

    const handleSubmit = async (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        setSaving(true);

        const payload: Record<string, unknown> = { ...form };
        for (const key of [
            'state_id',
            'lga_id',
            'ward_id',
            'polling_unit_id',
            'supervisor_id',
            'party_id',
        ] as const) {
            const value = payload[key];
            payload[key] = value === '' || value === undefined ? null : Number(value);
        }
        for (const key of Object.keys(payload)) {
            if (payload[key] === '') payload[key] = null;
        }
        if (!payload['password']) delete payload['password'];

        try {
            if (editing) {
                await api.put(`/admin/enrollment/${editing.id}`, payload);
            } else {
                await api.post('/admin/enrollment', payload);
            }
            setShowModal(false);
            router.reload({ only: ['users'] });
        } catch (err) {
            setLocalError(errorMessage(err, 'Failed to save enrollment.'));
        } finally {
            setSaving(false);
        }
    };

    const reissue = (user: EnrolledUser) => {
        setConfirmAction({
            title: `Reissue credentials for ${user.full_name}?`,
            description: 'A new temporary password will be generated. Share it securely with the officer.',
            confirmLabel: 'Reissue credentials',
            action: async () => {
                setBusyId(user.id);
                setLocalError(null);
                try {
                    await api.post(`/admin/enrollment/${user.id}/credentials`);
                    router.reload({ only: ['users'] });
                } catch (err) {
                    setLocalError(errorMessage(err, 'Failed to reissue credentials.'));
                } finally {
                    setBusyId(null);
                }
            },
        });
    };

    const toggleStatus = async (user: EnrolledUser) => {
        setBusyId(user.id);
        try {
            await api.post(`/admin/enrollment/${user.id}/status`);
            router.reload({ only: ['users'] });
        } catch (err) {
            setLocalError(errorMessage(err, 'Failed to change status.'));
        } finally {
            setBusyId(null);
        }
    };

    const remove = (user: EnrolledUser) => {
        setConfirmAction({
            title: `Remove ${user.full_name} from the system?`,
            description: 'This removes the enrolled person and their console access. This cannot be undone.',
            confirmLabel: 'Remove user',
            action: async () => {
                setBusyId(user.id);
                setLocalError(null);
                try {
                    await api.del(`/admin/enrollment/${user.id}`);
                    router.reload({ only: ['users'] });
                } catch (err) {
                    setLocalError(errorMessage(err, 'Failed to remove user.'));
                } finally {
                    setBusyId(null);
                }
            },
        });
    };

    const activeFilters = [
        filters.role,
        filters.state_id,
        filters.lga_id,
        filters.ward_id,
        filters.enrollment_status,
        filters.search,
    ].filter(Boolean).length;

    return (
        <AdminLayout title="Enrollment">
            <Head title="Agent Enrollment" />

            {localError && (
                <div className="mb-4 rounded-xl border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger">{localError}</div>
            )}

            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex items-center gap-3">
                    <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary/10">
                        <UserPlus className="h-6 w-6 text-primary" aria-hidden="true" />
                    </span>
                    <div>
                        <h1 className="text-2xl font-bold text-foreground">Enrollment</h1>
                        <p className="text-sm text-muted">
                            {numberFormatter.format(users.total)} people enrolled · scope: {scopeLabel}
                        </p>
                    </div>
                </div>
                {canManage && (
                    <Button onClick={openCreate} className="flex items-center gap-2">
                        <Plus className="h-4 w-4" aria-hidden="true" />
                        Enroll person
                    </Button>
                )}
            </div>

            <div className="mt-6 flex flex-wrap items-end gap-2">
                <div className="relative w-full sm:w-64">
                    <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
                    <Input
                        value={search}
                        onChange={(e) => {
                            setSearch(e.target.value);
                            setFilter('search', e.target.value);
                        }}
                        placeholder="Name, email, phone, staff ID..."
                        className="w-full pl-9"
                    />
                </div>
                <select
                    value={filters.role}
                    onChange={(e) => setFilter('role', e.target.value)}
                    className="rounded-xl border border-border/70 bg-input/80 px-3 backdrop-blur-md py-2.5 text-sm text-foreground outline-none focus:border-primary"
                >
                    <option value="">All roles</option>
                    {roles.map((r) => (
                        <option key={r.value} value={r.value}>{r.label}</option>
                    ))}
                </select>
                <select
                    value={filters.state_id}
                    onChange={(e) => {
                        setFilter('state_id', e.target.value);
                        setFilter('lga_id', '');
                        setFilter('ward_id', '');
                    }}
                    className="rounded-xl border border-border/70 bg-input/80 px-3 backdrop-blur-md py-2.5 text-sm text-foreground outline-none focus:border-primary"
                >
                    <option value="">All states</option>
                    {geography.states.map((s) => (
                        <option key={s.id} value={s.id}>{s.name}</option>
                    ))}
                </select>
                <select
                    value={filters.enrollment_status}
                    onChange={(e) => setFilter('enrollment_status', e.target.value)}
                    className="rounded-xl border border-border/70 bg-input/80 px-3 backdrop-blur-md py-2.5 text-sm text-foreground outline-none focus:border-primary"
                >
                    <option value="">All enrollment states</option>
                    {enrollmentStatuses.map((s) => (
                        <option key={s.value} value={s.value}>{s.label}</option>
                    ))}
                </select>
                {activeFilters > 0 && (
                    <Button variant="ghost" size="sm" onClick={() => router.get(urlObj.pathname, {})}>
                        Clear
                    </Button>
                )}
            </div>

            {users.data.length === 0 ? (
                <div className="glass mt-4 rounded-3xl p-10 text-center">
                    <UserRound className="mx-auto size-10 text-muted" aria-hidden="true" />
                    <h3 className="mt-4 text-base font-semibold">Nobody enrolled yet.</h3>
                    <p className="mx-auto mt-2 max-w-md text-sm leading-relaxed text-muted">
                        Enroll agents and officers with their full profile and geographic placement.
                    </p>
                </div>
            ) : (
                <>
                    <div className="glass-card mt-4 overflow-hidden rounded-3xl">
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[1080px] text-left text-sm">
                                <thead className="bg-foreground/[0.02]">
                                    <tr>
                                        <th className="px-5 py-3 font-medium text-muted">Person</th>
                                        <th className="px-5 py-3 font-medium text-muted">Role</th>
                                        <th className="px-5 py-3 font-medium text-muted">Placement</th>
                                        <th className="px-5 py-3 font-medium text-muted">Supervisor</th>
                                        <th className="px-5 py-3 font-medium text-muted">Enrollment</th>
                                        {canManage && (
                                            <th className="px-5 py-3 text-right font-medium text-muted">Actions</th>
                                        )}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border/50">
                                    {users.data.map((u) => (
                                        <tr key={u.id} className="transition hover:bg-foreground/[0.025]">
                                            <td className="px-5 py-3">
                                                <div className="flex items-center gap-3">
                                                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-bold text-primary">
                                                        {u.initials}
                                                    </span>
                                                    <div className="min-w-0">
                                                        <p className="truncate font-medium">{u.full_name}</p>
                                                        <p className="truncate text-xs text-muted">{u.email}</p>
                                                        {u.phone && (
                                                            <a
                                                                href={`tel:${u.phone.replace(/[^\d+]/g, '')}`}
                                                                className="inline-flex items-center gap-1 text-xs font-medium text-primary"
                                                            >
                                                                <Phone className="h-3 w-3" />
                                                                {u.phone}
                                                            </a>
                                                        )}
                                                    </div>
                                                </div>
                                            </td>
                                            <td className="px-5 py-3">
                                                <Badge tone={roleTone[u.role] ?? 'neutral'} size="sm">
                                                    {u.role_label}
                                                </Badge>
                                                {u.staff_id && (
                                                    <p className="mt-1 font-mono text-[11px] text-muted">
                                                        {u.staff_id}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-5 py-3 text-xs text-muted">
                                                <div className="space-y-0.5">
                                                    <p className="flex items-center gap-1">
                                                        <MapPin className="h-3 w-3 shrink-0" />
                                                        {[u.state?.name, u.lga?.name, u.ward?.name, u.polling_unit?.name]
                                                            .filter(Boolean)
                                                            .join(' › ') || 'Unplaced'}
                                                    </p>
                                                </div>
                                            </td>
                                            <td className="px-5 py-3 text-xs text-muted">
                                                {u.supervisor?.name ?? '—'}
                                            </td>
                                            <td className="px-5 py-3">
                                                <div className="flex flex-col gap-1">
                                                    <Badge
                                                        tone={enrollmentTone[u.enrollment_status] ?? 'neutral'}
                                                        size="sm"
                                                    >
                                                        {u.enrollment_status_label}
                                                    </Badge>
                                                    <Badge
                                                        tone={u.status === 'active' ? 'success' : 'danger'}
                                                        size="sm"
                                                    >
                                                        {u.status_label}
                                                    </Badge>
                                                </div>
                                            </td>
                                            {canManage && (
                                                <td className="px-5 py-3">
                                                    <div className="flex items-center justify-end gap-1">
                                                        <Button size="sm" variant="ghost" onClick={() => openEdit(u)}>
                                                            Edit
                                                        </Button>
                                                        <Button
                                                            size="sm"
                                                            variant="ghost"
                                                            disabled={busyId === u.id}
                                                            onClick={() => void reissue(u)}
                                                            title="Reissue credentials"
                                                        >
                                                            <KeyRound className="h-3.5 w-3.5" />
                                                        </Button>
                                                        <Button
                                                            size="sm"
                                                            variant="ghost"
                                                            disabled={busyId === u.id}
                                                            onClick={() => void toggleStatus(u)}
                                                        >
                                                            {u.status === 'active' ? 'Suspend' : 'Activate'}
                                                        </Button>
                                                        <Button
                                                            size="sm"
                                                            variant="ghost"
                                                            disabled={busyId === u.id}
                                                            onClick={() => void remove(u)}
                                                        >
                                                            Remove
                                                        </Button>
                                                    </div>
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {users.last_page > 1 && (
                        <div className="mt-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <p className="text-sm text-muted">
                                Showing {users.from} to {users.to} of {numberFormatter.format(users.total)}
                            </p>
                            <div className="flex gap-2">
                                {users.current_page > 1 && (
                                    <Button
                                        size="sm"
                                        variant="secondary"
                                        onClick={() => {
                                            const params = Object.fromEntries(urlObj.searchParams.entries());
                                            params['page'] = String(users.current_page - 1);
                                            navigate(params);
                                        }}
                                    >
                                        <ArrowLeft className="size-3.5" /> Previous
                                    </Button>
                                )}
                                {users.current_page < users.last_page && (
                                    <Button
                                        size="sm"
                                        variant="secondary"
                                        onClick={() => {
                                            const params = Object.fromEntries(urlObj.searchParams.entries());
                                            params['page'] = String(users.current_page + 1);
                                            navigate(params);
                                        }}
                                    >
                                        Next <ArrowRight className="size-3.5" />
                                    </Button>
                                )}
                            </div>
                        </div>
                    )}
                </>
            )}

            {showModal && (
                <div className="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto p-4">
                    <div
                        className="fixed inset-0 bg-black/50 backdrop-blur-sm"
                        onClick={() => setShowModal(false)}
                    />
                    <div className="relative my-4 w-full max-w-2xl">
                        <div className="glass rounded-3xl p-6">
                            <div className="mb-4 flex items-start justify-between">
                                <div>
                                    <h2 className="text-lg font-semibold">
                                        {editing ? 'Edit enrollment' : 'Enroll person'}
                                    </h2>
                                    <p className="text-xs text-muted">
                                        Identity → placement → credentials. All fields marked * are required.
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setShowModal(false)}
                                    className="rounded-full p-1.5 text-muted transition hover:bg-foreground/5"
                                    aria-label="Close"
                                >
                                    <X className="h-4 w-4" />
                                </button>
                            </div>

                            {/* Stepper */}
                            <div className="mb-5 flex items-center gap-2">
                                {['Identity', 'Placement', 'Access'].map((label, index) => (
                                    <button
                                        key={label}
                                        type="button"
                                        onClick={() => setStep(index as 0 | 1 | 2)}
                                        className={`flex-1 rounded-xl border px-3 py-2 text-xs font-semibold transition ${
                                            step === index
                                                ? 'border-primary bg-primary/10 text-primary'
                                                : 'border-border bg-card text-muted hover:bg-foreground/5'
                                        }`}
                                    >
                                        {index + 1}. {label}
                                    </button>
                                ))}
                            </div>

                            <form onSubmit={handleSubmit} className="space-y-4">
                                {step === 0 && (
                                    <>
                                        <div className="grid gap-4 sm:grid-cols-3">
                                            <div>
                                                <label className={labelClass}>First name *</label>
                                                <Input
                                                    value={form.first_name}
                                                    onChange={(e) => setForm({ ...form, first_name: e.target.value })}
                                                    required
                                                    className="w-full"
                                                />
                                            </div>
                                            <div>
                                                <label className={labelClass}>Middle name</label>
                                                <Input
                                                    value={form.middle_name}
                                                    onChange={(e) => setForm({ ...form, middle_name: e.target.value })}
                                                    className="w-full"
                                                />
                                            </div>
                                            <div>
                                                <label className={labelClass}>Surname *</label>
                                                <Input
                                                    value={form.surname}
                                                    onChange={(e) => setForm({ ...form, surname: e.target.value })}
                                                    required
                                                    className="w-full"
                                                />
                                            </div>
                                        </div>

                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div>
                                                <label className={labelClass}>Email *</label>
                                                <Input
                                                    type="email"
                                                    value={form.email}
                                                    onChange={(e) => setForm({ ...form, email: e.target.value })}
                                                    required
                                                    className="w-full"
                                                />
                                            </div>
                                            <div>
                                                <label className={labelClass}>Primary phone *</label>
                                                <Input
                                                    type="tel"
                                                    value={form.phone}
                                                    onChange={(e) => setForm({ ...form, phone: e.target.value })}
                                                    placeholder="+234 800 000 0000"
                                                    required
                                                    className="w-full"
                                                />
                                            </div>
                                            <div>
                                                <label className={labelClass}>Alternate phone</label>
                                                <Input
                                                    type="tel"
                                                    value={form.alternate_phone}
                                                    onChange={(e) =>
                                                        setForm({ ...form, alternate_phone: e.target.value })
                                                    }
                                                    className="w-full"
                                                />
                                            </div>
                                            <div>
                                                <label className={labelClass}>WhatsApp number</label>
                                                <Input
                                                    type="tel"
                                                    value={form.whatsapp_phone}
                                                    onChange={(e) =>
                                                        setForm({ ...form, whatsapp_phone: e.target.value })
                                                    }
                                                    className="w-full"
                                                />
                                            </div>
                                            <div>
                                                <label className={labelClass}>Gender</label>
                                                <select
                                                    value={form.gender}
                                                    onChange={(e) => setForm({ ...form, gender: e.target.value })}
                                                    className={selectClass}
                                                >
                                                    <option value="">Not specified</option>
                                                    <option value="male">Male</option>
                                                    <option value="female">Female</option>
                                                    <option value="other">Other</option>
                                                </select>
                                            </div>
                                            <div>
                                                <label className={labelClass}>Date of birth</label>
                                                <Input
                                                    type="date"
                                                    value={form.date_of_birth}
                                                    onChange={(e) =>
                                                        setForm({ ...form, date_of_birth: e.target.value })
                                                    }
                                                    className="w-full"
                                                />
                                            </div>
                                            <div>
                                                <label className={labelClass}>NIN (11 digits)</label>
                                                <Input
                                                    value={form.nin}
                                                    onChange={(e) => setForm({ ...form, nin: e.target.value })}
                                                    maxLength={11}
                                                    className="w-full font-mono"
                                                />
                                            </div>
                                            <div>
                                                <label className={labelClass}>PVC number</label>
                                                <Input
                                                    value={form.pvc_number}
                                                    onChange={(e) => setForm({ ...form, pvc_number: e.target.value })}
                                                    className="w-full font-mono"
                                                />
                                            </div>
                                            <div>
                                                <label className={labelClass}>Staff ID</label>
                                                <Input
                                                    value={form.staff_id}
                                                    onChange={(e) => setForm({ ...form, staff_id: e.target.value })}
                                                    placeholder="PRP-AG-0001"
                                                    className="w-full font-mono"
                                                />
                                            </div>
                                            <div>
                                                <label className={labelClass}>Designation</label>
                                                <Input
                                                    value={form.designation}
                                                    onChange={(e) => setForm({ ...form, designation: e.target.value })}
                                                    placeholder="Polling Unit Agent"
                                                    className="w-full"
                                                />
                                            </div>
                                        </div>

                                        <div className="rounded-2xl border border-border/60 p-4">
                                            <p className="mb-3 text-xs font-semibold uppercase tracking-wider text-muted">
                                                Residential address
                                            </p>
                                            <div className="grid gap-4 sm:grid-cols-2">
                                                <div className="sm:col-span-2">
                                                    <label className={labelClass}>Street address</label>
                                                    <Input
                                                        value={form.address_line}
                                                        onChange={(e) =>
                                                            setForm({ ...form, address_line: e.target.value })
                                                        }
                                                        placeholder="12 Ahmadu Bello Way"
                                                        className="w-full"
                                                    />
                                                </div>
                                                <div>
                                                    <label className={labelClass}>City / town</label>
                                                    <Input
                                                        value={form.city}
                                                        onChange={(e) => setForm({ ...form, city: e.target.value })}
                                                        className="w-full"
                                                    />
                                                </div>
                                                <div>
                                                    <label className={labelClass}>State of residence</label>
                                                    <Input
                                                        value={form.address_state}
                                                        onChange={(e) =>
                                                            setForm({ ...form, address_state: e.target.value })
                                                        }
                                                        className="w-full"
                                                    />
                                                </div>
                                                <div>
                                                    <label className={labelClass}>Postal code</label>
                                                    <Input
                                                        value={form.postal_code}
                                                        onChange={(e) =>
                                                            setForm({ ...form, postal_code: e.target.value })
                                                        }
                                                        className="w-full"
                                                    />
                                                </div>
                                            </div>
                                        </div>

                                        <div className="rounded-2xl border border-border/60 p-4">
                                            <p className="mb-3 text-xs font-semibold uppercase tracking-wider text-muted">
                                                Emergency contact
                                            </p>
                                            <div className="grid gap-4 sm:grid-cols-3">
                                                <div>
                                                    <label className={labelClass}>Name</label>
                                                    <Input
                                                        value={form.emergency_contact_name}
                                                        onChange={(e) =>
                                                            setForm({ ...form, emergency_contact_name: e.target.value })
                                                        }
                                                        className="w-full"
                                                    />
                                                </div>
                                                <div>
                                                    <label className={labelClass}>Phone</label>
                                                    <Input
                                                        type="tel"
                                                        value={form.emergency_contact_phone}
                                                        onChange={(e) =>
                                                            setForm({ ...form, emergency_contact_phone: e.target.value })
                                                        }
                                                        className="w-full"
                                                    />
                                                </div>
                                                <div>
                                                    <label className={labelClass}>Relationship</label>
                                                    <Input
                                                        value={form.emergency_contact_relationship}
                                                        onChange={(e) =>
                                                            setForm({
                                                                ...form,
                                                                emergency_contact_relationship: e.target.value,
                                                            })
                                                        }
                                                        placeholder="Spouse, sibling..."
                                                        className="w-full"
                                                    />
                                                </div>
                                            </div>
                                        </div>
                                    </>
                                )}

                                {step === 1 && (
                                    <>
                                        <div>
                                            <label className={labelClass}>Role *</label>
                                            <select
                                                value={form.role}
                                                onChange={(e) => setForm({ ...form, role: e.target.value })}
                                                className={selectClass}
                                            >
                                                {roles.map((r) => (
                                                    <option key={r.value} value={r.value}>
                                                        {r.label}
                                                        {r.placed ? '' : ' (national)'}
                                                    </option>
                                                ))}
                                            </select>
                                            <p className="mt-1 text-xs text-muted">
                                                {needsPlacement
                                                    ? 'This role is placed in the geography tree — pick state, LGA, ward and polling unit.'
                                                    : 'This role operates nationally; placement is optional.'}
                                            </p>
                                        </div>

                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div>
                                                <label className={labelClass}>State</label>
                                                <select
                                                    value={form.state_id}
                                                    onChange={(e) => {
                                                        setForm({
                                                            ...form,
                                                            state_id: e.target.value,
                                                            lga_id: '',
                                                            ward_id: '',
                                                            polling_unit_id: '',
                                                        });
                                                        setPollingUnits([]);
                                                    }}
                                                    className={selectClass}
                                                >
                                                    <option value="">Select state</option>
                                                    {geography.states.map((s) => (
                                                        <option key={s.id} value={s.id}>{s.name}</option>
                                                    ))}
                                                </select>
                                            </div>
                                            <div>
                                                <label className={labelClass}>Local government</label>
                                                <select
                                                    value={form.lga_id}
                                                    onChange={(e) => {
                                                        setForm({
                                                            ...form,
                                                            lga_id: e.target.value,
                                                            ward_id: '',
                                                            polling_unit_id: '',
                                                        });
                                                        setPollingUnits([]);
                                                    }}
                                                    className={selectClass}
                                                    disabled={!form.state_id && geography.lgas.length > 200}
                                                >
                                                    <option value="">Select LGA</option>
                                                    {lgaOptions.map((l) => (
                                                        <option key={l.id} value={l.id}>{l.name}</option>
                                                    ))}
                                                </select>
                                            </div>
                                            <div>
                                                <label className={labelClass}>Ward</label>
                                                <select
                                                    value={form.ward_id}
                                                    onChange={(e) => {
                                                        setForm({
                                                            ...form,
                                                            ward_id: e.target.value,
                                                            polling_unit_id: '',
                                                        });
                                                        void loadPollingUnits(e.target.value);
                                                    }}
                                                    className={selectClass}
                                                >
                                                    <option value="">Select ward</option>
                                                    {wardOptions.map((w) => (
                                                        <option key={w.id} value={w.id}>{w.name}</option>
                                                    ))}
                                                </select>
                                            </div>
                                            <div>
                                                <label className={labelClass}>Polling unit</label>
                                                <select
                                                    value={form.polling_unit_id}
                                                    onChange={(e) =>
                                                        setForm({ ...form, polling_unit_id: e.target.value })
                                                    }
                                                    className={selectClass}
                                                    onFocus={() => {
                                                        if (pollingUnits.length === 0 && form.ward_id) {
                                                            void loadPollingUnits(form.ward_id);
                                                        }
                                                    }}
                                                >
                                                    <option value="">Select polling unit</option>
                                                    {pollingUnits.map((p) => (
                                                        <option key={p.id} value={p.id}>{p.name}</option>
                                                    ))}
                                                </select>
                                            </div>
                                        </div>

                                        <div>
                                            <label className={labelClass}>Supervisor</label>
                                            <select
                                                value={form.supervisor_id}
                                                onChange={(e) =>
                                                    setForm({ ...form, supervisor_id: e.target.value })
                                                }
                                                className={selectClass}
                                            >
                                                <option value="">Auto-assign from placement</option>
                                                {geography.supervisors.map((s) => (
                                                    <option key={s.id} value={s.id}>{s.name}</option>
                                                ))}
                                            </select>
                                            <p className="mt-1 text-xs text-muted">
                                                Leave blank to auto-link to the head of the level above.
                                            </p>
                                        </div>

                                        <div>
                                            <label className={labelClass}>Notes</label>
                                            <textarea
                                                value={form.notes}
                                                onChange={(e) => setForm({ ...form, notes: e.target.value })}
                                                rows={3}
                                                className="w-full rounded-xl border border-border bg-input px-3.5 py-2.5 text-sm text-foreground outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/25"
                                                placeholder="Any relevant enrollment notes"
                                            />
                                        </div>
                                    </>
                                )}

                                {step === 2 && (
                                    <>
                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div>
                                                <label className={labelClass}>Credential delivery</label>
                                                <select
                                                    value={form.credential_channel}
                                                    onChange={(e) =>
                                                        setForm({ ...form, credential_channel: e.target.value })
                                                    }
                                                    className={selectClass}
                                                >
                                                    {credentialChannels.map((c) => (
                                                        <option key={c.value} value={c.value}>{c.label}</option>
                                                    ))}
                                                </select>
                                            </div>
                                            <div>
                                                <label className={labelClass}>Enrollment status</label>
                                                <select
                                                    value={form.enrollment_status}
                                                    onChange={(e) =>
                                                        setForm({ ...form, enrollment_status: e.target.value })
                                                    }
                                                    className={selectClass}
                                                >
                                                    {enrollmentStatuses.map((s) => (
                                                        <option key={s.value} value={s.value}>{s.label}</option>
                                                    ))}
                                                </select>
                                            </div>
                                            <div className="sm:col-span-2">
                                                <label className={labelClass}>
                                                    Initial password {editing ? '(leave blank to keep)' : '(auto-generated if blank)'}
                                                </label>
                                                <Input
                                                    type="text"
                                                    value={form.password}
                                                    onChange={(e) => setForm({ ...form, password: e.target.value })}
                                                    placeholder="Minimum 8 characters"
                                                    className="w-full font-mono"
                                                />
                                            </div>
                                        </div>

                                        <div className="rounded-2xl border border-border/60 bg-foreground/[0.03] p-4">
                                            <p className="text-xs font-semibold uppercase tracking-wider text-muted">
                                                Review
                                            </p>
                                            <dl className="mt-2 grid gap-x-4 gap-y-1.5 text-sm sm:grid-cols-2">
                                                <div className="flex justify-between gap-2">
                                                    <dt className="text-muted">Name</dt>
                                                    <dd className="truncate font-medium">
                                                        {[form.first_name, form.middle_name, form.surname]
                                                            .filter(Boolean)
                                                            .join(' ') || '—'}
                                                    </dd>
                                                </div>
                                                <div className="flex justify-between gap-2">
                                                    <dt className="text-muted">Role</dt>
                                                    <dd className="font-medium">{selectedRole?.label}</dd>
                                                </div>
                                                <div className="flex justify-between gap-2">
                                                    <dt className="text-muted">Phone</dt>
                                                    <dd className="font-medium">{form.phone || '—'}</dd>
                                                </div>
                                                <div className="flex justify-between gap-2">
                                                    <dt className="text-muted">Placement</dt>
                                                    <dd className="truncate font-medium">
                                                        {[
                                                            geography.states.find((s) => String(s.id) === form.state_id)?.name,
                                                            lgaOptions.find((l) => String(l.id) === form.lga_id)?.name,
                                                            wardOptions.find((w) => String(w.id) === form.ward_id)?.name,
                                                            pollingUnits.find((p) => String(p.id) === form.polling_unit_id)?.name,
                                                        ]
                                                            .filter(Boolean)
                                                            .join(' › ') || 'National / unplaced'}
                                                    </dd>
                                                </div>
                                            </dl>
                                        </div>
                                    </>
                                )}

                                <div className="flex items-center justify-between gap-2 pt-2">
                                    <div className="flex gap-2">
                                        {step > 0 && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                onClick={() => setStep((s) => (s - 1) as 0 | 1 | 2)}
                                            >
                                                Back
                                            </Button>
                                        )}
                                    </div>
                                    <div className="flex gap-2">
                                        <Button type="button" variant="ghost" onClick={() => setShowModal(false)}>
                                            Cancel
                                        </Button>
                                        {step < 2 ? (
                                            <Button
                                                type="button"
                                                onClick={() => setStep((s) => (s + 1) as 0 | 1 | 2)}
                                            >
                                                Continue
                                            </Button>
                                        ) : (
                                            <Button type="submit" disabled={saving}>
                                                {saving
                                                    ? 'Saving...'
                                                    : editing
                                                      ? 'Save changes'
                                                      : 'Enroll person'}
                                            </Button>
                                        )}
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            )}

            <ConfirmDialog
                open={confirmAction !== null}
                title={confirmAction?.title ?? ''}
                description={confirmAction?.description ?? ''}
                confirmLabel={confirmAction?.confirmLabel ?? 'Confirm'}
                busy={busyId !== null}
                onCancel={() => setConfirmAction(null)}
                onConfirm={async () => {
                    const action = confirmAction;
                    setConfirmAction(null);
                    if (action) await action.action();
                }}
            />
        </AdminLayout>
    );
}
