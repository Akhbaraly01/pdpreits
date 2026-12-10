import { roleBadge, roleLabel, type RbacMatrixRow } from '@/lib/rbac';
import { Button } from '@/components/ui/Button';
import { Lock, RotateCcw, Trash2, Users, Wand2 } from 'lucide-react';
import { DeniedPermissionChip, PermissionChip } from './PermissionChip';

interface Props {
    row: RbacMatrixRow;
    denied: string[];
    busy: boolean;
    canManageCore?: boolean;
    highlightQuery?: string;
    onManage: () => void;
    onDelete: () => void;
    onRestore: () => void;
    onRestorePermission: (permission: string) => void;
}

const AVATAR_CLASSES: Record<string, string> = {
    super_admin: 'bg-danger/15 text-danger',
    admin: 'bg-primary/15 text-primary',
    party_admin: 'bg-rose-500/15 text-rose-600 dark:text-rose-300',
    analyst_admin: 'bg-sky-500/15 text-sky-600 dark:text-sky-300',
    state_admin: 'bg-indigo-500/15 text-indigo-600 dark:text-indigo-300',
    lga_admin: 'bg-cyan-500/15 text-cyan-600 dark:text-cyan-300',
    situation_room_admin: 'bg-amber-500/15 text-amber-600 dark:text-amber-300',
    super_agent: 'bg-orange-500/15 text-orange-600 dark:text-orange-300',
    agent: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-300',
    viewer: 'bg-muted text-muted-foreground',
};

const VISIBLE_GRANTED = 6;
const VISIBLE_DENIED = 3;

export function RoleCard({
    row,
    denied,
    busy,
    canManageCore = false,
    highlightQuery = '',
    onManage,
    onDelete,
    onRestore,
    onRestorePermission,
}: Props) {
    const badge = roleBadge(row);
    const label = roleLabel(row);
    const visibleGranted = row.permissions.slice(0, VISIBLE_GRANTED);
    const hiddenGranted = row.permissions.length - visibleGranted.length;
    const visibleDenied = denied.slice(0, VISIBLE_DENIED);
    const hiddenDenied = denied.length - visibleDenied.length;
    const isCustom = row.is_custom === true;
    const isRetired = row.is_retired === true;
    const userCount = row.user_count ?? 0;
    const query = highlightQuery.trim().toLowerCase();
    const avatarClassName = AVATAR_CLASSES[row.role] ?? 'bg-violet-500/15 text-violet-600 dark:text-violet-300';

    return (
        <div className="glass-card lift-3d flex h-full flex-col gap-3 rounded-3xl p-4">
            <div className="flex items-start justify-between gap-2">
                <div className="flex min-w-0 items-center gap-3">
                    <span
                        aria-hidden="true"
                        className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl text-sm font-bold uppercase ${avatarClassName}`}
                    >
                        {label.slice(0, 1)}
                    </span>
                    <div className="min-w-0">
                        <h3 className="truncate text-sm font-semibold text-foreground">{label}</h3>
                        <p className="flex items-center gap-1 text-xs text-muted">
                            <Users className="h-3 w-3 shrink-0" aria-hidden="true" />
                            {userCount} user{userCount === 1 ? '' : 's'}
                            <span aria-hidden="true">·</span>
                            {row.permissions.length} permission
                            {row.permissions.length === 1 ? '' : 's'}
                        </p>
                    </div>
                </div>
                <span
                    className={`shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide ${badge.className}`}
                >
                    {badge.label}
                </span>
            </div>

            {isRetired && (
                <p className="rounded-lg bg-danger/10 px-2.5 py-1.5 text-[11px] font-medium text-danger">
                    Retired - hidden from every role picker. A super admin can restore it.
                </p>
            )}

            <div className="flex flex-1 flex-wrap content-start gap-1.5">
                {row.permissions.length === 0 && denied.length === 0 ? (
                    <p className="text-xs text-muted">No explicit grants.</p>
                ) : (
                    <>
                        {visibleGranted.map((permission) => (
                            <PermissionChip
                                key={permission}
                                permission={permission}
                                highlighted={query !== '' && permission.toLowerCase().includes(query)}
                            />
                        ))}
                        {hiddenGranted > 0 ? (
                            <button
                                type="button"
                                onClick={onManage}
                                className="inline-flex items-center rounded-full bg-muted px-2.5 py-0.5 text-[11px] font-medium text-muted transition-colors hover:bg-border hover:text-foreground"
                            >
                                +{hiddenGranted} more
                            </button>
                        ) : null}
                        {visibleDenied.map((permission) => (
                            <DeniedPermissionChip
                                key={`denied:${permission}`}
                                permission={permission}
                                disabled={busy}
                                onRestore={() => onRestorePermission(permission)}
                            />
                        ))}
                        {hiddenDenied > 0 ? (
                            <button
                                type="button"
                                onClick={onManage}
                                className="inline-flex items-center rounded-full bg-muted px-2.5 py-0.5 text-[11px] font-medium text-muted line-through transition-colors hover:bg-border hover:text-foreground"
                            >
                                +{hiddenDenied} revoked
                            </button>
                        ) : null}
                    </>
                )}
            </div>

            <div className="flex items-center gap-2 border-t border-border/60 pt-3">
                <Button
                    variant="secondary"
                    size="sm"
                    className="flex-1"
                    onClick={onManage}
                >
                    <Wand2 className="h-3.5 w-3.5" />
                    Manage
                </Button>
                {isCustom ? (
                    <Button
                        variant="ghost"
                        size="sm"
                        className="text-muted hover:text-danger"
                        disabled={busy}
                        title={`Delete ${label}`}
                        onClick={onDelete}
                    >
                        <Trash2 className="h-3.5 w-3.5" />
                        Delete
                    </Button>
                ) : (
                    <>
                        <span
                            className="inline-flex items-center gap-1.5 px-2 py-1 text-xs text-muted"
                            title="Built-in roles are protected"
                        >
                            <Lock className="h-3.5 w-3.5" aria-hidden="true" />
                            Protected
                        </span>
                        {canManageCore && (
                            <Button
                                variant="ghost"
                                size="sm"
                                className="text-muted hover:text-danger"
                                disabled={busy}
                                title={`Reset ${label} defaults`}
                                onClick={onRestore}
                            >
                                <RotateCcw className="h-3.5 w-3.5" />
                                Reset
                            </Button>
                        )}
                    </>
                )}
            </div>
        </div>
    );
}

export default RoleCard;
