import { Head, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Select } from '@/components/ui/Select';
import { SelectItem } from '@/components/ui/Select';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Dialog } from '@/components/ui/Dialog';
import { Plus, Trash2, Edit3, Building2 } from 'lucide-react';
import type { SharedProps } from '@/types';
import { useState } from 'react';

type LgaRow = {
    id: number;
    name: string;
    code: string;
    state: { id: number; name: string } | null;
    wards_count: number;
    polling_units_count: number;
};

type StateOption = { id: number; name: string };

type Props = {
    lgas: {
        data: LgaRow[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
    states: StateOption[];
};

export default function AdminLgas({ lgas, states }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const canManage = isSuperAdmin || auth?.role === 'admin';

    const [openCreate, setOpenCreate] = useState(false);
    const [openEdit, setOpenEdit] = useState(false);
    const [openDelete, setOpenDelete] = useState(false);
    const [busy, setBusy] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState<LgaRow | null>(null);

    const [createName, setCreateName] = useState('');
    const [createCode, setCreateCode] = useState('');
    const [createState, setCreateState] = useState('');

    const [editId, setEditId] = useState<number | null>(null);
    const [editName, setEditName] = useState('');
    const [editCode, setEditCode] = useState('');
    const [editState, setEditState] = useState('');

    const handleCreate = () => {
        setBusy(true);
        router.post('/admin/lgas', {
            name: createName,
            code: createCode,
            state_id: createState,
        });
        setOpenCreate(false);
        setCreateName('');
        setCreateCode('');
        setCreateState('');
        setBusy(false);
        router.reload();
    };

    const handleUpdate = () => {
        if (!editId) return;
        setBusy(true);
        router.put(`/admin/lgas/${editId}`, {
            name: editName,
            code: editCode,
            state_id: editState,
        });
        setOpenEdit(false);
        setEditId(null);
        setEditName('');
        setEditCode('');
        setEditState('');
        setBusy(false);
        router.reload();
    };

    const handleDelete = () => {
        if (!deleteTarget) return;
        setBusy(true);
        router.delete(`/admin/lgas/${deleteTarget.id}`);
        setOpenDelete(false);
        setDeleteTarget(null);
        setBusy(false);
        router.reload();
    };

    const page = lgas;

    return (
        <AdminLayout title="LGAs">
            <Head title="LGAs" />

            <div className="mb-6">
                <div className="flex items-center justify-between gap-4">
                    <div>
                        <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Geography</p>
                        <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">Local Government Areas</h1>
                        <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                            Manage all LGAs with ward and polling unit counts for EC8C collation.
                        </p>
                    </div>
                    <Button onClick={() => setOpenCreate(true)} disabled={!canManage || busy}>
                        <Plus className="mr-2 h-4 w-4" /> Add LGA
                    </Button>
                </div>
            </div>

            <div className="glass-card rounded-3xl shadow-sm ring-1 ring-transparent overflow-hidden">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[640px] text-sm">
                        <thead className="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 text-left">LGA</th>
                                <th className="px-4 py-3 text-left">Code</th>
                                <th className="px-4 py-3 text-left">State</th>
                                <th className="px-4 py-3 text-left tabular-nums">Wards</th>
                                <th className="px-4 py-3 text-left tabular-nums">Polling Units</th>
                                <th className="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {page.data.map((l) => (
                                <tr key={l.id} className="hover:bg-muted/30">
                                    <td className="px-4 py-3">
                                        <div className="flex items-center gap-3">
                                            <div className="h-8 w-8 rounded-full bg-muted flex items-center justify-center text-sm font-medium">
                                                <Building2 className="h-4 w-4 text-muted-foreground" />
                                            </div>
                                            <p className="text-sm font-medium text-foreground">{l.name}</p>
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground font-mono">{l.code}</td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">{l.state?.name || '—'}</td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground tabular-nums">{l.wards_count}</td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground tabular-nums">{l.polling_units_count}</td>
                                    <td className="px-4 py-3 text-right">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() => {
                                                setEditId(l.id);
                                                setEditName(l.name);
                                                setEditCode(l.code);
                                                setEditState(String(l.state?.id ?? ''));
                                                setOpenEdit(true);
                                            }}
                                            disabled={!canManage}
                                        >
                                            <Edit3 className="mr-1 h-3.5 w-3.5" /> Edit
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="danger"
                                            onClick={() => {
                                                setDeleteTarget(l);
                                                setOpenDelete(true);
                                            }}
                                            disabled={!canManage}
                                        >
                                            <Trash2 className="mr-1 h-3.5 w-3.5" /> Delete
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                            {page.data.length === 0 && (
                                <tr>
                                    <td colSpan={6} className="px-4 py-8 text-center text-muted-foreground">
                                        No LGAs found.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {page.last_page > 1 && (
                    <div className="border-t border-border/60 bg-muted/30 px-4 py-3 flex items-center justify-between text-sm">
                        <p className="text-muted-foreground">
                            Showing {page.data.length} of {page.total} LGAs
                        </p>
                        <div className="flex gap-1">
                            {page.current_page > 1 && (
                                <Button size="sm" onClick={() => router.get('/admin/lgas', { page: page.current_page - 1 }, { preserveScroll: true })}>
                                    Prev
                                </Button>
                            )}
                            <span className="px-2 text-muted-foreground">
                                Page {page.current_page} of {page.last_page}
                            </span>
                            {page.current_page < page.last_page && (
                                <Button size="sm" onClick={() => router.get('/admin/lgas', { page: page.current_page + 1 }, { preserveScroll: true })}>
                                    Next
                                </Button>
                            )}
                        </div>
                    </div>
                )}
            </div>

            <Dialog open={openCreate} title="Create LGA" onClose={() => setOpenCreate(false)} busy={busy}>
                <div className="space-y-4">
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">LGA Name</label>
                        <Input
                            value={createName}
                            onChange={(e) => setCreateName(e.target.value)}
                            placeholder="e.g. Ikeja"
                            disabled={busy}
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">LGA Code</label>
                        <Input
                            value={createCode}
                            onChange={(e) => setCreateCode(e.target.value)}
                            placeholder="e.g. LA-01"
                            disabled={busy}
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">State</label>
                        <Select
                            value={createState}
                            onValueChange={(value) => setCreateState(String(value ?? ''))}
                            disabled={busy}
                        >
                            {states.map((s) => (
                                <SelectItem key={s.id} value={String(s.id)}>
                                    {s.name}
                                </SelectItem>
                            ))}
                        </Select>
                    </div>
                </div>
                <div className="mt-6 flex justify-end gap-2">
                    <Button type="button" variant="secondary" size="sm" onClick={() => setOpenCreate(false)} disabled={busy}>
                        Cancel
                    </Button>
                    <Button type="button" onClick={handleCreate} disabled={busy || !createName || !createCode || !createState}>
                        {busy ? 'Creating…' : 'Create LGA'}
                    </Button>
                </div>
            </Dialog>

            <Dialog open={openEdit} title="Edit LGA" onClose={() => setOpenEdit(false)} busy={busy}>
                <div className="space-y-4">
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">LGA Name</label>
                        <Input
                            value={editName}
                            onChange={(e) => setEditName(e.target.value)}
                            disabled={busy}
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">LGA Code</label>
                        <Input
                            value={editCode}
                            onChange={(e) => setEditCode(e.target.value)}
                            disabled={busy}
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">State</label>
                        <Select
                            value={editState}
                            onValueChange={(value) => setEditState(String(value ?? ''))}
                            disabled={busy}
                        >
                            {states.map((s) => (
                                <SelectItem key={s.id} value={String(s.id)}>
                                    {s.name}
                                </SelectItem>
                            ))}
                        </Select>
                    </div>
                </div>
                <div className="mt-6 flex justify-end gap-2">
                    <Button type="button" variant="secondary" size="sm" onClick={() => setOpenEdit(false)} disabled={busy}>
                        Cancel
                    </Button>
                    <Button type="button" onClick={handleUpdate} disabled={busy || !editId}>
                        {busy ? 'Updating…' : 'Save Changes'}
                    </Button>
                </div>
            </Dialog>

            <ConfirmDialog
                open={openDelete}
                title="Delete LGA"
                description={`Are you sure you want to delete "${deleteTarget?.name}"? This cannot be undone if it has wards.`}
                onCancel={() => setOpenDelete(false)}
                onConfirm={handleDelete}
                busy={busy}
                confirmLabel="Delete"
            />
        </AdminLayout>
    );
}
