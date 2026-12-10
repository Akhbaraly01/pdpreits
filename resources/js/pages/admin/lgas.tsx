import { Head, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Badge } from '@/components/ui/Badge';
import {
    Users,
    Building2,
    Map,
    FileText,
    Clock,
} from 'lucide-react';
import type { SharedProps } from '@/types';

type LgaRow = {
    id: number;
    name: string;
    state: { id: number; name: string } | null;
    wards_count: number;
    polling_units_count: number;
};

type Props = {
    lgas: {
        data: LgaRow[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
};

export default function AdminLgas({ lgas }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const permissions = auth?.permissions ?? [];
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const can = (permission: string) => isSuperAdmin || permissions.includes(permission);

    return (
        <AdminLayout title="LGAs">
            <Head title="LGAs" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">
                    Geography
                </p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                    Local Government Areas
                </h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    View all 774 LGAs with ward and polling unit counts for EC8C collation.
                </p>
            </div>

            <div className="rounded-xl border border-border bg-card shadow-sm ring-1 ring-transparent overflow-hidden">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[640px] text-sm">
                        <thead className="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3 text-left">LGA</th>
                                <th className="px-4 py-3 text-left">State</th>
                                <th className="px-4 py-3 text-left">Wards</th>
                                <th className="px-4 py-3 text-left">Polling Units</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {lgas.data.map((l) => (
                                <tr key={l.id} className="hover:bg-muted/30">
                                    <td className="px-4 py-3">
                                        <p className="text-sm font-medium text-foreground">{l.name}</p>
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground">
                                        {l.state?.name || '—'}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground tabular-nums">
                                        {l.wards_count}
                                    </td>
                                    <td className="px-4 py-3 text-sm text-muted-foreground tabular-nums">
                                        {l.polling_units_count}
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
