import { Head, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Select, SelectItem } from '@/components/ui/Select';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Dialog } from '@/components/ui/Dialog';
import { Plus, Trash2, Edit3, MapPin } from 'lucide-react';
import type { SharedProps } from '@/types';
import { useState } from 'react';

type PollingUnitRow = {
    id: number;
    name: string;
    code: string;
    registered_voters: number;
    ward: { id: number; name: string; code: string } | null;
    lga: { id: number; name: string; code: string } | null;
    state: { id: number; name: string; code: string } | null;
};

type Option = {
    id: number | string;
    name: string;
    code?: string;
    state_id?: number;
    lga_id?: number;
    state: { id: number; name: string } | null;
};

type Props = {
    pollingUnits: { data: PollingUnitRow[]; links: any[]; current_page: number; last_page: number; total: number };
    states: Option[];
    lgas: Option[];
    wards: Option[];
    filters: { state_id: string; lga_id: string; ward_id: string };
};

export default function AdminPollingUnits({ pollingUnits, states, lgas, wards, filters }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const canManage = isSuperAdmin || auth?.role === 'admin';

    const [openCreate, setOpenCreate] = useState(false);
    const [openEdit, setOpenEdit] = useState(false);
    const [openDelete, setOpenDelete] = useState(false);
    const [busy, setBusy] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState<PollingUnitRow | null>(null);

    const [createName, setCreateName] = useState('');
    const [createCode, setCreateCode] = useState('');
    const [createWard, setCreateWard] = useState('');
    const [createVoters, setCreateVoters] = useState('');

    const [editId, setEditId] = useState<number | null>(null);
    const [editName, setEditName] = useState('');
    const [editCode, setEditCode] = useState('');
    const [editWard, setEditWard] = useState('');
    const [editVoters, setEditVoters] = useState('');

    const wardOptions = wards.filter((w) => !filters.lga_id || true);

    const handleCreate = () => {
        setBusy(true);
        router.post('/admin/polling-units', {
            name: createName,
            code: createCode,
            ward_id: createWard,
            registered_voters: createVoters ? Number(createVoters) : 0,
        });
        setOpenCreate(false);
        setCreateName('');
        setCreateCode('');
        setCreateWard('');
        setCreateVoters('');
        setBusy(false);
        router.reload();
    };

    const handleUpdate = () => {
        if (!editId) return;
        setBusy(true);
        router.put(`/admin/polling-units/${editId}`, {
            name: editName,
            code: editCode,
            ward_id: editWard,
            registered_voters: editVoters ? Number(editVoters) : 0,
        });
        setOpenEdit(false);
        setEditId(null);
        setEditName('');
        setEditCode('');
        setEditWard('');
        setEditVoters('');
        setBusy(false);
        router.reload();
    };

    const handleDelete = () => {
        if (!deleteTarget) return;
        setBusy(true);
        router.delete(`/admin/polling-units/${deleteTarget.id}`);
        setOpenDelete(false);
        setDeleteTarget(null);
        setBusy(false);
        router.reload();
    };

    const page = pollingUnits;
    const wardById = Object.fromEntries(wards.map((w) => [w.id, w]));
    const lgaById = Object.fromEntries(lgas.map((l) => [l.id, l]));
    const stateById = Object.fromEntries(states.map((s) => [s.id, s]));

    return (
        <AdminLayout title="Polling Units">
            <Head title="Polling Units" />

            <div className="mb-6">
                <div className="flex items-center justify-between gap-4">
                    <div>
                        <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Geography</p>
                        <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">Polling Units</h1>
                        <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                            Manage polling units across wards. Each polling unit is the lowest level of result collation.
                        </p>
                    </div>
                    <Button onClick={() => setOpenCreate(true)} disabled={!canManage || busy}>
                        <Plus className="mr-2 h-4 w-4" /> Add Polling Unit
                    </Button>
                </div>
            </div>

            <div className="glass-card rounded-3xl shadow-sm ring-1 ring-transparent overflow-hidden">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[750px] text-sm">
                        <thead className="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 text-left">Polling Unit</th>
                                <th className="px-4 py-3 text-left">Code</th>
                                <th className="px-4 py-3 text-left">Ward</th>
                                <th className="px-4 py-3 text-left">LGA</th>
                                <th className="px-4 py-3 text-left">State</th>
                                <th className="px-4 py-3 text-left tabular-nums">Registered Voters</th>
                                <th className="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {page.data.map((pu) => {
                                const ward = wardById[pu.ward?.id ?? 0];
                                const lga = lgaById[ward?.lga_id ?? 0];
                                const state = stateById[lga?.state_id ?? 0];
                                return (
                                    <tr key={pu.id} className="hover:bg-muted/30">
                                        <td className="px-4 py-3">
                                            <div className="flex items-center gap-3">
                                                <div className="h-8 w-8 rounded-full bg-muted flex items-center justify-center text-sm font-medium">
                                                    <MapPin className="h-4 w-4 text-muted-foreground" />
                                                </div>
                                                <p className="text-sm font-medium text-foreground">{pu.name}</p>
                                            </div>
                                        </td>
                                        <td className="px-4 py-3 text-sm text-muted-foreground font-mono">{pu.code}</td>
                                        <td className="px-4 py-3 text-sm text-muted-foreground">{ward?.name ?? '—'}</td>
                                        <td className="px-4 py-3 text-sm text-muted-foreground">{lga?.name ?? '—'}</td>
                                        <td className="px-4 py-3 text-sm text-muted-foreground">{state?.name ?? '—'}</td>
                                        <td className="px-4 py-3 text-sm text-muted-foreground tabular-nums">
                                            {new Intl.NumberFormat('en-NG').format(pu.registered_voters)}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() => {
                                                    setEditId(pu.id);
                                                    setEditName(pu.name);
                                                    setEditCode(pu.code);
                                                    setEditWard(String(pu.ward?.id ?? ''));
                                                    setEditVoters(String(pu.registered_voters));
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
                                                    setDeleteTarget(pu);
                                                    setOpenDelete(true);
                                                }}
                                                disabled={!canManage}
                                            >
                                                <Trash2 className="mr-1 h-3.5 w-3.5" /> Delete
                                            </Button>
                                        </td>
                                    </tr>
                                );
                            })}
                            {page.data.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="px-4 py-8 text-center text-muted-foreground">
                                        No polling units found.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {page.last_page > 1 && (
                    <div className="border-t border-border/60 bg-muted/30 px-4 py-3 flex items-center justify-between text-sm">
                        <p className="text-muted-foreground">
                            Showing {page.data.length} of {page.total} polling units
                        </p>
                        <div className="flex gap-1">
                            {page.current_page > 1 && (
                                <Button size="sm" onClick={() => router.get('/admin/polling-units', { ...filters, page: page.current_page - 1 }, { preserveScroll: true })}>
                                    Prev
                                </Button>
                            )}
                            <span className="px-2 text-muted-foreground">
                                Page {page.current_page} of {page.last_page}
                            </span>
                            {page.current_page < page.last_page && (
                                <Button size="sm" onClick={() => router.get('/admin/polling-units', { ...filters, page: page.current_page + 1 }, { preserveScroll: true })}>
                                    Next
                                </Button>
                            )}
                        </div>
                    </div>
                )}
            </div>

            <Dialog open={openCreate} title="Create Polling Unit" onClose={() => setOpenCreate(false)} busy={busy}>
                <div className="space-y-4">
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">Polling Unit Name</label>
                        <Input
                            value={createName}
                            onChange={(e) => setCreateName(e.target.value)}
                            placeholder="e.g. Polling Unit 001"
                            disabled={busy}
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">Polling Unit Code</label>
                        <Input
                            value={createCode}
                            onChange={(e) => setCreateCode(e.target.value)}
                            placeholder="e.g. AB-01-01-001"
                            disabled={busy}
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">Ward</label>
                        <Select
                            value={createWard}
                            onValueChange={(value) => setCreateWard(String(value ?? ''))}
                            disabled={busy}
                        >
                            {wardOptions.map((w) => (
                                <SelectItem key={w.id} value={String(w.id)}>
                                    {w.name}
                                </SelectItem>
                            ))}
                        </Select>
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">Registered Voters</label>
                        <Input
                            type="number"
                            value={createVoters}
                            onChange={(e) => setCreateVoters(e.target.value)}
                            placeholder="e.g. 500"
                            disabled={busy}
                        />
                    </div>
                </div>
                <div className="mt-6 flex justify-end gap-2">
                    <Button type="button" variant="secondary" size="sm" onClick={() => setOpenCreate(false)} disabled={busy}>
                        Cancel
                    </Button>
                    <Button type="button" onClick={handleCreate} disabled={busy || !createName || !createCode || !createWard}>
                        {busy ? 'Creating…' : 'Create Polling Unit'}
                    </Button>
                </div>
            </Dialog>

            <Dialog open={openEdit} title="Edit Polling Unit" onClose={() => setOpenEdit(false)} busy={busy}>
                <div className="space-y-4">
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">Polling Unit Name</label>
                        <Input
                            value={editName}
                            onChange={(e) => setEditName(e.target.value)}
                            disabled={busy}
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">Polling Unit Code</label>
                        <Input
                            value={editCode}
                            onChange={(e) => setEditCode(e.target.value)}
                            disabled={busy}
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">Ward</label>
                        <Select
                            value={editWard}
                            onValueChange={(value) => setEditWard(String(value ?? ''))}
                            disabled={busy}
                        >
                            {wardOptions.map((w) => (
                                <SelectItem key={w.id} value={String(w.id)}>
                                    {w.name}
                                </SelectItem>
                            ))}
                        </Select>
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">Registered Voters</label>
                        <Input
                            type="number"
                            value={editVoters}
                            onChange={(e) => setEditVoters(e.target.value)}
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
                title="Delete Polling Unit"
                description={`Are you sure you want to delete "${deleteTarget?.name}"? This cannot be undone if it has submissions or results.`}
                onCancel={() => setOpenDelete(false)}
                onConfirm={handleDelete}
                busy={busy}
                confirmLabel="Delete"
            />
        </AdminLayout>
    );
}
