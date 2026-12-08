import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { groupCatalog, ROLE_SLUG_PATTERN, slugifyRole } from '@/lib/rbac';
import { X } from 'lucide-react';
import { useMemo, useState } from 'react';

interface Props {
    open: boolean;
    onClose: () => void;
    catalog: string[];
    creating: boolean;
    onCreate: (payload: {
        name: string;
        slug: string;
        description: string;
        permissions: string[];
    }) => Promise<boolean>;
}

export function CreateRoleSheet({ open, onClose, catalog, creating, onCreate }: Props) {
    const [name, setName] = useState('');
    const [description, setDescription] = useState('');
    const [selected, setSelected] = useState<Set<string>>(new Set());
    const [filter, setFilter] = useState('');

    const slug = useMemo(() => slugifyRole(name), [name]);
    const isValid = name.trim().length > 0 && ROLE_SLUG_PATTERN.test(slug);
    const grouped = groupCatalog(catalog);

    if (!open) return null;

    const toggle = (permission: string) => {
        const next = new Set(selected);
        if (next.has(permission)) {
            next.delete(permission);
        } else {
            next.add(permission);
        }
        setSelected(next);
    };

    const filteredGroups = grouped
        .map((g) => ({
            ...g,
            permissions: g.permissions.filter((p) => p.toLowerCase().includes(filter.toLowerCase())),
        }))
        .filter((g) => g.permissions.length > 0);

    const submit = async () => {
        if (!isValid) return;
        const ok = await onCreate({
            name: name.trim(),
            slug,
            description: description.trim(),
            permissions: Array.from(selected),
        });
        if (ok) {
            setName('');
            setDescription('');
            setSelected(new Set());
            setFilter('');
            onClose();
        }
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center">
            <div className="absolute inset-0 bg-black/50 backdrop-blur-sm" onClick={onClose} />
            <div className="relative mx-4 flex max-h-[85vh] w-full max-w-2xl flex-col rounded-3xl border border-border bg-card p-6 shadow-xl">
                <div className="mb-4 flex items-center justify-between">
                    <h2 className="text-lg font-semibold text-foreground">Create role</h2>
                    <Button variant="ghost" size="sm" onClick={onClose}>
                        <X className="h-4 w-4" />
                    </Button>
                </div>

                <div className="space-y-4">
                    <div>
                        <label className="mb-1 block text-sm font-medium text-muted">Role name</label>
                        <Input
                            value={name}
                            onChange={(e) => setName(e.target.value)}
                            placeholder="e.g. State Coordinator"
                            className="w-full"
                        />
                        {slug && <p className="mt-1 text-xs text-muted">Slug: {slug}</p>}
                    </div>
                    <div>
                        <label className="mb-1 block text-sm font-medium text-muted">Description</label>
                        <Input
                            value={description}
                            onChange={(e) => setDescription(e.target.value)}
                            placeholder="Optional description"
                            className="w-full"
                        />
                    </div>
                </div>

                <Input
                    placeholder="Filter permissions..."
                    value={filter}
                    onChange={(e) => setFilter(e.target.value)}
                    className="mb-4 mt-4"
                />

                <div className="flex-1 space-y-5 overflow-y-auto pr-2">
                    {filteredGroups.map((group) => (
                        <div key={group.module}>
                            <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-muted">
                                {group.module}
                            </p>
                            <div className="grid gap-2 sm:grid-cols-2">
                                {group.permissions.map((permission) => (
                                    <label
                                        key={permission}
                                        className={`flex cursor-pointer items-center gap-2 rounded-xl border p-3 text-sm transition ${
                                            selected.has(permission)
                                                ? 'border-primary bg-primary/5 text-foreground'
                                                : 'border-border bg-card text-muted'
                                        }`}
                                    >
                                        <input
                                            type="checkbox"
                                            className="h-4 w-4 rounded border-border text-primary focus:ring-primary"
                                            checked={selected.has(permission)}
                                            onChange={() => toggle(permission)}
                                        />
                                        <span className="flex-1">{permission}</span>
                                    </label>
                                ))}
                            </div>
                        </div>
                    ))}
                </div>

                <div className="mt-6 flex items-center justify-end gap-2 border-t border-border/60 pt-4">
                    <Button variant="ghost" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button disabled={!isValid || creating} onClick={() => void submit()}>
                        {creating ? 'Creating...' : 'Create role'}
                    </Button>
                </div>
            </div>
        </div>
    );
}

export default CreateRoleSheet;
