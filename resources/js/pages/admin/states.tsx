import { Head, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Dialog } from '@/components/ui/Dialog';
import { Plus, Trash2, Edit3, Map } from 'lucide-react';
import type { SharedProps } from '@/types';
import { useState } from 'react';

type StateRow = {
    id: number;
    name: string;
    code: string;
    lgas_count: number;
    wards_count: number;
    polling_units_count: number;
    registered_voters: number;
};

type Props = {
    states: StateRow[];
};

export default function AdminStates({ states }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const canManage = isSuperAdmin || auth?.role === 'admin';

    const [openCreate, setOpenCreate] = useState(false);
    const [openEdit, setOpenEdit] = useState(false);
    const [openDelete, setOpenDelete] = useState(false);
    const [busy, setBusy] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState<StateRow | null>(null);

    const [createName, setCreateName] = useState('');
    const [createCode, setCreateCode] = useState('');

    const [editId, setEditId] = useState<number | null>(null);
    const [editName, setEditName] = useState('');
    const [editCode, setEditCode] = useState('');

    const handleCreate = () => {
        setBusy(true);
        router.post('/admin/states', {
            name: createName,
            code: createCode,
        });
        setOpenCreate(false);
        setCreateName('');
        setCreateCode('');
        setBusy(false);
        router.reload();
    };

    const handleUpdate = () => {
        if (!editId) return;
        setBusy(true);
        router.put(`/admin/states/${editId}`, {
            name: editName,
            code: editCode,
        });
        setOpenEdit(false);
        setEditId(null);
        setEditName('');
        setEditCode('');
        setBusy(false);
        router.reload();
    };

    const handleDelete = () => {
        if (!deleteTarget) return;
        setBusy(true);
        router.delete(`/admin/states/${deleteTarget.id}`);
        setOpenDelete(false);
        setDeleteTarget(null);
        setBusy(false);
        router.reload();
    };

    return (
        <AdminLayout title="States">
            <Head title="States" />

            <div className="mb-6">
                <div className="flex items-center justify-between gap-4">
                    <div>
                        <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Geography</p>
                        <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">States</h1>
                        <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                            Manage all 37 states and FCT with LGA counts for EC8D collation.
                        </p>
                    </div>
                    <Button onClick={() => setOpenCreate(true)} disabled={!canManage || busy}>
                        <Plus className="mr-2 h-4 w-4" /> Add State
                    </Button>
                </div>
            </div>

            <div className="glass-card rounded-3xl shadow-sm ring-1 ring-transparent overflow-hidden">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[640px] text-sm">
                        <thead className="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 text-left">State</th>
                                <th className="px-4 py-3 text-left">Code</th>
                                <th className="px-4 py-3 text-left tabular-nums">LGAs</th>
                                <th className="px-4 py-3 text-left tabular-nums">Wards</th>
                                <th className="px-4 py-3 text-left tabular-nums">Polling Units</th>
                                <th className="px-4 py-3 text-left tabular-nums">Registered Voters</th>
                                <th className="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {states.map((s) => (
                                <tr key={s.id} className="hover:bg-muted/30">
                                    <td className="px-4 py-3">
                                        <div className="flex items-center gap-3">
                                            <div className="h-8 w-8 rounded-full bg-muted flex items-center justify-center text-sm font-medium">
                                                <Map className="h-4 w-4 text-muted-foreground" />
                                            </div>
                                            <p className="text-sm font-medium text-foreground">{s.name}</p>
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground font-mono">{s.code}</td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground tabular-nums">{s.lgas_count}</td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground tabular-nums">{s.wards_count}</td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground tabular-nums">{s.polling_units_count}</td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground tabular-nums">
                                        {new Intl.NumberFormat('en-NG').format(s.registered_voters)}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() => {
                                                setEditId(s.id);
                                                setEditName(s.name);
                                                setEditCode(s.code);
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
                                                setDeleteTarget(s);
                                                setOpenDelete(true);
                                            }}
                                            disabled={!canManage}
                                        >
                                            <Trash2 className="mr-1 h-3.5 w-3.5" /> Delete
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                            {states.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="px-4 py-8 text-center text-muted-foreground">
                                        No states found.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            <Dialog open={openCreate} title="Create State" onClose={() => setOpenCreate(false)} busy={busy}>
                <div className="space-y-4">
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">State Name</label>
                        <Input
                            value={createName}
                            onChange={(e) => setCreateName(e.target.value)}
                            placeholder="e.g. Lagos"
                            disabled={busy}
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">State Code</label>
                        <Input
                            value={createCode}
                            onChange={(e) => setCreateCode(e.target.value)}
                            placeholder="e.g. LA"
                            disabled={busy}
                        />
                    </div>
                </div>
                <div className="mt-6 flex justify-end gap-2">
                    <Button type="button" variant="secondary" size="sm" onClick={() => setOpenCreate(false)} disabled={busy}>
                        Cancel
                    </Button>
                    <Button type="button" onClick={handleCreate} disabled={busy || !createName || !createCode}>
                        {busy ? 'Creating…' : 'Create State'}
                    </Button>
                </div>
            </Dialog>

            <Dialog open={openEdit} title="Edit State" onClose={() => setOpenEdit(false)} busy={busy}>
                <div className="space-y-4">
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">State Name</label>
                        <Input
                            value={editName}
                            onChange={(e) => setEditName(e.target.value)}
                            disabled={busy}
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">State Code</label>
                        <Input
                            value={editCode}
                            onChange={(e) => setEditCode(e.target.value)}
                            disabled={busy}
                        />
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
                title="Delete State"
                description={`Are you sure you want to delete "${deleteTarget?.name}"? This cannot be undone if it has LGAs.`}
                onCancel={() => setOpenDelete(false)}
                onConfirm={handleDelete}
                busy={busy}
                confirmLabel="Delete"
            />
        </AdminLayout>
    );
}
