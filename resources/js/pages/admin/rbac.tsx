import { Head, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import AdminLayout from '@/layouts/AdminLayout';
import { api, errorMessage } from '@/lib/api';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Select } from '@/components/ui/Select';
import { Badge } from '@/components/ui/Badge';
import {
    KeyRound,
    ShieldCheck,
    Users,
    Plus,
    Trash2,
    RefreshCw,
    Lock,
    CheckCircle2,
    Cpu,
    UserX,
    UserCheck,
    Slash,
    UserCog,
    Clock,
    CalendarClock,
    RotateCcw,
} from 'lucide-react';
import type { SharedProps } from '@/types';

type RoleRow = {
    role: string;
    label: string;
    permissions: string[];
    denied_permissions: string[];
    user_count: number;
    is_core: boolean;
    is_custom: boolean;
    is_retired: boolean;
    landing: string;
};

type MatrixData = {
    data: RoleRow[];
    denied: { role: string; permissions: string[] }[];
};

type PermissionItem = {
    value: string;
    label: string;
    module: string;
};

type UserItem = {
    id: number;
    name: string;
    email: string;
    role: string;
    role_label: string;
    role_expires_at: string | null;
    role_expired: boolean;
    status: string;
    status_label: string;
    party: { name: string; acronym: string } | null;
};

type UserOverride = {
    permission: string;
    granted: boolean;
    granted_by: number | null;
    note: string | null;
    expires_at: string | null;
    expired: boolean;
};

type UserAccess = {
    overrides: UserOverride[];
    role_permissions: string[];
    role: string | null;
    role_label: string | null;
    role_expires_at: string | null;
    role_expired: boolean;
};

const toLocalInput = (value: string | null): string => {
    if (!value) return '';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '';
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
};

const toIsoOrNull = (value: string): string | null =>
    value ? new Date(value).toISOString() : null;

const formatExpiry = (value: string | null): string => {
    if (!value) return 'Permanent';
    return new Date(value).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
};

