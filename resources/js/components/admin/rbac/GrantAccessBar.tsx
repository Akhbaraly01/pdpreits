import { useMemo, useState } from 'react';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { roleLabel, type RbacMatrixRow } from '@/lib/rbac';
import { Plus, Search, Slash, Undo2 } from 'lucide-react';

export type QuickAction = 'grant' | 'deny' | 'clear';

export interface QuickActionOptions {
    expiresAt?: string | null;
    note?: string | null;
}

export interface GrantAccessUser {
    id: number;
    name: string;
    email?: string;
    role_label?: string;
    role?: string;
}

export interface GrantAccessPermission {
    value: string;
    label?: string;
    module?: string;
}

interface Props {
    rows: RbacMatrixRow[];
    users: GrantAccessUser[];
    catalogItems: GrantAccessPermission[];
    busy: boolean;
    onQuickAction: (
        target: { type: 'role' | 'user'; value: string },
        action: QuickAction,
        permission: string,
        options: QuickActionOptions,
    ) => Promise<boolean>;
}

const SELECT_CLASS =
    'h-11 min-w-0 glass-card rounded-full px-3 py-2 text-sm text-foreground ' +
    'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:opacity-60';

const ACTIONS: { value: QuickAction; label: string }[] = [
    { value: 'grant', label: 'Grant' },
    { value: 'deny', label: 'Deny' },
    { value: 'clear', label: 'Clear' },
];

