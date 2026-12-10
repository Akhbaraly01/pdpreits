import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { roleLabel, type RbacMatrixRow } from '@/lib/rbac';
import { RotateCcw, ShieldCheck, UserCog, UserMinus, UserPlus, Users, X } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

export interface ManageRoleUser {
    id: number;
    name: string;
    email?: string;
    role?: string;
    role_label?: string;
    status?: string;
    status_label?: string;
}

export interface ManageRolePermission {
    value: string;
    label?: string;
    module?: string;
}

export interface RolePermissionChanges {
    grant: string[];
    deny: string[];
    inherit: string[];
}

type AccessState = 'granted' | 'denied' | 'inherited';

interface Props {
    open: boolean;
    onClose: () => void;
    row: RbacMatrixRow | null;
    denied: string[];
    catalogItems: ManageRolePermission[];
    users: ManageRoleUser[];
    allUsers: ManageRoleUser[];
    saving: boolean;
    resetting: boolean;
    onSavePermissions: (role: string, changes: RolePermissionChanges) => Promise<boolean>;
    onReset: (role: string) => void;
    onManageUser: (user: ManageRoleUser) => void;
    onRevokeUser: (user: ManageRoleUser) => void;
    onAssignUser: (userId: number) => Promise<boolean>;
}

const SELECT_CLASS =
    'h-11 w-full rounded-full border border-border bg-input/80 px-3 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60';

const initialsFor = (name: string): string =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('') || '?';

