import { Head, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Badge } from '@/components/ui/Badge';
import {
    Users,
    ShieldCheck,
    FileText,
    Mail,
    Clock,
    Building2,
} from 'lucide-react';
import type { SharedProps } from '@/types';

type AuditLogRow = {
    id: number;
    action: string;
    user: { name: string | null; email: string | null } | null;
    auditable_type: string | null;
    auditable_id: number | null;
    ip_address: string | null;
    created_at: string;
};

type Props = {
    logs: {
        data: AuditLogRow[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
};

export default function AdminAuditLogs({ logs }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const permissions = auth?.permissions ?? [];
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const can = (permission: string) => isSuperAdmin || permissions.includes(permission);

    return (
        <AdminLayout title="Audit Logs">
            <Head title="Audit Logs" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">
                    Security
                </p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                    Audit Logs
                </h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    View all system actions with actor, timestamp, and IP address.
                </p>
            </div>

            {!can('audit_logs.audit_logs.view') && (
                <div className="rounded-xl border border-border bg-card shadow-sm ring-1 ring-transparent p-8 text-center">
                    <ShieldCheck className="mx-auto h-12 w-12 text-muted-foreground mb-4" />
                    <h3 className="text-lg font-medium text-foreground">Access denied</h3>
                    <p className="text-sm text-muted-foreground">
                        You do not have permission to view audit logs.
                    </p>
                </div>
            )}

            {can('audit_logs.audit_logs.view') && (
                <div className="rounded-xl border border-border bg-card shadow-sm ring-1 ring-transparent overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[720px] text-sm">
                            <thead className="bg-muted/50 text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-3 text-left">Action</th>
                                    <th className="px-4 py-3 text-left">Actor</th>
                                    <th className="px-4 py-3 text-left">Resource</th>
                                    <th className="px-4 py-3 text-left">IP Address</th>
                                    <th className="px-4 py-3 text-left">Date</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {logs.data.map((l) => (
                                    <tr key={l.id} className="hover:bg-muted/30">
                                        <td className="px-4 py-3 text-sm font-medium text-foreground">
                                            {l.action}
                                        </td>
                                        <td className="px-4 py-3 text-sm text-muted-foreground">
                                            {l.user?.name || 'System'}
                                        </td>
                                        <td className="px-4 py-3 text-sm text-muted-foreground font-mono">
                                            {l.auditable_type || '—'}
                                        </td>
                                        <td className="px-4 py-3 text-sm text-muted-foreground">
                                            {l.ip_address || '—'}
                                        </td>
                                        <td className="px-4 py-3 text-sm text-muted-foreground">
                                            {new Date(l.created_at).toLocaleString()}
                                        </td>
                                    </tr>
                                ))}
                                {logs.data.length === 0 && (
                                    <tr>
                                        <td colSpan={5} className="px-4 py-8 text-center text-muted-foreground">
                                            No audit logs found.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
