import { useEffect, useMemo, useState } from 'react';
import { Head } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { ChainPanel } from '@/components/admin/ChainPanel';
import { Badge } from '@/components/ui/Badge';
import { api, errorMessage } from '@/lib/api';
import { ChevronRight, Network, Phone, TreePine, Users } from 'lucide-react';

type Head = {
    name: string;
    role?: string | null;
    role_label?: string | null;
    phone: string | null;
    email: string | null;
};

type StateRow = { id: number; name: string; code: string; lgas_count: number; head: Head | null };
type LgaRow = { id: number; name: string; code: string; state_id: number; wards_count: number; head: Head | null };
type WardRow = { id: number; name: string; code: string; lga_id: number; polling_units_count: number; head: Head | null };

type Tree = {
    states: StateRow[];
    lgas: LgaRow[];
    wards: WardRow[];
};

type PollingUnitRow = { id: number; name: string; code: string; head: Head | null };

type Directory = {
    ward: { id: number; name: string; code: string; lga: string | null; state: string | null };
    polling_units: PollingUnitRow[];
};

type OversightRow = {
    id: number;
    reference: string;
    status: string;
    status_label: string;
    election: string | null;
    polling_unit: string | null;
    polling_unit_code: string | null;
    ward: string | null;
    lga: string | null;
    state: string | null;
    submitter: string | null;
    submitter_phone: string | null;
    total_valid_votes: number | null;
    rejected_votes: number | null;
    is_demo: boolean;
    created_at: string | null;
};

const number = new Intl.NumberFormat('en-NG');

function telHref(phone: string | null): string | undefined {
    if (!phone) return undefined;
    return `tel:${phone.replace(/[^\d+]/g, '')}`;
}

function HeadLine({ head }: { head: Head | null }) {
    if (!head) {
        return <span className="text-xs text-muted-foreground">No head assigned</span>;
    }

    return (
        <span className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
            <span className="font-medium text-foreground">{head.name}</span>
            {head.role_label && <span>{head.role_label}</span>}
            {head.phone && (
                <a
                    href={telHref(head.phone)}
                    className="inline-flex items-center gap-1 rounded-full bg-primary/10 px-2 py-0.5 font-semibold text-primary"
                >
                    <Phone className="h-3 w-3" aria-hidden="true" />
                    {head.phone}
                </a>
            )}
        </span>
    );
}

const selectClass =
    'w-full rounded-xl border border-border bg-card px-3 py-2 text-sm text-foreground shadow-sm focus:outline-none focus:ring-2 focus:ring-primary/30';