export function ManageRoleSheet({
    open,
    onClose,
    row,
    denied,
    catalogItems,
    users,
    allUsers,
    saving,
    resetting,
    onSavePermissions,
    onReset,
    onManageUser,
    onRevokeUser,
    onAssignUser,
}: Props) {
    const [tab, setTab] = useState<'permissions' | 'users'>('permissions');
    const [selection, setSelection] = useState<Record<string, AccessState>>({});
    const [initialSelection, setInitialSelection] = useState<Record<string, AccessState>>({});
    const [filter, setFilter] = useState('');
    const [moduleFilter, setModuleFilter] = useState('all');
    const [stateFilter, setStateFilter] = useState<'all' | AccessState>('all');
    const [assignUserId, setAssignUserId] = useState('');
    const [assignBusy, setAssignBusy] = useState(false);

    useEffect(() => {
        if (!open || !row) return;
        const deniedSet = new Set(denied);
        const grantedSet = new Set(row.permissions);
        const next: Record<string, AccessState> = {};
        for (const item of catalogItems) {
            next[item.value] = grantedSet.has(item.value)
                ? 'granted'
                : deniedSet.has(item.value)
                  ? 'denied'
                  : 'inherited';
        }
        setSelection(next);
        setInitialSelection(next);
        setTab('permissions');
        setFilter('');
        setModuleFilter('all');
        setStateFilter('all');
        setAssignUserId('');
    }, [open, row?.role, row?.permissions, denied, catalogItems]);

    const modules = useMemo(
        () => Array.from(new Set(catalogItems.map((item) => item.module?.split('.')[0] ?? item.value.split('.')[0]))).sort(),
        [catalogItems],
    );

    const filteredItems = useMemo(() => {
        const query = filter.trim().toLowerCase();
        return catalogItems.filter((item) => {
            const module = item.module?.split('.')[0] ?? item.value.split('.')[0];
            if (moduleFilter !== 'all' && module !== moduleFilter) return false;
            if (query && !`${item.value} ${item.label ?? ''} ${item.module ?? ''}`.toLowerCase().includes(query)) return false;
            if (stateFilter !== 'all' && selection[item.value] !== stateFilter) return false;
            return true;
        });
    }, [catalogItems, filter, moduleFilter, selection, stateFilter]);

    const groupedItems = useMemo(() => {
        const groups = new Map<string, ManageRolePermission[]>();
        for (const item of filteredItems) {
            const module = item.module?.split('.')[0] ?? item.value.split('.')[0];
            const bucket = groups.get(module);
            if (bucket) bucket.push(item);
            else groups.set(module, [item]);
        }
        return Array.from(groups, ([module, permissions]) => ({ module, permissions }));
    }, [filteredItems]);

    const assignableUsers = useMemo(() => {
        const assignedIds = new Set(users.map((user) => user.id));
        return allUsers.filter((user) => !assignedIds.has(user.id));
    }, [allUsers, users]);

    if (!open || !row) return null;

    const changes: RolePermissionChanges = {
        grant: catalogItems.filter((item) => selection[item.value] === 'granted' && initialSelection[item.value] !== 'granted').map((item) => item.value),
        deny: catalogItems.filter((item) => selection[item.value] === 'denied' && initialSelection[item.value] !== 'denied').map((item) => item.value),
        inherit: catalogItems.filter((item) => selection[item.value] === 'inherited' && initialSelection[item.value] !== 'inherited').map((item) => item.value),
    };
    const hasChanges = changes.grant.length + changes.deny.length + changes.inherit.length > 0;

    const setAccessState = (permission: string, state: AccessState) => {
        setSelection((current) => ({ ...current, [permission]: state }));
    };

    const assignSelectedUser = async () => {
        if (!assignUserId || assignBusy) return;
        setAssignBusy(true);
        const ok = await onAssignUser(Number(assignUserId));
        if (ok) setAssignUserId('');
        setAssignBusy(false);
    };

    return (
        <div className="fixed inset-0 z-40" role="dialog" aria-modal="true" aria-labelledby="manage-role-title">
            <div className="absolute inset-0 bg-black/45 backdrop-blur-sm" onClick={onClose} />
            <aside className="glass-strong absolute inset-y-0 right-0 flex h-full w-full max-w-2xl flex-col overflow-y-auto rounded-none p-4 shadow-2xl sm:rounded-l-[2rem] sm:p-6">
                <div className="mb-4 flex items-start justify-between gap-3">
                    <div className="min-w-0">
                        <p className="text-xs font-semibold uppercase tracking-[0.2em] text-primary">Manage role</p>
                        <h2 id="manage-role-title" className="mt-1 truncate text-xl font-semibold text-foreground">
                            {roleLabel(row)}
                        </h2>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {row.permissions.length} granted · {denied.length} denied · {users.length} user{users.length === 1 ? '' : 's'} assigned
                        </p>
                    </div>
                    <Button variant="ghost" size="sm" onClick={onClose} aria-label="Close manage role">
                        <X className="h-4 w-4" />
                    </Button>
                </div>

                <div className="mb-4 inline-flex w-fit max-w-full items-center gap-1 rounded-full border border-border/70 bg-background/60 p-1 backdrop-blur-md" role="tablist" aria-label="Manage role sections">
                    <button
                        type="button"
                        role="tab"
                        aria-selected={tab === 'permissions'}
                        onClick={() => setTab('permissions')}
                        className={`btn-3d rounded-full px-4 py-2 text-xs font-semibold transition ${tab === 'permissions' ? 'bg-primary text-primary-foreground shadow' : 'text-muted-foreground hover:text-foreground'}`}
                    >
                        <ShieldCheck className="mr-1.5 inline h-3.5 w-3.5" />
                        Permissions
                    </button>
                    <button
                        type="button"
                        role="tab"
                        aria-selected={tab === 'users'}
                        onClick={() => setTab('users')}
                        className={`btn-3d rounded-full px-4 py-2 text-xs font-semibold transition ${tab === 'users' ? 'bg-primary text-primary-foreground shadow' : 'text-muted-foreground hover:text-foreground'}`}
                    >
                        <Users className="mr-1.5 inline h-3.5 w-3.5" />
                        Users ({users.length})
                    </button>
                </div>

                {tab === 'permissions' ? (
                    <>
                        <div className="mb-4 grid gap-2 sm:grid-cols-2">
                            <Input
                                placeholder="Filter permissions…"
                                value={filter}
                                onChange={(event) => setFilter(event.target.value)}
                                aria-label="Filter permissions"
                            />
                            <select value={moduleFilter} onChange={(event) => setModuleFilter(event.target.value)} className={SELECT_CLASS} aria-label="Filter by module">
                                <option value="all">All modules</option>
                                {modules.map((module) => (
                                    <option key={module} value={module}>{module}</option>
                                ))}
                            </select>
                        </div>

                        <div className="mb-3 flex flex-wrap gap-1" role="group" aria-label="Filter by access state">
                            {(['all', 'granted', 'denied', 'inherited'] as const).map((state) => (
                                <button
                                    key={state}
                                    type="button"
                                    onClick={() => setStateFilter(state)}
                                    className={`btn-3d rounded-full px-3 py-2 text-xs font-semibold capitalize transition ${stateFilter === state ? 'bg-primary text-primary-foreground' : 'border border-border/70 bg-card/70 text-muted-foreground backdrop-blur-md hover:text-foreground'}`}
                                >
                                    {state}
                                </button>
                            ))}
                        </div>

                        <p className="mb-3 text-xs text-muted-foreground">
                            Showing {filteredItems.length} of {catalogItems.length} permissions. Grant, deny, or return each permission to the role default.
                        </p>

                        <div className="min-h-0 flex-1 space-y-5">
                            {groupedItems.length === 0 ? (
                                <p className="rounded-2xl border border-border bg-muted/30 px-4 py-6 text-center text-sm text-muted-foreground">
                                    No permissions match these filters.
                                </p>
                            ) : (
                                groupedItems.map((group) => (
                                    <section key={group.module}>
                                        <h3 className="mb-2 text-xs font-semibold uppercase tracking-wide text-muted-foreground">{group.module}</h3>
                                        <div className="space-y-2">
                                            {group.permissions.map((item) => {
                                                const state = selection[item.value] ?? 'inherited';
                                                return (
                                                    <div key={item.value} className="glass-card flex flex-col gap-2 rounded-2xl px-3 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                                                        <div className="min-w-0">
                                                            <p className="break-all font-mono text-[13px] font-medium text-foreground">{item.value}</p>
                                                            <p className="mt-0.5 text-xs capitalize text-muted-foreground">
                                                                {item.label ?? item.module ?? 'Permission'} · <span className={state === 'granted' ? 'font-semibold text-success' : state === 'denied' ? 'font-semibold text-danger' : 'font-semibold text-muted-foreground'}>{state}</span>
                                                            </p>
                                                        </div>
                                                        <div className="inline-flex shrink-0 items-center gap-1 self-start rounded-full border border-border/70 bg-background/60 p-1 backdrop-blur-md sm:self-center" role="group" aria-label={`Access for ${item.value}`}>
                                                            {(['granted', 'denied', 'inherited'] as const).map((option) => (
                                                                <button
                                                                    key={option}
                                                                    type="button"
                                                                    aria-pressed={state === option}
                                                                    disabled={saving}
                                                                    onClick={() => setAccessState(item.value, option)}
                                                                    className={`rounded-full px-3 py-1.5 text-xs font-semibold capitalize transition ${
                                                                        state === option
                                                                            ? option === 'granted'
                                                                                ? 'bg-primary text-primary-foreground shadow'
                                                                                : option === 'denied'
                                                                                  ? 'bg-danger text-white shadow'
                                                                                  : 'bg-foreground/10 text-foreground shadow'
                                                                            : 'text-muted-foreground hover:text-foreground'
                                                                    }`}
                                                                >
                                                                    {option === 'granted' ? 'Grant' : option === 'denied' ? 'Deny' : 'Inherit'}
                                                                </button>
                                                            ))}
                                                        </div>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    </section>
                                ))
                            )}
                        </div>

                        <div className="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-border/60 pt-4">
                            {!row.is_custom ? (
                                <Button variant="ghost" size="sm" disabled={resetting || saving} onClick={() => onReset(row.role)}>
                                    <RotateCcw className="h-3.5 w-3.5" /> Reset defaults
                                </Button>
                            ) : (
                                <span />
                            )}
                            <div className="flex items-center gap-2">
                                <span className="text-xs text-muted-foreground">
                                    {changes.grant.length + changes.deny.length + changes.inherit.length} change{changes.grant.length + changes.deny.length + changes.inherit.length === 1 ? '' : 's'}
                                </span>
                                <Button variant="ghost" onClick={onClose} disabled={saving}>Cancel</Button>
                                <Button
                                    disabled={!hasChanges || saving}
                                    onClick={() =>
                                        void onSavePermissions(row.role, changes).then((ok) => {
                                            if (ok) onClose();
                                        })
                                    }
                                >
                                    {saving ? 'Saving…' : 'Save changes'}
                                </Button>
                            </div>
                        </div>
                    </>
                ) : (
                    <div className="min-h-0 flex-1 space-y-4">
                        <section className="glass-card rounded-3xl p-4">
                            <h3 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                                <UserPlus className="h-4 w-4 text-primary" /> Assign user to this role
                            </h3>
                            <p className="mt-1 text-xs text-muted-foreground">Assigning a role replaces the user’s current role and applies immediately.</p>
                            <div className="mt-3 grid gap-2 sm:grid-cols-[minmax(0,1fr)_auto]">
                                <select value={assignUserId} onChange={(event) => setAssignUserId(event.target.value)} className={SELECT_CLASS} aria-label="User to assign" disabled={assignBusy}>
                                    <option value="">Select user…</option>
                                    {assignableUsers.map((user) => (
                                        <option key={user.id} value={user.id}>
                                            {user.name}{user.email ? ` (${user.email})` : ''}{user.role_label ? ` · ${user.role_label}` : ''}
                                        </option>
                                    ))}
                                </select>
                                <Button disabled={!assignUserId || assignBusy} onClick={() => void assignSelectedUser()} className="btn-3d rounded-full">
                                    {assignBusy ? 'Assigning…' : 'Assign role'}
                                </Button>
                            </div>
                        </section>

                        <section className="space-y-2">
                            <h3 className="text-sm font-semibold text-foreground">Assigned users</h3>
                            {users.length === 0 ? (
                                <p className="rounded-2xl border border-border bg-muted/30 px-4 py-6 text-center text-sm text-muted-foreground">
                                    No users are assigned to this role yet.
                                </p>
                            ) : (
                                users.map((user) => (
                                    <div key={user.id} className="glass-card flex flex-col gap-3 rounded-2xl px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                                        <div className="flex min-w-0 items-center gap-3">
                                            <span className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary/15 text-xs font-bold text-primary" aria-hidden="true">
                                                {initialsFor(user.name)}
                                            </span>
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-semibold text-foreground">{user.name}</p>
                                                <p className="truncate text-xs text-muted-foreground">{user.email ?? 'No email on record'}</p>
                                                <p className="mt-0.5 text-[11px] text-muted-foreground">
                                                    {user.role_label ?? user.role ?? roleLabel(row)}
                                                    {user.status_label ? ` · ${user.status_label}` : user.status ? ` · ${user.status}` : ''}
                                                </p>
                                            </div>
                                        </div>
                                        <div className="flex shrink-0 items-center gap-2">
                                            <Button variant="secondary" size="sm" onClick={() => onManageUser(user)} className="btn-3d rounded-full">
                                                <UserCog className="h-3.5 w-3.5" /> Permissions
                                            </Button>
                                            <Button variant="ghost" size="sm" onClick={() => onRevokeUser(user)} className="rounded-full text-danger hover:text-danger" title={`Remove ${user.name} from ${roleLabel(row)}`}>
                                                <UserMinus className="h-3.5 w-3.5" /> Remove
                                            </Button>
                                        </div>
                                    </div>
                                ))
                            )}
                        </section>
                    </div>
                )}
            </aside>
        </div>
    );
}

export default ManageRoleSheet;