export function GrantAccessBar({ rows, users, catalogItems, busy, onQuickAction }: Props) {
    const [targetType, setTargetType] = useState<'role' | 'user'>('role');
    const [targetValue, setTargetValue] = useState('');
    const [action, setAction] = useState<QuickAction>('grant');
    const [permission, setPermission] = useState('');
    const [permissionSearch, setPermissionSearch] = useState('');
    const [expiry, setExpiry] = useState('');
    const [note, setNote] = useState('');
    const [submitting, setSubmitting] = useState(false);

    const filteredPermissions = useMemo(() => {
        const query = permissionSearch.trim().toLowerCase();
        if (!query) return catalogItems;
        return catalogItems.filter((item) =>
            `${item.value} ${item.label ?? ''} ${item.module ?? ''}`.toLowerCase().includes(query),
        );
    }, [catalogItems, permissionSearch]);

    const submit = async () => {
        if (!targetValue || !permission || submitting || busy) return;
        setSubmitting(true);
        const ok = await onQuickAction(
            { type: targetType, value: targetValue },
            action,
            permission,
            {
                expiresAt: expiry ? new Date(expiry).toISOString() : null,
                note: note.trim() ? note.trim() : null,
            },
        );
        if (ok) {
            setPermission('');
            setPermissionSearch('');
            setExpiry('');
            setNote('');
        }
        setSubmitting(false);
    };

    const actionIcon = action === 'grant' ? <Plus className="h-4 w-4" /> : action === 'deny' ? <Slash className="h-4 w-4" /> : <Undo2 className="h-4 w-4" />;
    const actionLabel = submitting
        ? 'Applying…'
        : action === 'grant'
          ? 'Grant'
          : action === 'deny'
            ? 'Deny'
            : 'Clear';

    return (
        <section className="glass-card mb-6 rounded-3xl p-4 sm:p-5" aria-labelledby="quick-grant-heading">
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="quick-grant-heading" className="text-base font-semibold text-foreground">
                        Quick Access Actions
                    </h2>
                    <p className="mt-1 text-xs text-muted-foreground">
                        Grant, deny, or clear one permission for a role or an individual user. Changes apply immediately.
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <div className="inline-flex items-center gap-1 rounded-full border border-border/70 bg-background/60 p-1 backdrop-blur-md" role="group" aria-label="Target type">
                        {(['role', 'user'] as const).map((type) => (
                            <button
                                key={type}
                                type="button"
                                aria-pressed={targetType === type}
                                onClick={() => {
                                    setTargetType(type);
                                    setTargetValue('');
                                }}
                                className={`btn-3d rounded-full px-4 py-2 text-xs font-semibold capitalize transition ${
                                    targetType === type
                                        ? 'bg-primary text-primary-foreground shadow'
                                        : 'text-muted-foreground hover:text-foreground'
                                }`}
                            >
                                {type}
                            </button>
                        ))}
                    </div>
                    <div className="inline-flex items-center gap-1 rounded-full border border-border/70 bg-background/60 p-1 backdrop-blur-md" role="group" aria-label="Action">
                        {ACTIONS.map((option) => (
                            <button
                                key={option.value}
                                type="button"
                                aria-pressed={action === option.value}
                                onClick={() => setAction(option.value)}
                                className={`btn-3d rounded-full px-4 py-2 text-xs font-semibold capitalize transition ${
                                    action === option.value
                                        ? option.value === 'deny'
                                            ? 'bg-danger text-white shadow'
                                            : 'bg-primary text-primary-foreground shadow'
                                        : 'text-muted-foreground hover:text-foreground'
                                }`}
                            >
                                {option.label}
                            </button>
                        ))}
                    </div>
                </div>
            </div>

            <div className="grid gap-2 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)_auto]">
                {targetType === 'role' ? (
                    <select
                        value={targetValue}
                        onChange={(event) => setTargetValue(event.target.value)}
                        aria-label="Role"
                        disabled={busy || submitting}
                        className={`${SELECT_CLASS} w-full`}
                    >
                        <option value="">Select role…</option>
                        {rows.map((row) => (
                            <option key={row.role} value={row.role}>
                                {roleLabel(row)}
                            </option>
                        ))}
                    </select>
                ) : (
                    <select
                        value={targetValue}
                        onChange={(event) => setTargetValue(event.target.value)}
                        aria-label="User"
                        disabled={busy || submitting}
                        className={`${SELECT_CLASS} w-full`}
                    >
                        <option value="">Select user…</option>
                        {users.map((user) => (
                            <option key={user.id} value={user.id}>
                                {user.name}
                                {user.email ? ` (${user.email})` : ''}
                                {user.role_label ? ` · ${user.role_label}` : ''}
                            </option>
                        ))}
                    </select>
                )}

                <div className="grid gap-2 sm:grid-cols-2">
                    <label className="relative block">
                        <span className="sr-only">Search permissions</span>
                        <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                        <input
                            value={permissionSearch}
                            onChange={(event) => setPermissionSearch(event.target.value)}
                            placeholder="Search permissions…"
                            disabled={busy || submitting}
                            className="h-11 w-full rounded-full border border-border bg-input/80 pl-10 pr-4 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60"
                        />
                    </label>
                    <select
                        value={permission}
                        onChange={(event) => setPermission(event.target.value)}
                        aria-label="Permission"
                        disabled={busy || submitting}
                        className={`${SELECT_CLASS} w-full`}
                    >
                        <option value="">Select permission…</option>
                        {filteredPermissions.map((item) => (
                            <option key={item.value} value={item.value}>
                                {item.value}
                            </option>
                        ))}
                    </select>
                </div>

                <Button
                    variant={action === 'deny' ? 'danger' : action === 'clear' ? 'secondary' : 'primary'}
                    disabled={!targetValue || !permission || busy || submitting}
                    onClick={() => void submit()}
                    className="btn-3d flex h-11 items-center justify-center gap-2 rounded-full px-5"
                >
                    {actionIcon}
                    {actionLabel}
                </Button>
            </div>

            {targetType === 'user' && action === 'grant' && (
                <div className="mt-3 grid gap-2 sm:grid-cols-2">
                    <div className="space-y-1">
                        <label className="text-xs font-medium text-foreground" htmlFor="quick-user-expiry">
                            Grant expiry (optional; empty = permanent)
                        </label>
                        <Input
                            id="quick-user-expiry"
                            type="datetime-local"
                            value={expiry}
                            onChange={(event) => setExpiry(event.target.value)}
                            disabled={busy || submitting}
                        />
                    </div>
                    <div className="space-y-1">
                        <label className="text-xs font-medium text-foreground" htmlFor="quick-user-note">
                            Audit note (optional)
                        </label>
                        <Input
                            id="quick-user-note"
                            value={note}
                            onChange={(event) => setNote(event.target.value)}
                            placeholder="Reason for this grant"
                            disabled={busy || submitting}
                        />
                    </div>
                </div>
            )}

            <p className="mt-3 text-xs leading-relaxed text-muted-foreground">
                {action === 'grant' && 'Role grants update every user with that role. User grants create an individual override for only the selected account.'}
                {action === 'deny' && 'Denying blocks the permission immediately — for a role it is stored as an explicit deny; for a user it overrides their role until re-granted or cleared.'}
                {action === 'clear' && 'Clearing removes the explicit grant/deny so the built-in role default applies again (for roles) or the user inherits their role access (for users).'}
            </p>
        </section>
    );
}

export default GrantAccessBar;