export default function AdminRbac() {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const userPermissions = auth?.permissions ?? [];
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const can = (permission: string) => isSuperAdmin || userPermissions.includes(permission);

    const [tab, setTab] = useState<'matrix' | 'users'>('matrix');
    const [selectedRole, setSelectedRole] = useState<string | null>(null);
    const [matrix, setMatrix] = useState<MatrixData | null>(null);
    const [catalog, setCatalog] = useState<PermissionItem[]>([]);
    const [users, setUsers] = useState<UserItem[]>([]);
    const [loading, setLoading] = useState(false);
    const [savingKey, setSavingKey] = useState<string | undefined>(undefined);
    const [message, setMessage] = useState<{ kind: 'success' | 'error'; text: string } | null>(null);
    const [createOpen, setCreateOpen] = useState(false);
    const [newRoleName, setNewRoleName] = useState('');
    const [newRoleSlug, setNewRoleSlug] = useState('');
    const [newRolePerms, setNewRolePerms] = useState<string[]>([]);

    const refreshMatrix = useCallback(async () => {
        setLoading(true);
        try {
            const json = await api.get<MatrixData>('/api/admin/rbac/matrix');
            setMatrix(json);
        } catch {
            // silent
        } finally {
            setLoading(false);
        }
    }, []);

    const refreshCatalog = useCallback(async () => {
        try {
            const json = await api.get<{ data: PermissionItem[] }>(
                '/api/admin/rbac/permission-catalog',
            );
            setCatalog(json.data);
        } catch {
            // silent
        }
    }, []);

    const refreshUsers = useCallback(async () => {
        try {
            const json = await api.get<{ data: UserItem[] }>('/api/admin/users');
            setUsers(json.data);
        } catch {
            // silent
        }
    }, []);

    const roles = useMemo(
        () => matrix?.data.map((r) => ({ value: r.role, label: r.label })) ?? [],
        [matrix],
    );

    useEffect(() => {
        if (!can('roles.permissions.manage')) return;
        refreshMatrix();
        refreshCatalog();
        // Runs once on mount; refreshMatrix/refreshCatalog are stable.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [refreshMatrix, refreshCatalog]);

    useEffect(() => {
        if (tab === 'users') refreshUsers();
    }, [tab, refreshUsers]);

    const grant = useCallback(async (role: string, permission: string) => {
        setSavingKey(role + ':' + permission);
        try {
            await api.post('/api/admin/rbac/grant', { role, permission });
            setMessage({ kind: 'success', text: `Granted ${permission} to ${role}` });
            await refreshMatrix();
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to grant permission') });
        } finally {
            setSavingKey(undefined);
        }
    }, [refreshMatrix]);

    const revoke = useCallback(async (role: string, permission: string) => {
        setSavingKey(role + ':' + permission);
        try {
            await api.post('/api/admin/rbac/revoke', { role, permission });
            setMessage({ kind: 'success', text: `Revoked ${permission} from ${role}` });
            await refreshMatrix();
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to revoke permission') });
        } finally {
            setSavingKey(undefined);
        }
    }, [refreshMatrix]);

    const bulkUpdate = useCallback(async (role: string, grant: string[], revoke: string[]) => {
        setSavingKey(role);
        try {
            await api.post('/api/admin/rbac/bulk', { role, grant, revoke });
            setMessage({ kind: 'success', text: `Updated ${role}` });
            await refreshMatrix();
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to update permissions') });
        } finally {
            setSavingKey(undefined);
        }
    }, [refreshMatrix]);

    const createRole = useCallback(async () => {
        if (!newRoleName || !newRoleSlug) return;
        setSavingKey('create');
        try {
            await api.post('/api/admin/rbac/roles', {
                name: newRoleName,
                slug: newRoleSlug,
                permissions: newRolePerms,
            });
            setMessage({ kind: 'success', text: `Created role ${newRoleSlug}` });
            setCreateOpen(false);
            setNewRoleName('');
            setNewRoleSlug('');
            setNewRolePerms([]);
            await refreshMatrix();
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to create role') });
        } finally {
            setSavingKey(undefined);
        }
    }, [newRoleName, newRoleSlug, newRolePerms, refreshMatrix]);

    const deleteRole = useCallback(async (role: string) => {
        if (!confirm(`Delete custom role "${role}"? Users assigned to it will be reassigned.`)) return;
        setSavingKey(role);
        try {
            await api.del(`/api/admin/rbac/roles/${role}`);
            setMessage({ kind: 'success', text: `Deleted role ${role}` });
            setSelectedRole(selectedRole === role ? null : selectedRole);
            await refreshMatrix();
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to delete role') });
        } finally {
            setSavingKey(undefined);
        }
    }, [selectedRole, refreshMatrix]);

    const resetRole = useCallback(async (role: string) => {
        if (!confirm(`Reset built-in role "${role}" to default permissions?`)) return;
        setSavingKey(role);
        try {
            await api.post(`/api/admin/rbac/roles/${role}/reset`);
            setMessage({ kind: 'success', text: `Reset ${role} to defaults` });
            await refreshMatrix();
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to reset role') });
        } finally {
            setSavingKey(undefined);
        }
    }, [refreshMatrix]);

    const toggleAccess = useCallback(async (userId: number) => {
        setSavingKey('user:' + userId);
        try {
            await api.post(`/api/admin/users/${userId}/toggle-access`);
            setMessage({ kind: 'success', text: 'User access updated' });
            await refreshUsers();
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to update access') });
        } finally {
            setSavingKey(undefined);
        }
    }, [refreshUsers]);

    const assignRole = useCallback(async (userId: number, role: string) => {
        setSavingKey('user:' + userId);
        try {
            await api.post(`/api/admin/users/${userId}/assign-role`, { user_id: userId, role });
            setMessage({ kind: 'success', text: 'Role assigned' });
            await refreshUsers();
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to assign role') });
        } finally {
            setSavingKey(undefined);
        }
    }, [refreshUsers]);

    const [accessUser, setAccessUser] = useState<UserItem | null>(null);
    const [access, setAccess] = useState<UserAccess | null>(null);
    const [accessLoading, setAccessLoading] = useState(false);
    const [accessBusy, setAccessBusy] = useState(false);
    const [roleDraft, setRoleDraft] = useState('');
    const [roleExpiryDraft, setRoleExpiryDraft] = useState('');
    const [permSelections, setPermSelections] = useState<string[]>([]);
    const [permExpiryDraft, setPermExpiryDraft] = useState('');
    const [permNoteDraft, setPermNoteDraft] = useState('');

    const loadAccess = useCallback(async (user: UserItem) => {
        setAccessLoading(true);
        try {
            const json = await api.get<UserAccess>(`/api/admin/users/${user.id}/permissions`);
            setAccess(json);
            setRoleDraft(json.role ?? '');
            setRoleExpiryDraft(toLocalInput(json.role_expires_at));
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to load user access') });
            setAccessUser(null);
        } finally {
            setAccessLoading(false);
        }
    }, []);

    const openAccess = useCallback((user: UserItem) => {
        setAccessUser(user);
        setAccess(null);
        setPermSelections([]);
        setPermExpiryDraft('');
        setPermNoteDraft('');
        void loadAccess(user);
    }, [loadAccess]);

    const closeAccess = useCallback(() => {
        setAccessUser(null);
        setAccess(null);
        setAccessBusy(false);
    }, []);

    const refreshAccess = useCallback(async () => {
        if (!accessUser) return;
        const json = await api.get<UserAccess>(`/api/admin/users/${accessUser.id}/permissions`);
        setAccess(json);
        setRoleDraft(json.role ?? '');
        setRoleExpiryDraft(toLocalInput(json.role_expires_at));
        await refreshUsers();
    }, [accessUser, refreshUsers]);

    const saveRoleAccess = useCallback(async () => {
        if (!accessUser) return;
        setAccessBusy(true);
        try {
            await api.post(`/api/admin/users/${accessUser.id}/assign-role`, {
                role: roleDraft,
                expires_at: toIsoOrNull(roleExpiryDraft),
            });
            setMessage({ kind: 'success', text: `Role access updated for ${accessUser.name}` });
            await refreshAccess();
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to update role access') });
        } finally {
            setAccessBusy(false);
        }
    }, [accessUser, roleDraft, roleExpiryDraft, refreshAccess]);

    const revokeRoleAccess = useCallback(async () => {
        if (!accessUser) return;
        if (!confirm(`Immediately revoke role access for ${accessUser.name}?`)) return;
        setAccessBusy(true);
        try {
            await api.post(`/api/admin/users/${accessUser.id}/revoke-role`);
            setMessage({ kind: 'success', text: `Role access revoked for ${accessUser.name}` });
            await refreshAccess();
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to revoke role access') });
        } finally {
            setAccessBusy(false);
        }
    }, [accessUser, refreshAccess]);

    const togglePermissionSelection = useCallback((permission: string, selected: boolean) => {
        setPermSelections((current) =>
            selected
                ? Array.from(new Set([...current, permission]))
                : current.filter((item) => item !== permission),
        );
    }, []);

    const applySelectedPermissions = useCallback(async (deny: boolean) => {
        if (!accessUser || permSelections.length === 0) return;
        setAccessBusy(true);
        try {
            await api.post(
                `/api/admin/users/${accessUser.id}/permissions/${deny ? 'revoke-many' : 'grant-many'}`,
                {
                    permissions: permSelections,
                    note: permNoteDraft || null,
                    ...(deny ? {} : { expires_at: toIsoOrNull(permExpiryDraft) }),
                },
            );
            setMessage({
                kind: 'success',
                text: `${deny ? 'Denied' : 'Granted'} ${permSelections.length} permission(s) for ${accessUser.name}`,
            });
            setPermSelections([]);
            setPermExpiryDraft('');
            setPermNoteDraft('');
            await refreshAccess();
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to update permissions') });
        } finally {
            setAccessBusy(false);
        }
    }, [accessUser, permSelections, permExpiryDraft, permNoteDraft, refreshAccess]);

    const clearSelectedPermissions = useCallback(async () => {
        if (!accessUser || permSelections.length === 0) return;
        setAccessBusy(true);
        try {
            await api.post(`/api/admin/users/${accessUser.id}/permissions/clear-many`, {
                permissions: permSelections,
            });
            setMessage({
                kind: 'success',
                text: `Cleared ${permSelections.length} override(s) for ${accessUser.name}`,
            });
            setPermSelections([]);
            setPermExpiryDraft('');
            setPermNoteDraft('');
            await refreshAccess();
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to clear overrides') });
        } finally {
            setAccessBusy(false);
        }
    }, [accessUser, permSelections, refreshAccess]);

    const clearOverride = useCallback(async (permission: string) => {
        if (!accessUser) return;
        setAccessBusy(true);
        try {
            await api.post(`/api/admin/users/${accessUser.id}/permissions/clear`, { permission });
            setMessage({ kind: 'success', text: `Override cleared for ${permission}` });
            await refreshAccess();
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to clear override') });
        } finally {
            setAccessBusy(false);
        }
    }, [accessUser, refreshAccess]);

    const roleFor = useCallback(
        (role: string) => matrix?.data.find((r) => r.role === role) ?? null,
        [matrix],
    );

    const isLoadingOrSaving = loading || savingKey !== undefined;

    const handleCellClick = (role: string, permission: string) => {
        const row = roleFor(role);
        if (!row) return;
        if (savingKey === role + ':' + permission) return;
        const granted = row.permissions.includes(permission);
        if (granted) revoke(role, permission);
        else grant(role, permission);
    };

    const bulkDiff = useMemo(() => {
        if (!selectedRole || !matrix) return { grant: [] as string[], revoke: [] as string[] };
        const row = matrix.data.find((r) => r.role === selectedRole);
        if (!row) return { grant: [], revoke: [] };
        const selectedSet = new Set(newRolePerms);
        return {
            grant: Array.from(selectedSet).filter((p) => !row.permissions.includes(p)),
            revoke: row.permissions.filter((p) => !selectedSet.has(p)),
        };
    }, [selectedRole, matrix, newRolePerms]);

    return (
        <AdminLayout title="Roles & Permissions">
            <Head title="Roles & Permissions" />

            {message && message.text && (
                <div
                    className={`fixed inset-x-0 top-0 z-50 p-4 text-sm rounded-b-xl shadow-lg border ${
                        message?.kind === 'success'
                            ? 'bg-success/10 text-success border-success/20'
                            : 'bg-danger/10 text-danger border-danger/20'
                    }`}
                >
                    {message.text}
                </div>
            )}

            {!can('roles.permissions.manage') && (
                <div className="mb-6 flex flex-col items-center justify-center rounded-xl border border-border bg-card shadow-sm ring-1 ring-transparent p-12 text-center">
                    <Lock className="mx-auto h-14 w-14 text-muted-foreground mb-4" />
                    <h3 className="text-lg font-medium text-foreground">Access denied</h3>
                    <p className="mt-2 max-w-xs text-sm text-muted-foreground">
                        You do not have permission to manage roles and permissions.
                    </p>
                </div>
            )}

            {can('roles.permissions.manage') && (
                <>
                    <div className="mb-6 flex items-center justify-between">
                        <div>
                            <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">
                                People
                            </p>
                            <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                                Roles & Permissions
                            </h1>
                            <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                                Configure role-based access control. Manage permissions for each role
                                and assign roles to users.
                            </p>
                        </div>
                        <div className="flex gap-2">
                            <Button
                                variant={tab === 'matrix' ? 'primary' : 'secondary'}
                                size="sm"
                                onClick={() => setTab('matrix')}
                                disabled={isLoadingOrSaving}
                            >
                                <ShieldCheck className="h-3 w-3" /> Permission matrix
                            </Button>
                            <Button
                                variant={tab === 'users' ? 'primary' : 'secondary'}
                                size="sm"
                                onClick={() => setTab('users')}
                                disabled={isLoadingOrSaving}
                            >
                                <Users className="h-3 w-3" /> Users
                            </Button>
                        </div>
                    </div>

                    {tab === 'matrix' && (
                        <div className="flex flex-col lg:flex-row gap-6">
                            {/* Sidebar: roles */}
                            <div className="lg:w-72 flex-1 space-y-4">
                                <div className="rounded-xl border border-border bg-card shadow-sm ring-1 ring-transparent overflow-hidden flex flex-col">
                                    <div className="border-b border-border px-4 py-3 flex items-center justify-between">
                                        <h2 className="text-sm font-semibold text-foreground flex items-center gap-2">
                                            <KeyRound className="h-4 w-4" /> Roles
                                        </h2>
                                        {matrix?.data.length && (
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => setCreateOpen(true)}
                                                className="text-xs px-2 py-1"
                                            >
                                                <Plus className="h-3 w-3" /> Create
                                            </Button>
                                        )}
                                    </div>
                                    <div className="p-2 space-y-1">
                                        {matrix?.data.map((role) => (
                                            <button
                                                key={role.role}
                                                onClick={() => setSelectedRole(role.role)}
                                                className={`flex items-center justify-between px-3 py-2 rounded-lg text-sm transition ${
                                                    selectedRole === role.role
                                                        ? 'bg-primary/10 text-primary border border-primary/20'
                                                        : 'hover:bg-muted/50'
                                                }`}
                                            >
                                                <span className="font-medium text-foreground truncate">
                                                    {role.label}
                                                </span>
                                                <Badge
                                                    tone={role.is_core ? 'neutral' : role.is_custom ? 'primary' : 'neutral'}
                                                    size="sm"
                                                >
                                                    {role.role}
                                                </Badge>
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            </div>

                            {/* Detail: matrix */}
                            <div className="flex-1 space-y-4">
                                <div className="rounded-xl border border-border bg-card shadow-sm ring-1 ring-transparent overflow-hidden">
                                    <div className="border-b border-border px-4 py-3 flex items-center justify-between">
                                        <h2 className="text-sm font-semibold text-foreground">
                                            Role Permissions Matrix
                                        </h2>
                                        <div className="flex items-center gap-2">
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={refreshMatrix}
                                                disabled={isLoadingOrSaving}
                                            >
                                                <RefreshCw className={`h-3 w-3 ${loading ? 'animate-spin' : ''}`} />
                                            </Button>
                                            {selectedRole && matrix?.data.find((r) => r.role === selectedRole)?.is_core && (
                                                <Button
                                                    variant="danger"
                                                    size="sm"
                                                    onClick={() => resetRole(selectedRole)}
                                                    disabled={isLoadingOrSaving}
                                                >
                                                    <Slash className="h-3 w-3" /> Reset to defaults
                                                </Button>
                                            )}
                                        </div>
                                    </div>

                                    {loading ? (
                                        <div className="p-8 text-center text-muted-foreground">Loading...</div>
                                    ) : matrix ? (
                                        <div className="overflow-x-auto p-4">
                                            <table className="w-full min-w-[900px] text-sm">
                                                <thead className="bg-muted/50 text-muted-foreground sticky top-0 z-10">
                                                    <tr>
                                                        <th className="px-4 py-3 text-left w-48">Role</th>
                                                        {catalog.map((p) => (
                                                            <th key={p.value} className="px-2 py-3 text-center h-8">
                                                                <button
                                                                    onClick={() => {}}
                                                                    className="flex h-full w-full items-center justify-center gap-1 text-[10px] font-medium text-muted-foreground hover:text-primary transition"
                                                                >
                                                                    {p.module.split('.')[0]}
                                                                    <CheckCircle2 className="h-3 w-3" />
                                                                </button>
                                                            </th>
                                                        ))}
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-border">
                                                    {matrix.data.map((role) => (
                                                        <tr key={role.role} className="hover:bg-muted/30">
                                                            <td className="px-4 py-3">
                                                                <div className="flex items-center gap-2">
                                                                    <ShieldCheck className="h-4 w-4 text-primary" />
                                                                    <span className="font-medium text-foreground truncate">
                                                                        {role.label}
                                                                    </span>
                                                                    {role.is_core && (
                                                                        <Badge tone="neutral" size="sm" className="ml-1">
                                                                            Core
                                                                        </Badge>
                                                                    )}
                                                                    {role.is_custom && (
                                                                        <Badge tone="primary" size="sm" className="ml-1">
                                                                            Custom
                                                                        </Badge>
                                                                    )}
                                                                </div>
                                                            </td>
                                                            {catalog.map((p) => (
                                                                <td key={p.value} className="px-2 py-3 text-center">
                                                                    <button
                                                                        onClick={() => handleCellClick(role.role, p.value)}
                                                                        disabled={isLoadingOrSaving || savingKey === role.role + ':' + p.value}
                                                                        className={`h-6 w-6 rounded-full flex items-center justify-center transition ${
                                                                            role.permissions.includes(p.value)
                                                                                ? 'bg-primary text-primary-foreground'
                                                                                : role.denied_permissions.includes(p.value)
                                                                                    ? 'bg-red-500 text-red-500/20'
                                                                                    : 'bg-muted/50 hover:bg-muted disabled:opacity-60'
                                                                        }`}
                                                                    >
                                                                        {role.permissions.includes(p.value) && (
                                                                            <CheckCircle2 className="h-3 w-3 fill-white" />
                                                                        )}
                                                                    </button>
                                                                </td>
                                                            ))}
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    ) : null}
                                </div>

                                {selectedRole && matrix && (
                                    <div className="rounded-xl border border-border bg-card shadow-sm ring-1 ring-transparent p-4">
                                        <div className="flex items-center justify-between mb-3">
                                            <h3 className="text-sm font-semibold text-foreground">
                                                Bulk permissions for {matrix.data.find((r) => r.role === selectedRole)?.label}
                                            </h3>
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => setNewRolePerms(matrix.data.find((r) => r.role === selectedRole)?.permissions ?? [])}
                                                disabled={isLoadingOrSaving}
                                            >
                                                <UserCheck className="h-3 w-3" /> Load current
                                            </Button>
                                        </div>
                                        <div className="grid gap-2 grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 max-w-[46rem]">
                                            {catalog.map((p) => (
                                                <label
                                                    key={p.value}
                                                    className={`flex items-center gap-2 rounded-lg border px-3 py-2 text-sm transition ${
                                                        newRolePerms.includes(p.value)
                                                            ? 'bg-primary/10 border-primary text-primary'
                                                            : 'bg-input border-border hover:bg-muted/50'
                                                    }`}
                                                >
                                                    <input
                                                        type="checkbox"
                                                        checked={newRolePerms.includes(p.value)}
                                                        onChange={(e) => {
                                                            const checked = e.target.checked;
                                                            setNewRolePerms(
                                                                checked
                                                                    ? [...newRolePerms, p.value]
                                                                    : newRolePerms.filter((x) => x !== p.value),
                                                            );
                                                        }}
                                                        disabled={isLoadingOrSaving}
                                                    />
                                                    <span className="truncate">{p.value}</span>
                                                </label>
                                            ))}
                                        </div>
                                        <div className="mt-3 flex items-center gap-2">
                                            <span className="text-xs text-muted-foreground">
                                                {bulkDiff.grant.length} to grant, {bulkDiff.revoke.length} to revoke
                                            </span>
                                            <Button
                                                variant="primary"
                                                size="sm"
                                                onClick={() =>
                                                    bulkUpdate(selectedRole, bulkDiff.grant, bulkDiff.revoke)
                                                }
                                                disabled={isLoadingOrSaving || (bulkDiff.grant.length === 0 && bulkDiff.revoke.length === 0)}
                                            >
                                                <Cpu className="h-3 w-3" /> Apply bulk changes
                                            </Button>
                                        </div>
                                    </div>
                                )}

                                {selectedRole && matrix && (
                                    <div className="rounded-xl border border-border bg-card shadow-sm ring-1 ring-transparent p-4">
                                        <h3 className="text-sm font-semibold text-foreground mb-3">Custom role actions</h3>
                                        <div className="grid gap-2 grid-cols-1 sm:grid-cols-2">
                                            {matrix.data.find((r) => r.role === selectedRole)?.is_custom && (
                                                <Button
                                                    variant="danger"
                                                    size="sm"
                                                    onClick={() => deleteRole(selectedRole)}
                                                    disabled={isLoadingOrSaving}
                                                >
                                                    <Trash2 className="h-3 w-3" /> Delete role
                                                </Button>
                                            )}
                                        </div>
                                    </div>
                                )}
                            </div>
                        </div>
                    )}

                    {tab === 'users' && (
                        <div className="rounded-xl border border-border bg-card shadow-sm ring-1 ring-transparent overflow-hidden">
                            <div className="border-b border-border px-4 py-3">
                                <h2 className="text-sm font-semibold text-foreground flex items-center gap-2">
                                    <Users className="h-4 w-4" /> Users
                                </h2>
                            </div>
                            <div className="p-4 space-y-4">
                                <div className="grid gap-2 grid-cols-1 md:grid-cols-3 lg:grid-cols-4">
                                    <div className="bg-muted/30 p-3 rounded-lg">
                                        <div className="text-xs text-muted-foreground">Total users</div>
                                        <div className="text-lg font-medium">{users.length}</div>
                                    </div>
                                    <div className="bg-success/10 p-3 rounded-lg">
                                        <div className="text-xs text-success">Active</div>
                                        <div className="text-lg font-medium text-success">{users.filter((u) => u.status === 'active').length}</div>
                                    </div>
                                    <div className="bg-danger/10 p-3 rounded-lg">
                                        <div className="text-xs text-danger">Suspended</div>
                                        <div className="text-lg font-medium text-danger">{users.filter((u) => u.status === 'suspended').length}</div>
                                    </div>
                                </div>
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[900px] text-sm">
                                        <thead className="bg-muted/50 text-muted-foreground">
                                            <tr>
                                                <th className="px-4 py-3 text-left">Name</th>
                                                <th className="px-4 py-3 text-left">Email</th>
                                                <th className="px-4 py-3 text-left">Role</th>
                                                <th className="px-4 py-3 text-left">Status</th>
                                                <th className="px-4 py-3 text-right">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border">
                                            {users.map((u) => (
                                                <tr key={u.id}>
                                                    <td className="px-4 py-2">{u.name}</td>
                                                    <td className="px-4 py-2 text-muted-foreground truncate max-w-[20rem]">{u.email}</td>
                                                    <td className="px-4 py-2">
                                                        <div className="flex flex-col gap-1">
                                                            <span>{u.role_label}</span>
                                                            {u.role_expired ? (
                                                                <Badge tone="danger" size="sm" className="w-fit">
                                                                    Access expired
                                                                </Badge>
                                                            ) : u.role_expires_at ? (
                                                                <span className="flex items-center gap-1 text-[11px] text-muted-foreground">
                                                                    <Clock className="h-3 w-3" />
                                                                    Until {formatExpiry(u.role_expires_at)}
                                                                </span>
                                                            ) : null}
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-2">
                                                        <Badge
                                                            tone={u.status === 'active' ? 'success' : 'danger'}
                                                            size="sm"
                                                        >
                                                            {u.status_label}
                                                        </Badge>
                                                    </td>
                                                    <td className="px-4 py-2 text-right">
                                                        <div className="flex items-center justify-end gap-1">
                                                            <Button
                                                                variant="ghost"
                                                                size="sm"
                                                                onClick={() => openAccess(u)}
                                                                disabled={isLoadingOrSaving}
                                                                title="Manage access"
                                                            >
                                                                <UserCog className="h-3 w-3 text-primary" />
                                                            </Button>
                                                            <Button
                                                                variant="ghost"
                                                                size="sm"
                                                                onClick={() => toggleAccess(u.id)}
                                                                disabled={isLoadingOrSaving || savingKey === 'user:' + u.id}
                                                            >
                                                                {u.status === 'active' ? (
                                                                    <UserX className="h-3 w-3 text-danger" />
                                                                ) : (
                                                                    <UserCheck className="h-3 w-3 text-success" />
                                                                )}
                                                            </Button>
                                                            <select
                                                                value={u.role}
                                                                onChange={(e) => {
                                                                    const v = e.target.value;
                                                                    if (v) assignRole(u.id, v);
                                                                }}
                                                                disabled={isLoadingOrSaving || savingKey === 'user:' + u.id}
                                                                className="h-10 w-48 rounded-lg border border-border bg-input px-2 text-sm text-foreground focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:cursor-not-allowed disabled:opacity-60"
                                                            >
                                                                {roles.map((r) => (
                                                                    <option key={r.value} value={r.value}>
                                                                        {r.label}
                                                                    </option>
                                                                ))}
                                                            </select>
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    )}

                    {/* Per-user role and permission access modal */}
                    {accessUser && (
                        <div
                            className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4 backdrop-blur-sm"
                            onClick={closeAccess}
                        >
                            <div
                                className="max-h-[90vh] w-full max-w-3xl overflow-y-auto rounded-xl border border-border bg-card p-6 shadow-xl"
                                onClick={(e) => e.stopPropagation()}
                            >
                                <div className="mb-5 flex items-start justify-between gap-4">
                                    <div>
                                        <h3 className="text-lg font-semibold text-foreground">
                                            Manage access: {accessUser.name}
                                        </h3>
                                        <p className="mt-1 text-sm text-muted-foreground">{accessUser.email}</p>
                                    </div>
                                    <Button variant="ghost" size="sm" onClick={closeAccess} disabled={accessBusy}>
                                        Close
                                    </Button>
                                </div>

                                {accessUser.id === auth?.id && (
                                    <div className="mb-4 rounded-lg border border-warning/30 bg-warning/10 p-3 text-sm text-warning">
                                        You cannot change your own role or permission overrides.
                                    </div>
                                )}

                                {accessLoading || !access ? (
                                    <div className="py-12 text-center text-sm text-muted-foreground">
                                        Loading access details...
                                    </div>
                                ) : (
                                    <div className="space-y-6">
                                        <section className="rounded-lg border border-border p-4">
                                            <div className="mb-3 flex items-center gap-2">
                                                <ShieldCheck className="h-4 w-4 text-primary" />
                                                <h4 className="text-sm font-semibold text-foreground">Role access</h4>
                                                {access.role_expired && (
                                                    <Badge tone="danger" size="sm">Expired</Badge>
                                                )}
                                            </div>
                                            <div className="grid gap-3 sm:grid-cols-2">
                                                <div className="space-y-1">
                                                    <label className="text-xs font-medium text-foreground">Role</label>
                                                    <select
                                                        value={roleDraft}
                                                        onChange={(e) => setRoleDraft(e.target.value)}
                                                        disabled={accessBusy || accessUser.id === auth?.id}
                                                        className="h-11 w-full rounded-lg border border-border bg-input px-3 text-sm text-foreground focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60"
                                                    >
                                                        {roles.map((r) => (
                                                            <option key={r.value} value={r.value}>{r.label}</option>
                                                        ))}
                                                    </select>
                                                </div>
                                                <div className="space-y-1">
                                                    <label className="text-xs font-medium text-foreground">
                                                        Access expiry (leave empty for permanent)
                                                    </label>
                                                    <Input
                                                        type="datetime-local"
                                                        value={roleExpiryDraft}
                                                        onChange={(e) => setRoleExpiryDraft(e.target.value)}
                                                        disabled={accessBusy || accessUser.id === auth?.id}
                                                    />
                                                </div>
                                            </div>
                                            <p className="mt-2 flex items-center gap-1 text-xs text-muted-foreground">
                                                <CalendarClock className="h-3 w-3" />
                                                Current expiry: {formatExpiry(access.role_expires_at)}.
                                                Super admin role assignments must remain permanent.
                                            </p>
                                            <div className="mt-3 flex flex-wrap gap-2">
                                                <Button
                                                    variant="primary"
                                                    size="sm"
                                                    onClick={saveRoleAccess}
                                                    disabled={accessBusy || !roleDraft || accessUser.id === auth?.id}
                                                >
                                                    <UserCheck className="h-3 w-3" /> Save role access
                                                </Button>
                                                <Button
                                                    variant="danger"
                                                    size="sm"
                                                    onClick={revokeRoleAccess}
                                                    disabled={accessBusy || accessUser.id === auth?.id}
                                                >
                                                    <UserX className="h-3 w-3" /> Revoke role now
                                                </Button>
                                            </div>
                                        </section>

                                        <section className="rounded-lg border border-border p-4">
                                            <div className="mb-3 flex items-center gap-2">
                                                <KeyRound className="h-4 w-4 text-primary" />
                                                <h4 className="text-sm font-semibold text-foreground">
                                                    Individual permission override
                                                </h4>
                                            </div>
                                            <div className="mb-2 flex items-center justify-between gap-2">
                                                <span className="text-xs font-medium text-foreground">
                                                    Select one or many permissions
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    {permSelections.length} selected
                                                </span>
                                            </div>
                                            <div className="grid max-h-56 gap-1 overflow-y-auto rounded-lg border border-border bg-muted/20 p-2 sm:grid-cols-2">
                                                {catalog.map((p) => {
                                                    const override = access.overrides.find((item) => item.permission === p.value);
                                                    const selected = permSelections.includes(p.value);
                                                    return (
                                                        <label
                                                            key={p.value}
                                                            className={`flex cursor-pointer items-start gap-2 rounded-md px-2 py-1.5 text-xs transition ${
                                                                selected ? 'bg-primary/10 text-primary' : 'hover:bg-background/70'
                                                            }`}
                                                        >
                                                            <input
                                                                type="checkbox"
                                                                checked={selected}
                                                                onChange={(e) => togglePermissionSelection(p.value, e.target.checked)}
                                                                disabled={accessBusy || accessUser.id === auth?.id}
                                                                className="mt-0.5"
                                                            />
                                                            <span className="min-w-0 flex-1">
                                                                <span className="block break-all">{p.value}</span>
                                                                {override && (
                                                                    <Badge
                                                                        tone={override.expired ? 'neutral' : override.granted ? 'success' : 'danger'}
                                                                        size="sm"
                                                                        className="mt-1"
                                                                    >
                                                                        {override.expired ? 'Expired' : override.granted ? 'Granted' : 'Denied'}
                                                                    </Badge>
                                                                )}
                                                            </span>
                                                        </label>
                                                    );
                                                })}
                                            </div>
                                            <p className="mt-2 text-xs text-muted-foreground">
                                                Granting adds selected permissions. Denying blocks selected permissions immediately, even when the role grants them, until they are granted again or their override is cleared.
                                            </p>
                                            <div className="mt-3 grid gap-3 sm:grid-cols-2">
                                                <div className="space-y-1">
                                                    <label className="text-xs font-medium text-foreground">
                                                        Grant expiry (grants only)
                                                    </label>
                                                    <Input
                                                        type="datetime-local"
                                                        value={permExpiryDraft}
                                                        onChange={(e) => setPermExpiryDraft(e.target.value)}
                                                        disabled={accessBusy || accessUser.id === auth?.id}
                                                    />
                                                </div>
                                                <div className="space-y-1">
                                                    <label className="text-xs font-medium text-foreground">Audit note (optional)</label>
                                                    <Input
                                                        value={permNoteDraft}
                                                        onChange={(e) => setPermNoteDraft(e.target.value)}
                                                        placeholder="Reason for this grant or denial"
                                                        disabled={accessBusy || accessUser.id === auth?.id}
                                                    />
                                                </div>
                                            </div>
                                            <div className="mt-3 flex flex-wrap gap-2">
                                                <Button
                                                    variant="primary"
                                                    size="sm"
                                                    onClick={() => applySelectedPermissions(false)}
                                                    disabled={accessBusy || permSelections.length === 0 || accessUser.id === auth?.id}
                                                >
                                                    <CheckCircle2 className="h-3 w-3" /> Grant selected ({permSelections.length})
                                                </Button>
                                                <Button
                                                    variant="danger"
                                                    size="sm"
                                                    onClick={() => applySelectedPermissions(true)}
                                                    disabled={accessBusy || permSelections.length === 0 || accessUser.id === auth?.id}
                                                >
                                                    <Slash className="h-3 w-3" /> Deny selected ({permSelections.length})
                                                </Button>
                                                <Button
                                                    variant="secondary"
                                                    size="sm"
                                                    onClick={clearSelectedPermissions}
                                                    disabled={accessBusy || permSelections.length === 0 || accessUser.id === auth?.id}
                                                >
                                                    <RotateCcw className="h-3 w-3" /> Clear selected overrides
                                                </Button>
                                            </div>
                                        </section>

                                        <section className="rounded-lg border border-border p-4">
                                            <h4 className="mb-3 text-sm font-semibold text-foreground">
                                                Current overrides
                                            </h4>
                                            {access.overrides.length === 0 ? (
                                                <p className="text-sm text-muted-foreground">
                                                    No individual overrides. Role permissions apply.
                                                </p>
                                            ) : (
                                                <div className="space-y-2">
                                                    {access.overrides.map((override) => (
                                                        <div
                                                            key={override.permission}
                                                            className="flex flex-col gap-2 rounded-lg border border-border bg-muted/20 p-3 sm:flex-row sm:items-center sm:justify-between"
                                                        >
                                                            <div className="min-w-0">
                                                                <div className="flex flex-wrap items-center gap-2">
                                                                    <span className="break-all text-sm font-medium text-foreground">
                                                                        {override.permission}
                                                                    </span>
                                                                    <Badge
                                                                        tone={override.expired ? 'neutral' : override.granted ? 'success' : 'danger'}
                                                                        size="sm"
                                                                    >
                                                                        {override.expired ? 'Expired' : override.granted ? 'Granted' : 'Denied'}
                                                                    </Badge>
                                                                </div>
                                                                <div className="mt-1 text-xs text-muted-foreground">
                                                                    {override.expires_at
                                                                        ? `Until ${formatExpiry(override.expires_at)}`
                                                                        : 'Permanent override'}
                                                                    {override.note ? ` — ${override.note}` : ''}
                                                                </div>
                                                            </div>
                                                            <Button
                                                                variant="ghost"
                                                                size="sm"
                                                                onClick={() => clearOverride(override.permission)}
                                                                disabled={accessBusy || accessUser.id === auth?.id}
                                                                title="Remove override and inherit role permissions"
                                                            >
                                                                <RotateCcw className="h-3 w-3" /> Clear override
                                                            </Button>
                                                        </div>
                                                    ))}
                                                </div>
                                            )}
                                        </section>

                                        <section className="rounded-lg border border-border p-4">
                                            <h4 className="mb-2 text-sm font-semibold text-foreground">
                                                Role permissions ({access.role_permissions.length})
                                            </h4>
                                            {access.role_expired ? (
                                                <p className="text-sm text-danger">
                                                    This role grant has expired; its permissions are inactive.
                                                </p>
                                            ) : (
                                                <div className="flex max-h-36 flex-wrap gap-1 overflow-y-auto">
                                                    {access.role_permissions.map((permission) => (
                                                        <Badge key={permission} tone="neutral" size="sm">
                                                            {permission}
                                                        </Badge>
                                                    ))}
                                                </div>
                                            )}
                                        </section>
                                    </div>
                                )}
                            </div>
                        </div>
                    )}

                    {/* Create role modal */}
                    {createOpen && (
                        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40 backdrop-blur-sm" onClick={() => setCreateOpen(false)}>
                            <div className="bg-card rounded-xl border border-border shadow-xl p-6 max-w-md w-full" onClick={(e) => e.stopPropagation()}>
                                <h3 className="text-base font-semibold mb-4">Create custom role</h3>
                                <div className="space-y-3">
                                    <div className="space-y-1">
                                        <label className="text-xs font-medium text-foreground">Role name</label>
                                        <Input
                                            value={newRoleName}
                                            onChange={(e) => setNewRoleName(e.target.value)}
                                            placeholder="e.g. Data Auditor"
                                            disabled={isLoadingOrSaving}
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <label className="text-xs font-medium text-foreground">Role slug</label>
                                        <Input
                                            value={newRoleSlug}
                                            onChange={(e) => setNewRoleSlug(e.target.value.toLowerCase().replace(/[^a-z0-9_]/g, '_'))}
                                            placeholder="e.g. data_auditor"
                                            disabled={isLoadingOrSaving}
                                        />
                                    </div>
                                    <div className="flex items-start gap-2 pt-1">
                                        <label className="text-xs font-medium text-foreground">Initial permissions</label>
                                    </div>
                                    <div className="grid gap-1 grid-cols-1 sm:grid-cols-2 max-h-60 overflow-y-auto p-2 bg-muted/30 rounded-lg">
                                        {catalog.map((p) => (
                                            <label key={p.value} className="flex items-center gap-2 rounded px-2 py-1 text-xs cursor-pointer select-none transition hover:bg-primary/5">
                                                                <input
                                                                    type="checkbox"
                                                                    checked={newRolePerms.includes(p.value)}
                                                                    onChange={(e) => {
                                                                        const checked = e.target.checked;
                                                                        setNewRolePerms(
                                                                            checked
                                                                                ? [...newRolePerms, p.value]
                                                                                : newRolePerms.filter((x) => x !== p.value),
                                                                        );
                                                                    }}
                                                                    disabled={isLoadingOrSaving}
                                                                />
                                                                <span>{p.value}</span>
                                                            </label>
                                        ))}
                                    </div>
                                </div>
                                <div className="mt-6 flex justify-end gap-2">
                                    <Button variant="secondary" size="sm" onClick={() => setCreateOpen(false)} disabled={isLoadingOrSaving}>
                                        Cancel
                                    </Button>
                                    <Button variant="primary" size="sm" onClick={createRole} disabled={isLoadingOrSaving || !newRoleName || !newRoleSlug}>
                                        Create
                                    </Button>
                                </div>
                            </div>
                        </div>
                    )}
                </>
            )}
        </AdminLayout>
    );
}
