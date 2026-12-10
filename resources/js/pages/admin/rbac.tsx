import { Head, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import AdminLayout from '@/layouts/AdminLayout';
import { api, errorMessage } from '@/lib/api';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Select } from '@/components/ui/Select';
import { Badge } from '@/components/ui/Badge';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { GrantAccessBar, type QuickAction, type QuickActionOptions } from '@/components/admin/rbac/GrantAccessBar';
import { ManageRoleSheet, type RolePermissionChanges } from '@/components/admin/rbac/ManageRoleSheet';
import { RbacStats } from '@/components/admin/rbac/RbacStats';
import { RoleCard } from '@/components/admin/rbac/RoleCard';
import { ROLE_SLUG_PATTERN } from '@/lib/rbac';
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
    X,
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

    const [matrix, setMatrix] = useState<MatrixData | null>(null);
    const [catalog, setCatalog] = useState<PermissionItem[]>([]);
    const [users, setUsers] = useState<UserItem[]>([]);
    const [loading, setLoading] = useState(false);
    const [savingKey, setSavingKey] = useState<string | undefined>(undefined);
    const [message, setMessage] = useState<{ kind: 'success' | 'error'; text: string } | null>(null);
    const [createOpen, setCreateOpen] = useState(false);
    const [confirmAction, setConfirmAction] = useState<{
        title: string;
        description: string;
        confirmLabel: string;
        action: () => Promise<void>;
    } | null>(null);
    const [newRoleName, setNewRoleName] = useState('');
    const [newRoleSlug, setNewRoleSlug] = useState('');
    const [newRolePerms, setNewRolePerms] = useState<string[]>([]);
    const [scopeHolderType, setScopeHolderType] = useState<'role' | 'user'>('role');
    const [scopeHolderId, setScopeHolderId] = useState('');
    const [scopePermission, setScopePermission] = useState('');
    const [scopeLevel, setScopeLevel] = useState('global');
    const [scopeStateCode, setScopeStateCode] = useState('');
    const [scopeLgaCode, setScopeLgaCode] = useState('');
    const [scopeWardCode, setScopeWardCode] = useState('');
    const [scopePuCode, setScopePuCode] = useState('');
    const [scopeDomainValue, setScopeDomainValue] = useState('');
    const [geoStates, setGeoStates] = useState<{ code: string; name: string }[]>([]);
    const [geoLgas, setGeoLgas] = useState<{ code: string; name: string }[]>([]);
    const [geoWards, setGeoWards] = useState<{ code: string; name: string }[]>([]);
    const [geoPus, setGeoPus] = useState<{ code: string; name: string }[]>([]);
    const [deleteTarget, setDeleteTarget] = useState<{ role: string; label: string; userCount: number } | null>(null);
    const [reassignTo, setReassignTo] = useState('');
    const [scopes, setScopes] = useState<
        { id: number; holder_type: string; holder_id: string; permission: string; scope: string; scope_value: string | null }[]
    >([]);
    const [scopeBusy, setScopeBusy] = useState(false);
    const [permSearch, setPermSearch] = useState('');
    const [permModuleFilter, setPermModuleFilter] = useState('all');
    const [roleCardQuery, setRoleCardQuery] = useState('');
    const [manageRole, setManageRole] = useState<string | null>(null);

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

    const loadScopes = useCallback(async (holderType: string, holderId: string) => {
        if (!holderId) {
            setScopes([]);
            return;
        }
        try {
            const json = await api.get<{ data: typeof scopes }>(
                `/api/admin/rbac/scopes?holder_type=${encodeURIComponent(holderType)}&holder_id=${encodeURIComponent(holderId)}`,
            );
            setScopes(json.data);
        } catch {
            setScopes([]);
        }
    }, []);

    useEffect(() => {
        void loadScopes(scopeHolderType, scopeHolderId);
    }, [scopeHolderType, scopeHolderId, loadScopes]);

    const derivedScopeValue = useMemo<string | null>(() => {
        switch (scopeLevel) {
            case 'state':
                return scopeStateCode || null;
            case 'lga':
                return scopeLgaCode || null;
            case 'ward':
                return scopeWardCode || null;
            case 'polling_unit':
                return scopePuCode || null;
            case 'domain':
                return scopeDomainValue.trim() || null;
            default:
                return null;
        }
    }, [scopeLevel, scopeStateCode, scopeLgaCode, scopeWardCode, scopePuCode, scopeDomainValue]);

    const scopeValueReady =
        scopeLevel === 'global' || scopeLevel === 'own' || scopeLevel === 'vendor' || derivedScopeValue !== null;

    useEffect(() => {
        if (!can('roles.permissions.manage')) return;
        let active = true;
        api.get<{ code: string; name: string }[]>('/api/states')
            .then((data) => {
                if (active) setGeoStates(data);
            })
            .catch(() => undefined);
        return () => {
            active = false;
        };
    }, []);

    useEffect(() => {
        setGeoLgas([]);
        setScopeLgaCode('');
        setGeoWards([]);
        setScopeWardCode('');
        setGeoPus([]);
        setScopePuCode('');
        if (!scopeStateCode) return;
        let active = true;
        api.get<{ code: string; name: string }[]>(`/api/lgas?state=${encodeURIComponent(scopeStateCode)}`)
            .then((data) => {
                if (active) setGeoLgas(data);
            })
            .catch(() => undefined);
        return () => {
            active = false;
        };
    }, [scopeStateCode]);

    useEffect(() => {
        setGeoWards([]);
        setScopeWardCode('');
        setGeoPus([]);
        setScopePuCode('');
        if (!scopeLgaCode) return;
        let active = true;
        api.get<{ code: string; name: string }[]>(`/api/wards?lga=${encodeURIComponent(scopeLgaCode)}`)
            .then((data) => {
                if (active) setGeoWards(data);
            })
            .catch(() => undefined);
        return () => {
            active = false;
        };
    }, [scopeLgaCode]);

    useEffect(() => {
        setGeoPus([]);
        setScopePuCode('');
        if (!scopeWardCode) return;
        let active = true;
        api.get<{ code: string; name: string }[]>(`/api/polling-units?ward=${encodeURIComponent(scopeWardCode)}`)
            .then((data) => {
                if (active) setGeoPus(data);
            })
            .catch(() => undefined);
        return () => {
            active = false;
        };
    }, [scopeWardCode]);

    const saveScope = useCallback(async () => {
        if (!scopeHolderId || !scopePermission || !scopeValueReady) return;
        setScopeBusy(true);
        try {
            await api.post('/api/admin/rbac/scopes', {
                holder_type: scopeHolderType,
                holder_id: scopeHolderId,
                permission: scopePermission,
                scope: scopeLevel,
                scope_value: derivedScopeValue,
            });
            setMessage({ kind: 'success', text: 'Permission scope saved and applied immediately' });
            await loadScopes(scopeHolderType, scopeHolderId);
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to save permission scope') });
        } finally {
            setScopeBusy(false);
        }
    }, [scopeHolderType, scopeHolderId, scopePermission, scopeLevel, derivedScopeValue, scopeValueReady, loadScopes]);

    const deleteScope = useCallback(async (id: number) => {
        setScopeBusy(true);
        try {
            await api.del(`/api/admin/rbac/scopes/${id}`);
            setMessage({ kind: 'success', text: 'Permission scope removed; scope reset to global' });
            await loadScopes(scopeHolderType, scopeHolderId);
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to remove permission scope') });
        } finally {
            setScopeBusy(false);
        }
    }, [scopeHolderType, scopeHolderId, loadScopes]);

    useEffect(() => {
        if (!can('roles.permissions.manage')) return;
        refreshMatrix();
        refreshCatalog();
        refreshUsers();
        // Runs once on mount; refreshMatrix/refreshCatalog are stable.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [refreshMatrix, refreshCatalog]);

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

    const quickAction = useCallback(
        async (
            target: { type: 'role' | 'user'; value: string },
            action: QuickAction,
            permission: string,
            options: QuickActionOptions,
        ): Promise<boolean> => {
            const key = target.type === 'role' ? `${target.value}:${permission}` : `user:${target.value}:${permission}`;
            setSavingKey(key);
            try {
                if (target.type === 'role') {
                    if (action === 'grant') {
                        await api.post('/api/admin/rbac/grant', { role: target.value, permission });
                        setMessage({ kind: 'success', text: `Granted ${permission} to ${target.value}` });
                    } else if (action === 'deny') {
                        await api.post('/api/admin/rbac/revoke', { role: target.value, permission });
                        setMessage({ kind: 'success', text: `Denied ${permission} for ${target.value}` });
                    } else {
                        await api.post('/api/admin/rbac/inherit', { role: target.value, permission });
                        setMessage({ kind: 'success', text: `${permission} now inherits the default for ${target.value}` });
                    }
                    await refreshMatrix();
                } else {
                    const userId = Number(target.value);
                    if (action === 'grant') {
                        await api.post(`/api/admin/users/${userId}/permissions/grant`, {
                            permission,
                            expires_at: options.expiresAt ?? null,
                            note: options.note ?? null,
                        });
                        setMessage({ kind: 'success', text: `Granted ${permission} to the selected user` });
                    } else if (action === 'deny') {
                        await api.post(`/api/admin/users/${userId}/permissions/revoke`, {
                            permission,
                            note: options.note ?? null,
                        });
                        setMessage({ kind: 'success', text: `Denied ${permission} for the selected user` });
                    } else {
                        await api.post(`/api/admin/users/${userId}/permissions/clear`, { permission });
                        setMessage({ kind: 'success', text: `Cleared override for ${permission}` });
                    }
                    await refreshUsers();
                }
                return true;
            } catch (e) {
                setMessage({ kind: 'error', text: errorMessage(e, 'Failed to apply quick action') });
                return false;
            } finally {
                setSavingKey(undefined);
            }
        },
        [refreshMatrix, refreshUsers],
    );

    const saveRolePermissions = useCallback(async (role: string, changes: RolePermissionChanges): Promise<boolean> => {
        setSavingKey(role);
        try {
            if (changes.grant.length > 0 || changes.deny.length > 0) {
                await api.post('/api/admin/rbac/bulk', { role, grant: changes.grant, revoke: changes.deny });
            }
            for (const permission of changes.inherit) {
                await api.post('/api/admin/rbac/inherit', { role, permission });
            }
            setMessage({ kind: 'success', text: `Updated ${role} permissions` });
            await refreshMatrix();
            return true;
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to save role permissions') });
            return false;
        } finally {
            setSavingKey(undefined);
        }
    }, [refreshMatrix]);

    const assignUserToManagedRole = useCallback(async (userId: number): Promise<boolean> => {
        if (!manageRole) return false;
        setSavingKey('user:' + userId);
        try {
            await api.post(`/api/admin/users/${userId}/assign-role`, { user_id: userId, role: manageRole });
            setMessage({ kind: 'success', text: 'Role assigned' });
            await refreshUsers();
            await refreshMatrix();
            return true;
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to assign role') });
            return false;
        } finally {
            setSavingKey(undefined);
        }
    }, [manageRole, refreshMatrix, refreshUsers]);

    const revokeUserFromManagedRole = useCallback((user: UserItem) => {
        if (!manageRole) return;
        const target = user;
        const role = manageRole;
        setConfirmAction({
            title: `Remove ${target.name} from ${role}?`,
            description: 'Their role access stops immediately. They can be assigned a role again from the Users page or this drawer.',
            confirmLabel: 'Remove now',
            action: async () => {
                setSavingKey('user:' + target.id);
                try {
                    await api.post(`/api/admin/users/${target.id}/revoke-role`);
                    setMessage({ kind: 'success', text: `Removed ${target.name} from ${role}` });
                    await refreshUsers();
                    await refreshMatrix();
                } catch (e) {
                    setMessage({ kind: 'error', text: errorMessage(e, 'Failed to remove user from role') });
                } finally {
                    setSavingKey(undefined);
                }
            },
        });
    }, [manageRole, refreshMatrix, refreshUsers]);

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

    const performDeleteRole = useCallback(async (role: string, reassignTo?: string) => {
        setSavingKey(role);
        try {
            await api.del(`/api/admin/rbac/roles/${role}`, reassignTo ? { reassign_to: reassignTo } : undefined);
            setMessage({ kind: 'success', text: `Deleted role ${role}` });
            setDeleteTarget(null);
            setReassignTo('');
            await refreshMatrix();
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to delete role') });
        } finally {
            setSavingKey(undefined);
        }
    }, [refreshMatrix]);

    const deleteRole = useCallback((role: string) => {
        const row = matrix?.data.find((item) => item.role === role);
        if (row && row.user_count > 0) {
            setDeleteTarget({ role: row.role, label: row.label, userCount: row.user_count });
            setReassignTo('');
            return;
        }
        setConfirmAction({
            title: `Delete custom role "${role}"?`,
            description: 'This role has no assigned users. Deleting it cannot be undone.',
            confirmLabel: 'Delete role',
            action: async () => {
                await performDeleteRole(role);
            },
        });
    }, [matrix, performDeleteRole]);

    const resetRole = useCallback((role: string) => {
        setConfirmAction({
            title: `Reset built-in role "${role}"?`,
            description: 'Its permissions return to the seeded defaults. Custom grants and denies for this role are discarded.',
            confirmLabel: 'Reset to defaults',
            action: async () => {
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
            },
        });
    }, [refreshMatrix]);

    const [accessUser, setAccessUser] = useState<UserItem | null>(null);
    const [access, setAccess] = useState<UserAccess | null>(null);
    const [accessLoading, setAccessLoading] = useState(false);
    const [accessBusy, setAccessBusy] = useState(false);
    const [roleDraft, setRoleDraft] = useState('');
    const [roleExpiryDraft, setRoleExpiryDraft] = useState('');
    const [permSelections, setPermSelections] = useState<string[]>([]);
    const [permQuery, setPermQuery] = useState('');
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
        setPermQuery('');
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

    const revokeRoleAccess = useCallback(() => {
        if (!accessUser) return;
        const target = accessUser;
        setConfirmAction({
            title: `Revoke role access for ${target.name}?`,
            description: 'Their role stops granting access immediately. The role name is kept for audit until you re-grant it.',
            confirmLabel: 'Revoke now',
            action: async () => {
                setAccessBusy(true);
                try {
                    await api.post(`/api/admin/users/${target.id}/revoke-role`);
                    setMessage({ kind: 'success', text: `Role access revoked for ${target.name}` });
                    await refreshAccess();
                } catch (e) {
                    setMessage({ kind: 'error', text: errorMessage(e, 'Failed to revoke role access') });
                } finally {
                    setAccessBusy(false);
                }
            },
        });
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

    const isLoadingOrSaving = loading || savingKey !== undefined;

    const uniqueCatalog = useMemo(
        () => Array.from(new Map(catalog.map((p) => [p.value, p])).values()),
        [catalog],
    );

    const permissionModules = useMemo(
        () => Array.from(new Set(uniqueCatalog.map((p) => p.module.split('.')[0]))).sort(),
        [uniqueCatalog],
    );

    const deniedByRole = useMemo(
        () => new Map((matrix?.denied ?? []).map((item) => [item.role, item.permissions])),
        [matrix],
    );

    const manageRoleRow = manageRole ? matrix?.data.find((row) => row.role === manageRole) ?? null : null;
    const manageRoleDenied = manageRole ? deniedByRole.get(manageRole) ?? [] : [];
    const manageRoleUsers = useMemo(
        () => (manageRole ? users.filter((user) => user.role === manageRole) : []),
        [manageRole, users],
    );

    const slugValid = ROLE_SLUG_PATTERN.test(newRoleSlug);
    const slugTaken = newRoleSlug !== '' && roles.some((role) => role.value === newRoleSlug);

    const filteredRoleCards = useMemo(() => {
        const roleQuery = roleCardQuery.trim().toLowerCase();
        const permissionQuery = permSearch.trim().toLowerCase();
        const matchesModule = (permission: string) =>
            permModuleFilter === 'all' || permission.split('.')[0] === permModuleFilter;
        const matchesPermission = (permission: string) =>
            !permissionQuery || permission.toLowerCase().includes(permissionQuery);

        return (matrix?.data ?? [])
            .map((row) => ({
                ...row,
                permissions: row.permissions.filter((permission) => matchesModule(permission) && matchesPermission(permission)),
                denied_permissions: (deniedByRole.get(row.role) ?? []).filter(
                    (permission) => matchesModule(permission) && matchesPermission(permission),
                ),
            }))
            .filter((row) => {
                if (roleQuery && !`${row.label} ${row.role}`.toLowerCase().includes(roleQuery)) return false;
                if (
                    (permissionQuery || permModuleFilter !== 'all') &&
                    row.permissions.length === 0 &&
                    row.denied_permissions.length === 0
                ) {
                    return false;
                }
                return true;
            });
    }, [deniedByRole, matrix, permModuleFilter, permSearch, roleCardQuery]);

    return (
        <AdminLayout title="Roles & Permissions">
            <Head title="Roles & Permissions" />

            {message && message.text && (
                <div
                    className={`sticky top-20 z-30 mb-4 rounded-2xl px-4 py-3 text-sm font-medium shadow-lg backdrop-blur-md border ${
                        message?.kind === 'success'
                            ? 'bg-success/15 text-success border-success/30'
                            : 'bg-danger/15 text-danger border-danger/30'
                    }`}
                >
                    {message.text}
                </div>
            )}

            {!can('roles.permissions.manage') && (
                <div className="mb-6 flex flex-col items-center justify-center glass-card rounded-3xl p-12 text-center">
                    <Lock className="mx-auto h-14 w-14 text-muted-foreground mb-4" />
                    <h3 className="text-lg font-medium text-foreground">Access denied</h3>
                    <p className="mt-2 max-w-xs text-sm text-muted-foreground">
                        You do not have permission to manage roles and permissions.
                    </p>
                </div>
            )}

            {can('roles.permissions.manage') && (
                <>
                    <div className="mb-6 flex flex-wrap items-center justify-between gap-4">
                        <div>
                            <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">
                                People
                            </p>
                            <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                                Roles &amp; Permissions
                            </h1>
                            <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                                {matrix
                                    ? `${matrix.data.length} roles · ${uniqueCatalog.length} granular permissions · ${users.length} users. Grant, deny, or inherit access by role or by individual user.`
                                    : 'Configure role-based access control. Manage permissions for each role and assign roles to users.'}
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                variant="secondary"
                                size="sm"
                                onClick={() => {
                                    void refreshMatrix();
                                    void refreshCatalog();
                                    void refreshUsers();
                                }}
                                disabled={isLoadingOrSaving}
                                className="btn-3d rounded-full"
                            >
                                <RefreshCw className={`h-3.5 w-3.5 ${loading ? 'animate-spin' : ''}`} /> Refresh
                            </Button>
                            <Button
                                variant="primary"
                                size="sm"
                                onClick={() => setCreateOpen(true)}
                                disabled={isLoadingOrSaving}
                                className="btn-3d rounded-full"
                            >
                                <Plus className="h-3.5 w-3.5" /> Create Role
                            </Button>
                        </div>
                    </div>

                    <RbacStats rows={matrix?.data ?? []} catalogSize={uniqueCatalog.length} />

                    <GrantAccessBar
                        rows={matrix?.data ?? []}
                        users={users}
                        catalogItems={uniqueCatalog}
                        busy={isLoadingOrSaving}
                        onQuickAction={quickAction}
                    />

                    <section className="glass-card mb-6 rounded-3xl p-4 sm:p-5" aria-label="Filter roles and permissions">
                        <div className="grid gap-3 lg:grid-cols-3">
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-foreground" htmlFor="rbac-role-filter">Filter roles</label>
                                <Input
                                    id="rbac-role-filter"
                                    placeholder="Search role name or slug…"
                                    value={roleCardQuery}
                                    onChange={(event) => setRoleCardQuery(event.target.value)}
                                />
                            </div>
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-foreground" htmlFor="rbac-permission-filter">Filter permissions</label>
                                <Input
                                    id="rbac-permission-filter"
                                    placeholder="Search permissions…"
                                    value={permSearch}
                                    onChange={(event) => setPermSearch(event.target.value)}
                                />
                            </div>
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-foreground" htmlFor="rbac-module-filter">Module</label>
                                <select
                                    id="rbac-module-filter"
                                    className="h-11 w-full rounded-full border border-border bg-input/80 px-3 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25"
                                    value={permModuleFilter}
                                    onChange={(event) => setPermModuleFilter(event.target.value)}
                                >
                                    <option value="all">All modules</option>
                                    {permissionModules.map((module) => (
                                        <option key={module} value={module}>{module}</option>
                                    ))}
                                </select>
                            </div>
                        </div>
                        <div className="mt-3 flex flex-wrap items-center justify-between gap-2">
                            <p className="text-xs text-muted-foreground">
                                Showing {filteredRoleCards.length} of {matrix?.data.length ?? 0} roles
                                {permSearch || permModuleFilter !== 'all' ? ' · permission/module filters highlight matching permission chips' : ''}.
                            </p>
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => {
                                    setRoleCardQuery('');
                                    setPermSearch('');
                                    setPermModuleFilter('all');
                                }}
                                disabled={!roleCardQuery && !permSearch && permModuleFilter === 'all'}
                            >
                                Clear filters
                            </Button>
                        </div>
                    </section>

                    {loading && !matrix ? (
                        <div className="glass-card mb-6 rounded-3xl p-10 text-center text-sm text-muted-foreground">Loading roles and permissions…</div>
                    ) : filteredRoleCards.length === 0 ? (
                        <div className="glass-card mb-6 rounded-3xl p-10 text-center">
                            <KeyRound className="mx-auto mb-3 h-8 w-8 text-muted-foreground" />
                            <p className="text-sm font-medium text-foreground">No roles match these filters</p>
                            <p className="mt-1 text-sm text-muted-foreground">Try a different role, permission, or module filter.</p>
                        </div>
                    ) : (
                        <div className="mb-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {filteredRoleCards.map((row) => (
                                <RoleCard
                                    key={row.role}
                                    row={row}
                                    denied={row.denied_permissions}
                                    busy={isLoadingOrSaving}
                                    canManageCore={can('roles.permissions.manage')}
                                    highlightQuery={permSearch}
                                    onManage={() => setManageRole(row.role)}
                                    onDelete={() => deleteRole(row.role)}
                                    onRestore={() => resetRole(row.role)}
                                    onRestorePermission={(permission) => void grant(row.role, permission)}
                                />
                            ))}
                        </div>
                    )}

                    <ManageRoleSheet
                        open={manageRole !== null && manageRoleRow !== null}
                        onClose={() => setManageRole(null)}
                        row={manageRoleRow}
                        denied={manageRoleDenied}
                        catalogItems={uniqueCatalog}
                        users={manageRoleUsers}
                        allUsers={users}
                        saving={isLoadingOrSaving}
                        resetting={manageRole !== null && savingKey === manageRole}
                        onSavePermissions={saveRolePermissions}
                        onReset={resetRole}
                        onManageUser={(user) => {
                            const fullUser = users.find((item) => item.id === user.id) ?? null;
                            if (fullUser) openAccess(fullUser);
                        }}
                        onRevokeUser={(user) => {
                            const fullUser = users.find((item) => item.id === user.id) ?? null;
                            if (fullUser) revokeUserFromManagedRole(fullUser);
                        }}
                        onAssignUser={assignUserToManagedRole}
                    />

                    <section className="glass-card mb-6 rounded-3xl p-4 sm:p-6" aria-labelledby="permission-scopes-heading">
                        <div className="mb-1 flex items-center gap-2">
                            <ShieldCheck className="h-5 w-5 text-primary" />
                            <h2 id="permission-scopes-heading" className="text-base font-semibold text-foreground">Permission Scopes</h2>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            Restrict where a permission applies — for example one state, LGA, ward, or polling unit. Saved scopes apply immediately and cached decisions for affected users are cleared.
                        </p>

                        <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3 [&>*]:min-w-0">
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-foreground" htmlFor="scope-holder-type">Holder type</label>
                                <select
                                    id="scope-holder-type"
                                    className="h-11 w-full rounded-full border border-border bg-input/80 px-3 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60"
                                    value={scopeHolderType}
                                    onChange={(event) => {
                                        setScopeHolderType(event.target.value as 'role' | 'user');
                                        setScopeHolderId('');
                                    }}
                                    disabled={scopeBusy}
                                >
                                    <option value="role">Role</option>
                                    <option value="user">User</option>
                                </select>
                            </div>
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-foreground" htmlFor="scope-holder">{scopeHolderType === 'role' ? 'Role' : 'User'}</label>
                                <select
                                    id="scope-holder"
                                    className="h-11 w-full rounded-full border border-border bg-input/80 px-3 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60"
                                    value={scopeHolderId}
                                    onChange={(event) => setScopeHolderId(event.target.value)}
                                    disabled={scopeBusy}
                                >
                                    <option value="">Select holder</option>
                                    {scopeHolderType === 'role'
                                        ? roles.map((role) => (
                                              <option key={role.value} value={role.value}>{role.label}</option>
                                          ))
                                        : users.map((user) => (
                                              <option key={user.id} value={user.id}>{user.name} ({user.email})</option>
                                          ))}
                                </select>
                            </div>
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-foreground" htmlFor="scope-permission">Permission</label>
                                <select
                                    id="scope-permission"
                                    className="h-11 w-full rounded-full border border-border bg-input/80 px-3 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60"
                                    value={scopePermission}
                                    onChange={(event) => setScopePermission(event.target.value)}
                                    disabled={scopeBusy}
                                >
                                    <option value="">Select permission</option>
                                    {uniqueCatalog.map((permission) => (
                                        <option key={permission.value} value={permission.value}>{permission.value}</option>
                                    ))}
                                </select>
                            </div>
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-foreground" htmlFor="scope-level">Scope</label>
                                <select
                                    id="scope-level"
                                    className="h-11 w-full rounded-full border border-border bg-input/80 px-3 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60"
                                    value={scopeLevel}
                                    onChange={(event) => {
                                        setScopeLevel(event.target.value);
                                        setScopeStateCode('');
                                        setScopeLgaCode('');
                                        setScopeWardCode('');
                                        setScopePuCode('');
                                        setScopeDomainValue('');
                                    }}
                                    disabled={scopeBusy}
                                >
                                    <option value="global">Global (all areas)</option>
                                    <option value="own">Own records only</option>
                                    <option value="vendor">Vendor scope</option>
                                    <option value="state">State</option>
                                    <option value="lga">LGA</option>
                                    <option value="ward">Ward</option>
                                    <option value="polling_unit">Polling unit</option>
                                    <option value="domain">Domain</option>
                                </select>
                            </div>
                            {['state', 'lga', 'ward', 'polling_unit'].includes(scopeLevel) && (
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="scope-state">State</label>
                                    <select
                                        id="scope-state"
                                        className="h-11 w-full rounded-full border border-border bg-input/80 px-3 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60"
                                        value={scopeStateCode}
                                        onChange={(event) => setScopeStateCode(event.target.value)}
                                        disabled={scopeBusy}
                                    >
                                        <option value="">Select state…</option>
                                        {geoStates.map((state) => (
                                            <option key={state.code} value={state.code}>{state.name} ({state.code})</option>
                                        ))}
                                    </select>
                                </div>
                            )}
                            {['lga', 'ward', 'polling_unit'].includes(scopeLevel) && (
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="scope-lga">LGA</label>
                                    <select
                                        id="scope-lga"
                                        className="h-11 w-full rounded-full border border-border bg-input/80 px-3 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60"
                                        value={scopeLgaCode}
                                        onChange={(event) => setScopeLgaCode(event.target.value)}
                                        disabled={scopeBusy || !scopeStateCode}
                                    >
                                        <option value="">{scopeStateCode ? 'Select LGA…' : 'Select a state first…'}</option>
                                        {geoLgas.map((lga) => (
                                            <option key={lga.code} value={lga.code}>{lga.name} ({lga.code})</option>
                                        ))}
                                    </select>
                                </div>
                            )}
                            {['ward', 'polling_unit'].includes(scopeLevel) && (
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="scope-ward">Ward</label>
                                    <select
                                        id="scope-ward"
                                        className="h-11 w-full rounded-full border border-border bg-input/80 px-3 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60"
                                        value={scopeWardCode}
                                        onChange={(event) => setScopeWardCode(event.target.value)}
                                        disabled={scopeBusy || !scopeLgaCode}
                                    >
                                        <option value="">{scopeLgaCode ? 'Select ward…' : 'Select an LGA first…'}</option>
                                        {geoWards.map((ward) => (
                                            <option key={ward.code} value={ward.code}>{ward.name} ({ward.code})</option>
                                        ))}
                                    </select>
                                </div>
                            )}
                            {scopeLevel === 'polling_unit' && (
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="scope-pu">Polling unit</label>
                                    <select
                                        id="scope-pu"
                                        className="h-11 w-full rounded-full border border-border bg-input/80 px-3 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60"
                                        value={scopePuCode}
                                        onChange={(event) => setScopePuCode(event.target.value)}
                                        disabled={scopeBusy || !scopeWardCode}
                                    >
                                        <option value="">{scopeWardCode ? 'Select polling unit…' : 'Select a ward first…'}</option>
                                        {geoPus.map((pu) => (
                                            <option key={pu.code} value={pu.code}>{pu.name} ({pu.code})</option>
                                        ))}
                                    </select>
                                </div>
                            )}
                            {scopeLevel === 'domain' && (
                                <div className="space-y-1 sm:col-span-2">
                                    <label className="text-xs font-medium text-foreground" htmlFor="scope-domain">Domain value</label>
                                    <Input
                                        id="scope-domain"
                                        value={scopeDomainValue}
                                        onChange={(event) => setScopeDomainValue(event.target.value)}
                                        placeholder="e.g. collation, verification"
                                        disabled={scopeBusy}
                                    />
                                </div>
                            )}
                            {['global', 'own', 'vendor'].includes(scopeLevel) && (
                                <p className="self-end pb-2 text-xs text-muted-foreground">
                                    {scopeLevel === 'own'
                                        ? 'Limits this permission to records the holder submitted themselves.'
                                        : 'No geography value needed — placement scoping still applies.'}
                                </p>
                            )}
                        </div>

                        <div className="mt-4">
                            <Button
                                variant="primary"
                                size="sm"
                                onClick={() => void saveScope()}
                                disabled={scopeBusy || !scopeHolderId || !scopePermission || !scopeValueReady}
                                className="btn-3d rounded-full"
                            >
                                <ShieldCheck className="h-3.5 w-3.5" /> Save permission scope
                            </Button>
                        </div>

                        <div className="mt-5 max-h-80 space-y-2 overflow-y-auto pr-1">
                            {scopes.length === 0 ? (
                                <p className="rounded-2xl border border-border bg-muted/30 px-4 py-5 text-sm text-muted-foreground">
                                    {scopeHolderId ? 'No scopes recorded for this holder — permissions apply globally.' : 'Select a holder to see its scopes.'}
                                </p>
                            ) : (
                                scopes.map((scope) => (
                                    <div
                                        key={scope.id}
                                        className="glass-card flex flex-col gap-2 rounded-2xl px-4 py-3 sm:flex-row sm:items-center sm:justify-between"
                                    >
                                        <div className="min-w-0">
                                            <p className="break-all text-sm font-medium text-foreground">{scope.permission}</p>
                                            <p className="text-xs capitalize text-muted-foreground">
                                                {scope.scope}{scope.scope_value ? ` · ${scope.scope_value}` : ' · Global'}
                                            </p>
                                        </div>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => void deleteScope(scope.id)}
                                            disabled={scopeBusy}
                                            title="Revoke scope (back to global)"
                                            className="shrink-0 rounded-full text-danger hover:text-danger"
                                        >
                                            <Trash2 className="h-3.5 w-3.5" /> Revoke
                                        </Button>
                                    </div>
                                ))
                            )}
                        </div>
                    </section>

                    {/* Per-user role and permission access modal */}
                    {accessUser && (
                        <div
                            className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4 backdrop-blur-sm"
                            onClick={closeAccess}
                        >
                            <div
                                className="glass-strong max-h-[90vh] w-full max-w-3xl overflow-y-auto rounded-3xl p-6 shadow-xl"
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
                                            <div className="mb-2">
                                                <Input
                                                    value={permQuery}
                                                    onChange={(e) => setPermQuery(e.target.value)}
                                                    placeholder="Search permissions…"
                                                    aria-label="Search permissions"
                                                    disabled={accessBusy || accessUser.id === auth?.id}
                                                />
                                            </div>
                                            <div className="grid max-h-56 gap-1 overflow-y-auto rounded-lg border border-border bg-muted/20 p-2 sm:grid-cols-2">
                                                {catalog
                                                    .filter((p) => {
                                                        const q = permQuery.trim().toLowerCase();
                                                        return !q || `${p.value} ${p.label} ${p.module}`.toLowerCase().includes(q);
                                                    })
                                                    .map((p) => {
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
                            <div className="glass-strong w-full max-w-md rounded-3xl p-6 shadow-xl" onClick={(e) => e.stopPropagation()}>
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
                                        {newRoleSlug && !slugValid && (
                                            <p className="text-xs text-danger">Use 3–40 characters: starts with a letter, then lowercase letters, digits, or underscores.</p>
                                        )}
                                        {slugTaken && (
                                            <p className="text-xs text-danger">That slug is already in use.</p>
                                        )}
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
                                    <Button variant="primary" size="sm" onClick={createRole} disabled={isLoadingOrSaving || !newRoleName || !slugValid || slugTaken}>
                                        Create
                                    </Button>
                                </div>
                            </div>
                        </div>
                    )}
                    {/* Delete role with holders: reassign first */}
                    {deleteTarget && (
                        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40 backdrop-blur-sm" onClick={() => { setDeleteTarget(null); setReassignTo(''); }}>
                            <div className="glass-strong w-full max-w-md rounded-3xl p-6 shadow-xl" onClick={(e) => e.stopPropagation()}>
                                <h3 className="text-base font-semibold mb-2">Delete “{deleteTarget.label}”?</h3>
                                <p className="text-sm text-muted-foreground mb-4">
                                    {deleteTarget.userCount} user{deleteTarget.userCount === 1 ? '' : 's'} currently hold this role. Choose the role they should move to, then delete.
                                </p>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="reassign-role">Reassign users to</label>
                                    <select
                                        id="reassign-role"
                                        className="h-11 w-full rounded-full border border-border bg-input/80 px-3 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25"
                                        value={reassignTo}
                                        onChange={(e) => setReassignTo(e.target.value)}
                                    >
                                        <option value="">Select replacement role…</option>
                                        {roles
                                            .filter((role) => role.value !== deleteTarget.role)
                                            .map((role) => (
                                                <option key={role.value} value={role.value}>{role.label}</option>
                                            ))}
                                    </select>
                                </div>
                                <div className="mt-6 flex justify-end gap-2">
                                    <Button variant="secondary" size="sm" onClick={() => { setDeleteTarget(null); setReassignTo(''); }} disabled={isLoadingOrSaving}>
                                        Cancel
                                    </Button>
                                    <Button
                                        variant="danger"
                                        size="sm"
                                        disabled={isLoadingOrSaving || !reassignTo}
                                        onClick={() => void performDeleteRole(deleteTarget.role, reassignTo)}
                                    >
                                        Reassign &amp; delete
                                    </Button>
                                </div>
                            </div>
                        </div>
                    )}
                </>
            )}

            <ConfirmDialog
                open={confirmAction !== null}
                title={confirmAction?.title ?? ''}
                description={confirmAction?.description ?? ''}
                confirmLabel={confirmAction?.confirmLabel ?? 'Confirm'}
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
