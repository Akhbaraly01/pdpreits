import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { diffRoleSelection, groupCatalog, roleLabel, type RbacMatrixRow } from '@/lib/rbac';
import { X } from 'lucide-react';
import { useMemo, useState } from 'react';

interface Props {
    open: boolean;
    onClose: () => void;
    row: RbacMatrixRow | null;
    denied: string[];
    catalog: string[];
    saving: boolean;
    resetting: boolean;
    onSave: (role: string, grant: string[], revoke: string[]) => Promise<boolean>;
    onReset: (role: string) => void;
}

export function ManageRoleSheet({
    open,
    onClose,
    row,
    denied,
    catalog,
    saving,
    resetting,
    onSave,
    onReset,
}: Props) {
    const [selected, setSelected] = useState<Set<string>>(new Set());
    const [filter, setFilter] = useState('');

    useMemo(() => {
        if (row) {
            setSelected(new Set(row.permissions));
        }
    }, [row?.role]);

    if (!open || !row) return null;

    const grouped = groupCatalog(catalog);
    const filteredGroups = grouped
        .map((g) => ({
            ...g,
            permissions: g.permissions.filter((p) => p.toLowerCase().includes(filter.toLowerCase())),
        }))
        .filter((g) => g.permissions.length > 0);

    const diff = diffRoleSelection(selected, row.permissions);
    const hasChanges = diff.grant.length > 0 || diff.revoke.length > 0;

    const toggle = (permission: string) => {
        const next = new Set(selected);
        if (next.has(permission)) {
            next.delete(permission);
        } else {
            next.add(permission);
        }
        setSelected(next);
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center">
            <div className="absolute inset-0 bg-black/50 backdrop-blur-sm" onClick={onClose} />
            <div className="relative mx-4 flex max-h-[85vh] w-full max-w-2xl flex-col rounded-3xl border border-border bg-card p-6 shadow-xl">
                <div className="mb-4 flex items-center justify-between">
                    <div>
                        <h2 className="text-lg font-semibold text-foreground">{roleLabel(row)}</h2>
                        <p className="text-xs text-muted">
                            {row.permissions.length} granted · {denied.length} revoked
                        </p>
                    </div>
                    <Button variant="ghost" size="sm" onClick={onClose}>
                        <X className="h-4 w-4" />
                    </Button>
                </div>

                <Input
                    placeholder="Filter permissions..."
                    value={filter}
                    onChange={(e) => setFilter(e.target.value)}
                    className="mb-4"
                />

                <div className="flex-1 space-y-5 overflow-y-auto pr-2">
                    {filteredGroups.map((group) => (
                        <div key={group.module}>
                            <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-muted">
                                {group.module}
                            </p>
                            <div className="grid gap-2 sm:grid-cols-2">
                                {group.permissions.map((permission) => {
                                    const isDenied = denied.includes(permission);
                                    const isSelected = selected.has(permission);
                                    return (
                                        <label
                                            key={permission}
                                            className={`flex cursor-pointer items-center gap-2 rounded-xl border p-3 text-sm transition ${
                                                isSelected
                                                    ? 'border-primary bg-primary/5 text-foreground'
                                                    : 'border-border bg-card text-muted'
                                            }`}
                                        >
                                            <input
                                                type="checkbox"
                                                className="h-4 w-4 rounded border-border text-primary focus:ring-primary"
                                                checked={isSelected}
                                                onChange={() => toggle(permission)}
                                            />
                                            <span className="flex-1">{permission}</span>
                                            {isDenied && !isSelected && (
                                                <span className="text-[10px] text-danger">revoked</span>
                                            )}
                                        </label>
                                    );
                                })}
                            </div>
                        </div>
                    ))}
                </div>

                <div className="mt-6 flex items-center justify-between border-t border-border/60 pt-4">
                    {!row.is_custom && (
                        <Button
                            variant="ghost"
                            size="sm"
                            disabled={resetting}
                            onClick={() => onReset(row.role)}
                        >
                            Reset defaults
                        </Button>
                    )}
                    <div className="flex items-center gap-2">
                        <Button variant="ghost" onClick={onClose}>
                            Cancel
                        </Button>
                        <Button
                            disabled={!hasChanges || saving}
                            onClick={() =>
                                onSave(row.role, diff.grant, diff.revoke).then((ok) => {
                                    if (ok) onClose();
                                })
                            }
                        >
                            {saving ? 'Saving...' : 'Save changes'}
                        </Button>
                    </div>
                </div>
            </div>
        </div>
    );
}

export default ManageRoleSheet;
