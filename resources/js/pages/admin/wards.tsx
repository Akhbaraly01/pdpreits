import { Head, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Select, SelectItem } from '@/components/ui/Select';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Dialog } from '@/components/ui/Dialog';
import { Plus, Trash2, Edit3, Search, Filter, MapPin } from 'lucide-react';
import type { SharedProps } from '@/types';
import { useState, useEffect } from 'react';

type WardRow = {
    id: number;
    name: string;
    code: string;
    lga: { id: number; name: string; code: string } | null;
    state: { id: number; name: string; code: string } | null;
    polling_units_count: number;
};

type Option = {
    id: number | string;
    name: string;
    code?: string;
    state_id?: number;
    state: { id: number; name: string } | null;
};

type Props = {
    wards: { data: WardRow[]; links: any[]; current_page: number; last_page: number; total: number };
    states: Option[];
    lgas: Option[];
    filters: { state_id: string; lga_id: string };
};

export default function AdminWards({ wards, states, lgas, filters }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const canManage = isSuperAdmin || auth?.role === 'admin';

    const [openCreate, setOpenCreate] = useState(false);
    const [openEdit, setOpenEdit] = useState(false);
    const [openDelete, setOpenDelete] = useState(false);
    const [busy, setBusy] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState<WardRow | null>(null);

    const [createName, setCreateName] = useState('');
    const [createCode, setCreateCode] = useState('');
    const [createLga, setCreateLga] = useState('');

    const [editId, setEditId] = useState<number | null>(null);
    const [editName, setEditName] = useState('');
    const [editCode, setEditCode] = useState('');
    const [editLga, setEditLga] = useState('');

    const lgaOptions = lgas
        .filter((l) => !filters.state_id || l.state_id === Number(filters.state_id))
        .map((l) => ({ ...l, name: `${l.name} (${l.state?.name ?? ''})` }));

    useEffect(() => {
        if (!openEdit) return;
    }, [openEdit]);

    const handleCreate = () => {
        setBusy(true);
        router.post('/admin/wards', {
            name: createName,
            code: createCode,
            lga_id: createLga,
        });
        setOpenCreate(false);
        setCreateName('');
        setCreateCode('');
        setCreateLga('');
        setBusy(false);
        router.reload();
    };

    const handleUpdate = () => {
        if (!editId) return;
        setBusy(true);
        router.put(`/admin/wards/${editId}`, {
            name: editName,
            code: editCode,
            lga_id: editLga,
        });
        setOpenEdit(false);
        setEditId(null);
        setEditName('');
        setEditCode('');
        setEditLga('');
        setBusy(false);
        router.reload();
    };

    const handleDelete = () => {
        if (!deleteTarget) return;
        setBusy(true);
        router.delete(`/admin/wards/${deleteTarget.id}`);
        setOpenDelete(false);
        setDeleteTarget(null);
        setBusy(false);
        router.reload();
    };

    const page = wards;
    const lgaById = Object.fromEntries(lgas.map((l) => [l.id, l]));
    const stateById = Object.fromEntries(states.map((s) => [s.id, s]));

    return (
        <AdminLayout title="Wards">
            <Head title="Wards" />

            <div className="mb-6">
                <div className="flex items-center justify-between gap-4">
                    <div>
                        <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Geography</p>
                        <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">Wards</h1>
                        <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                            Manage electoral wards across LGAs and states. Each ward contains multiple polling units.
                        </p>
                    </div>
                    <Button onClick={() => setOpenCreate(true)} disabled={!canManage || busy}>
                        <Plus className="mr-2 h-4 w-4" /> Add Ward
                    </Button>
                </div>
            </div>

            <div className="glass-card rounded-3xl shadow-sm ring-1 ring-transparent overflow-hidden">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[700px] text-sm">
                        <thead className="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 text-left">Ward</th>
                                <th className="px-4 py-3 text-left">Code</th>
                                <th className="px-4 py-3 text-left">LGA</th>
                                <th className="px-4 py-3 text-left">State</th>
                                <th className="px-4 py-3 text-left tabular-nums">Polling Units</th>
                                <th className="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {page.data.map((ward) => {
                                const lga = lgaById[ward.lga?.id ?? 0];
                                const state = stateById[lga?.state_id ?? 0];
                                return (
                                    <tr key={ward.id} className="hover:bg-muted/30">
                                        <td className="px-4 py-3">
                                            <div className="flex items-center gap-3">
                                                <div className="h-8 w-8 rounded-full bg-muted flex items-center justify-center text-sm font-medium">
                                                    <MapPin className="h-4 w-4 text-muted-foreground" />
                                                </div>
                                                <p className="text-sm font-medium text-foreground">{ward.name}</p>
                                            </div>
                                        </td>
                                        <td className="px-4 py-3 text-sm text-muted-foreground font-mono">{ward.code}</td>
                                        <td className="px-4 py-3 text-sm text-muted-foreground">{lga?.name ?? '—'}</td>
                                        <td className="px-4 py-3 text-sm text-muted-foreground">{state?.name ?? '—'}</td>
                                        <td className="px-4 py-3 text-sm text-muted-foreground tabular-nums">
                                            {ward.polling_units_count}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() => {
                                                    setEditId(ward.id);
                                                    setEditName(ward.name);
                                                    setEditCode(ward.code);
                                                    setEditLga(String(ward.lga?.id ?? ''));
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
                                                    setDeleteTarget(ward);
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
                                    <td colSpan={6} className="px-4 py-8 text-center text-muted-foreground">
                                        No wards found.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {page.last_page > 1 && (
                    <div className="border-t border-border/60 bg-muted/30 px-4 py-3 flex items-center justify-between text-sm">
                        <p className="text-muted-foreground">
                            Showing {page.data.length} of {page.total} wards
                        </p>
                        <div className="flex gap-1">
                            {page.current_page > 1 && (
                                <Button size="sm" onClick={() => router.get('/admin/wards', { ...filters, page: page.current_page - 1 }, { preserveScroll: true })}>
                                    Prev
                                </Button>
                            )}
                            <span className="px-2 text-muted-foreground">
                                Page {page.current_page} of {page.last_page}
                            </span>
                            {page.current_page < page.last_page && (
                                <Button size="sm" onClick={() => router.get('/admin/wards', { ...filters, page: page.current_page + 1 }, { preserveScroll: true })}>
                                    Next
                                </Button>
                            )}
                        </div>
                    </div>
                )}
            </div>

            <Dialog open={openCreate} title="Create Ward" onClose={() => setOpenCreate(false)} busy={busy}>
                <div className="space-y-4">
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">Ward Name</label>
                        <Input
                            value={createName}
                            onChange={(e) => setCreateName(e.target.value)}
                            placeholder="e.g. Wuse II"
                            disabled={busy}
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">Ward Code</label>
                        <Input
                            value={createCode}
                            onChange={(e) => setCreateCode(e.target.value)}
                            placeholder="e.g. WU-02"
                            disabled={busy}
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">LGA</label>
                        <Select
                            value={createLga}
                            onValueChange={(value) => setCreateLga(String(value ?? ''))}
                            disabled={busy}
                        >
                            {lgaOptions.map((l) => (
                                <SelectItem key={l.id} value={String(l.id)}>
                                    {l.name}
                                </SelectItem>
                            ))}
                        </Select>
                    </div>
                </div>
                <div className="mt-6 flex justify-end gap-2">
                    <Button type="button" variant="secondary" size="sm" onClick={() => setOpenCreate(false)} disabled={busy}>
                        Cancel
                    </Button>
                    <Button type="button" onClick={handleCreate} disabled={busy || !createName || !createCode || !createLga}>
                        {busy ? 'Creating…' : 'Create Ward'}
                    </Button>
                </div>
            </Dialog>

            <Dialog open={openEdit} title="Edit Ward" onClose={() => setOpenEdit(false)} busy={busy}>
                <div className="space-y-4">
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">Ward Name</label>
                        <Input
                            value={editName}
                            onChange={(e) => setEditName(e.target.value)}
                            disabled={busy}
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">Ward Code</label>
                        <Input
                            value={editCode}
                            onChange={(e) => setEditCode(e.target.value)}
                            disabled={busy}
                        />
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-muted mb-1">LGA</label>
                        <Select
                            value={editLga}
                            onValueChange={(value) => setEditLga(String(value ?? ''))}
                            disabled={busy}
                        >
                            {lgaOptions.map((l) => (
                                <SelectItem key={l.id} value={String(l.id)}>
                                    {l.name}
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
                title="Delete Ward"
                description={`Are you sure you want to delete "${deleteTarget?.name}"? This cannot be undone if it has polling units.`}
                onCancel={() => setOpenDelete(false)}
                onConfirm={handleDelete}
                busy={busy}
                confirmLabel="Delete"
            />
            </AdminLayout>
    );
}