export default function AdminHierarchy() {
    const [tree, setTree] = useState<Tree | null>(null);
    const [oversight, setOversight] = useState<OversightRow[]>([]);
    const [selectedState, setSelectedState] = useState<number | null>(null);
    const [selectedLga, setSelectedLga] = useState<number | null>(null);
    const [selectedWard, setSelectedWard] = useState<number | null>(null);
    const [directory, setDirectory] = useState<Directory | null>(null);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        let cancelled = false;
        void (async () => {
            try {
                const [treeResponse, oversightResponse] = await Promise.all([
                    api.get<Tree>('/admin/hierarchy/tree'),
                    api.get<{ data: OversightRow[] }>('/admin/hierarchy/oversight'),
                ]);
                if (!cancelled) {
                    setTree(treeResponse);
                    setOversight(oversightResponse.data);
                }
            } catch (e) {
                if (!cancelled) setError(errorMessage(e, 'Failed to load hierarchy'));
            }
        })();
        return () => {
            cancelled = true;
        };
    }, []);

    useEffect(() => {
        if (!selectedWard) {
            setDirectory(null);
            return;
        }

        let cancelled = false;
        void (async () => {
            try {
                const response = await api.get<Directory>(`/admin/hierarchy/directory?ward_id=${selectedWard}`);
                if (!cancelled) setDirectory(response);
            } catch (e) {
                if (!cancelled) setError(errorMessage(e, 'Failed to load polling units'));
            }
        })();
        return () => {
            cancelled = true;
        };
    }, [selectedWard]);

    const lgas = useMemo(() => {
        if (!tree) return [];
        return selectedState === null ? tree.lgas : tree.lgas.filter((lga) => lga.state_id === selectedState);
    }, [tree, selectedState]);

    const wards = useMemo(() => {
        if (!tree) return [];
        const lgaIds = new Set(lgas.map((lga) => lga.id));
        return selectedLga === null ? tree.wards.filter((ward) => lgaIds.has(ward.lga_id)) : tree.wards.filter((ward) => ward.lga_id === selectedLga);
    }, [tree, lgas, selectedLga]);

    const selectedStateRow = tree?.states.find((state) => state.id === selectedState) ?? null;
    const selectedLgaRow = tree?.lgas.find((lga) => lga.id === selectedLga) ?? null;
    const selectedWardRow = tree?.wards.find((ward) => ward.id === selectedWard) ?? null;

    return (
        <AdminLayout title="Hierarchy">
            <Head title="Hierarchy" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Command</p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">Hierarchy</h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Your chain of command, the geographic roll-up beneath you, and every submission your level is
                    entitled to oversee. Tap any phone number to call.
                </p>
            </div>

            {error && (
                <p className="mb-4 rounded-xl border border-danger/25 bg-danger/10 px-3 py-2 text-sm text-danger">{error}</p>
            )}

            <div className="grid gap-6 lg:grid-cols-3">
                <div className="min-w-0 lg:col-span-2">
                    <ChainPanel />
                </div>
                <div className="glass rounded-3xl p-6">
                    <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                        <TreePine className="h-4 w-4" /> Geographic roll-up
                    </h2>
                    <div className="mt-4 space-y-3">
                        {[
                            { label: 'States', value: tree?.states.length ?? 0 },
                            { label: 'LGAs', value: tree?.lgas.length ?? 0 },
                            { label: 'Wards', value: tree?.wards.length ?? 0 },
                            { label: 'Polling units in view', value: directory?.polling_units.length ?? 0 },
                        ].map((item) => (
                            <div
                                key={item.label}
                                className="flex items-center justify-between rounded-xl border border-border/30 bg-muted/30 p-3"
                            >
                                <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                    {item.label}
                                </p>
                                <p className="text-sm font-semibold tabular-nums text-foreground">{number.format(item.value)}</p>
                            </div>
                        ))}
                    </div>
                </div>
            </div>

            <div className="mt-6 grid gap-6 lg:grid-cols-3">
                <div className="glass min-w-0 rounded-3xl p-6 lg:col-span-2">
                    <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                        <Network className="h-4 w-4" /> Directory drill-down
                    </h2>
                    <div className="mt-4 grid gap-3 sm:grid-cols-3">
                        <label className="text-xs font-medium text-muted-foreground">
                            State
                            <select
                                className={selectClass}
                                value={selectedState ?? ''}
                                onChange={(event) => {
                                    const value = event.target.value ? Number(event.target.value) : null;
                                    setSelectedState(value);
                                    setSelectedLga(null);
                                    setSelectedWard(null);
                                }}
                            >
                                <option value="">All states in scope</option>
                                {(tree?.states ?? []).map((state) => (
                                    <option key={state.id} value={state.id}>
                                        {state.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="text-xs font-medium text-muted-foreground">
                            LGA
                            <select
                                className={selectClass}
                                value={selectedLga ?? ''}
                                onChange={(event) => {
                                    const value = event.target.value ? Number(event.target.value) : null;
                                    setSelectedLga(value);
                                    setSelectedWard(null);
                                }}
                            >
                                <option value="">All LGAs in scope</option>
                                {lgas.map((lga) => (
                                    <option key={lga.id} value={lga.id}>
                                        {lga.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="text-xs font-medium text-muted-foreground">
                            Ward
                            <select
                                className={selectClass}
                                value={selectedWard ?? ''}
                                onChange={(event) => setSelectedWard(event.target.value ? Number(event.target.value) : null)}
                            >
                                <option value="">Select a ward</option>
                                {wards.map((ward) => (
                                    <option key={ward.id} value={ward.id}>
                                        {ward.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                    </div>

                    <div className="mt-4 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                        {selectedStateRow && (
                            <Badge tone="neutral" size="sm">
                                State head: {selectedStateRow.head?.name ?? 'unassigned'}
                            </Badge>
                        )}
                        {selectedLgaRow && (
                            <Badge tone="neutral" size="sm">
                                LGA head: {selectedLgaRow.head?.name ?? 'unassigned'}
                            </Badge>
                        )}
                        {selectedWardRow && (
                            <Badge tone="neutral" size="sm">
                                Ward head: {selectedWardRow.head?.name ?? 'unassigned'}
                            </Badge>
                        )}
                        <ChevronRight className="h-3 w-3" aria-hidden="true" />
                        <span>State → LGA → Ward → Polling unit</span>
                    </div>

                    {directory && (
                        <div className="mt-4 overflow-hidden rounded-2xl border border-border/60">
                            <div className="border-b border-border/60 bg-muted/30 px-4 py-2 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                {directory.ward.name} · {directory.ward.lga} LGA · {directory.ward.state} State
                            </div>
                            <ul className="max-h-80 divide-y divide-border/50 overflow-y-auto">
                                {directory.polling_units.map((unit) => (
                                    <li key={unit.id} className="flex items-center justify-between gap-3 px-4 py-2.5">
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-medium text-foreground">{unit.name}</p>
                                            <p className="text-xs text-muted-foreground">{unit.code}</p>
                                        </div>
                                        <HeadLine head={unit.head} />
                                    </li>
                                ))}
                                {directory.polling_units.length === 0 && (
                                    <li className="px-4 py-3 text-sm text-muted-foreground">No polling units in this ward.</li>
                                )}
                            </ul>
                        </div>
                    )}
                </div>

                <div className="glass rounded-3xl p-6">
                    <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                        <Users className="h-4 w-4" /> Heads in view
                    </h2>
                    <ul className="mt-4 space-y-3">
                        {[
                            { label: 'State', head: selectedStateRow?.head ?? null },
                            { label: 'LGA', head: selectedLgaRow?.head ?? null },
                            { label: 'Ward', head: selectedWardRow?.head ?? null },
                        ].map((item) => (
                            <li key={item.label} className="rounded-xl border border-border/30 bg-muted/30 p-3">
                                <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{item.label}</p>
                                <div className="mt-1">
                                    <HeadLine head={item.head} />
                                </div>
                            </li>
                        ))}
                    </ul>
                </div>
            </div>

            <div className="mt-6 glass rounded-3xl p-6">
                <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                    <Network className="h-4 w-4" /> Oversight queue
                    <Badge tone="neutral" size="sm">
                        {oversight.length}
                    </Badge>
                </h2>
                <div className="mt-4 overflow-x-auto">
                    <table className="w-full min-w-[720px] text-left text-sm">
                        <thead className="text-xs uppercase tracking-wide text-muted-foreground">
                            <tr>
                                <th className="px-3 py-2">Reference</th>
                                <th className="px-3 py-2">Election</th>
                                <th className="px-3 py-2">Polling unit</th>
                                <th className="px-3 py-2">Submitter</th>
                                <th className="px-3 py-2 text-right">Valid votes</th>
                                <th className="px-3 py-2">Status</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border/50">
                            {oversight.map((row) => (
                                <tr key={row.id}>
                                    <td className="px-3 py-2 font-mono text-xs text-foreground">{row.reference}</td>
                                    <td className="px-3 py-2 text-muted-foreground">{row.election ?? '—'}</td>
                                    <td className="px-3 py-2 text-muted-foreground">
                                        <p className="text-foreground">{row.polling_unit ?? '—'}</p>
                                        <p className="text-xs">
                                            {[row.ward, row.lga, row.state].filter(Boolean).join(' · ')}
                                        </p>
                                    </td>
                                    <td className="px-3 py-2 text-muted-foreground">
                                        <p>{row.submitter ?? '—'}</p>
                                        {row.submitter_phone && (
                                            <a
                                                href={telHref(row.submitter_phone)}
                                                className="inline-flex items-center gap-1 text-xs font-medium text-primary"
                                            >
                                                <Phone className="h-3 w-3" aria-hidden="true" />
                                                {row.submitter_phone}
                                            </a>
                                        )}
                                    </td>
                                    <td className="px-3 py-2 text-right tabular-nums text-muted-foreground">
                                        {row.total_valid_votes === null ? '—' : number.format(row.total_valid_votes)}
                                    </td>
                                    <td className="px-3 py-2">
                                        <Badge tone={row.status === 'verified' ? 'success' : row.status === 'rejected' ? 'danger' : 'warning'} size="sm">
                                            {row.status_label}
                                        </Badge>
                                    </td>
                                </tr>
                            ))}
                            {oversight.length === 0 && (
                                <tr>
                                    <td colSpan={6} className="px-3 py-6 text-center text-muted-foreground">
                                        No submissions in your oversight scope yet.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </AdminLayout>
    );
}
