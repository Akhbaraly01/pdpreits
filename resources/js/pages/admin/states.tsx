import { Head, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Badge } from '@/components/ui/Badge';
import {
    Users,
    Building2,
    Map,
    FileText,
    ShieldCheck,
} from 'lucide-react';
import type { SharedProps } from '@/types';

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
    const permissions = auth?.permissions ?? [];
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const can = (permission: string) => isSuperAdmin || permissions.includes(permission);

    return (
        <AdminLayout title="States">
            <Head title="States" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">
                    Geography
                </p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                    States
                </h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    View all 37 states and FCT with LGA counts for EC8D collation.
                </p>
            </div>

            <div className="glass-card rounded-3xl shadow-sm ring-1 ring-transparent overflow-hidden">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[640px] text-sm">
                        <thead className="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 text-left">State</th>
                                <th className="px-4 py-3 text-left">Code</th>
                                <th className="px-4 py-3 text-left">LGAs</th>
                                <th className="px-4 py-3 text-left">Wards</th>
                                <th className="px-4 py-3 text-left">Polling Units</th>
                                <th className="px-4 py-3 text-left">Registered Voters</th>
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
                                    <td className="px-4 py-3 text-sm text-muted-foreground font-mono">
                                        {s.code}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground tabular-nums">
                                        {s.lgas_count}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground tabular-nums">
                                        {s.wards_count}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground tabular-nums">
                                        {s.polling_units_count}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground tabular-nums">
                                        {new Intl.NumberFormat('en-NG').format(s.registered_voters)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </AdminLayout>
    );
}
