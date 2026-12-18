import { Head, Link, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Building2, Map, MapPin } from 'lucide-react';
import type { SharedProps } from '@/types';

type StateRow = {
    id: number;
    name: string;
    code: string;
    lgas_count: number;
};

type LgaRow = {
    id: number;
    name: string;
    state: { id: number; name: string } | null;
    wards_count: number;
    polling_units_count: number;
};

type Paginator<T> = {
    data: T[];
    links?: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
};

type Props = {
    states: StateRow[];
    lgas: Paginator<LgaRow>;
};

export default function AdminGeography({ states, lgas }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const totalLgas = states.reduce((sum, state) => sum + state.lgas_count, 0);

    return (
        <AdminLayout title="Geography">
            <Head title="Geography" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">
                    Geography
                </p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                    National Geography
                </h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    The full State → LGA → Ward → Polling Unit structure used for elections, agent placement, and collation. {states.length} states, {totalLgas} LGAs.
                </p>
            </div>

            {auth && (
                <div className="mb-4 flex flex-wrap gap-2">
                    <Link href="/admin/states" className="btn-3d inline-flex items-center gap-2 rounded-full border border-border bg-card px-4 py-2 text-sm font-medium text-foreground hover:bg-muted/50">
                        <Map className="h-4 w-4" /> States
                    </Link>
                    <Link href="/admin/lgas" className="btn-3d inline-flex items-center gap-2 rounded-full border border-border bg-card px-4 py-2 text-sm font-medium text-foreground hover:bg-muted/50">
                        <Building2 className="h-4 w-4" /> LGAs
                    </Link>
                </div>
            )}

            <section className="glass-card mb-6 overflow-hidden rounded-3xl shadow-sm ring-1 ring-transparent" aria-labelledby="geography-states-heading">
                <div className="border-b border-border/60 px-5 py-4">
                    <h2 id="geography-states-heading" className="text-base font-semibold text-foreground">States ({states.length})</h2>
                </div>
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[640px] text-sm">
                        <thead className="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 text-left">State</th>
                                <th className="px-4 py-3 text-left">Code</th>
                                <th className="px-4 py-3 text-left">LGAs</th>
                                <th className="px-4 py-3 text-left">Public page</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {states.map((state) => (
                                <tr key={state.id} className="hover:bg-muted/30">
                                    <td className="px-4 py-3">
                                        <div className="flex items-center gap-3">
                                            <div className="flex h-8 w-8 items-center justify-center rounded-full bg-muted">
                                                <MapPin className="h-4 w-4 text-muted-foreground" />
                                            </div>
                                            <p className="text-sm font-medium text-foreground">{state.name}</p>
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 font-mono text-sm text-muted-foreground">{state.code}</td>
                                    <td className="px-4 py-3 text-sm tabular-nums text-muted-foreground">{state.lgas_count}</td>
                                    <td className="px-4 py-3 text-sm">
                                        <Link href={`/states/${state.code}`} className="font-medium text-primary hover:underline">
                                            View results
                                        </Link>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </section>

            <section className="glass-card overflow-hidden rounded-3xl shadow-sm ring-1 ring-transparent" aria-labelledby="geography-lgas-heading">
                <div className="border-b border-border/60 px-5 py-4">
                    <h2 id="geography-lgas-heading" className="text-base font-semibold text-foreground">
                        LGAs ({lgas.total})
                    </h2>
                    <p className="mt-1 text-xs text-muted-foreground">Page {lgas.current_page} of {lgas.last_page}</p>
                </div>
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[720px] text-sm">
                        <thead className="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 text-left">LGA</th>
                                <th className="px-4 py-3 text-left">State</th>
                                <th className="px-4 py-3 text-left">Wards</th>
                                <th className="px-4 py-3 text-left">Polling Units</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {lgas.data.map((lga) => (
                                <tr key={lga.id} className="hover:bg-muted/30">
                                    <td className="px-4 py-3 font-medium text-foreground">{lga.name}</td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">{lga.state?.name ?? '—'}</td>
                                    <td className="px-4 py-3 text-sm tabular-nums text-muted-foreground">{lga.wards_count}</td>
                                    <td className="px-4 py-3 text-sm tabular-nums text-muted-foreground">{lga.polling_units_count}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {lgas.links && lgas.links.length > 3 && (
                    <div className="flex flex-wrap items-center gap-1 border-t border-border/60 px-5 py-3">
                        {lgas.links.map((link, index) =>
                            link.url ? (
                                <Link
                                    key={index}
                                    href={link.url}
                                    className={`rounded-full px-3 py-1 text-xs font-medium ${link.active ? 'bg-primary text-primary-foreground' : 'border border-border bg-card text-foreground hover:bg-muted/50'}`}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ) : (
                                <span key={index} className="px-2 py-1 text-xs text-muted-foreground" dangerouslySetInnerHTML={{ __html: link.label }} />
                            ),
                        )}
                    </div>
                )}
            </section>
        </AdminLayout>
    );
}
