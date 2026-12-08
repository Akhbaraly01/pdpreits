import { Head, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Badge } from '@/components/ui/Badge';
import {
    Users,
    ShieldCheck,
    Network,
    Map,
    Building2,
    Clock,
    TreePine,
} from 'lucide-react';
import type { SharedProps } from '@/types';

type Props = {};

export default function AdminHierarchy({}: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const permissions = auth?.permissions ?? [];
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const can = (permission: string) => isSuperAdmin || permissions.includes(permission);

    return (
        <AdminLayout title="Hierarchy">
            <Head title="Hierarchy" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">
                    Command
                </p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                    Hierarchy
                </h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    View the chain of command — heads, direct reports, and geographic roll-up.
                </p>
            </div>

            <div className="grid gap-6 lg:grid-cols-3">
                <div className="lg:col-span-2">
                    <div className="rounded-xl border border-border bg-card shadow-sm ring-1 ring-transparent overflow-hidden">
                        <div className="border-b border-border px-4 py-3">
                            <h2 className="text-sm font-semibold text-foreground flex items-center gap-2">
                                <Network className="h-4 w-4" /> Chain of Command
                            </h2>
                        </div>
                        <div className="p-4">
                            <div className="space-y-3">
                                <div className="flex items-center justify-between p-3 rounded-lg bg-muted/30">
                                    <div>
                                        <p className="text-sm font-medium text-foreground">Your Scope</p>
                                        <p className="text-xs text-muted-foreground">
                                            {auth?.scope?.label || 'National'}
                                        </p>
                                    </div>
                                    <Badge
                                        tone={auth?.scope?.is_national ? 'primary' : 'neutral'}
                                        size="sm"
                                    >
                                        {auth?.scope?.is_national ? 'National' : 'Scoped'}
                                    </Badge>
                                </div>
                                <div className="flex items-center justify-between p-3 rounded-lg bg-muted/30">
                                    <div>
                                        <p className="text-sm font-medium text-foreground">Level</p>
                                        <p className="text-xs text-muted-foreground">
                                            {auth?.scope?.level || 'national'}
                                        </p>
                                    </div>
                                    <Badge tone="neutral" size="sm">
                                        {auth?.scope?.level ? auth.scope.level.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()) : 'National'}
                                    </Badge>
                                </div>
                                <div className="flex items-center justify-between p-3 rounded-lg bg-muted/30">
                                    <div>
                                        <p className="text-sm font-medium text-foreground">Direct Reports</p>
                                        <p className="text-xs text-muted-foreground">View officers beneath you</p>
                                    </div>
                                    <Badge tone="blue" size="sm">
                                        0
                                    </Badge>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div className="lg:col-span-1">
                    <div className="rounded-xl border border-border bg-card shadow-sm ring-1 ring-transparent p-6">
                        <h2 className="text-sm font-semibold text-foreground mb-4 flex items-center gap-2">
                            <TreePine className="h-4 w-4" /> Geographic Roll-up
                        </h2>
                        <div className="space-y-4">
                            <div className="p-3 rounded-lg bg-muted/30 border border-border/30">
                                <p className="text-xs font-semibold text-muted-foreground uppercase">States</p>
                                <p className="text-sm font-medium text-foreground">37 + FCT</p>
                            </div>
                            <div className="p-3 rounded-lg bg-muted/30 border border-border/30">
                                <p className="text-xs font-semibold text-muted-foreground uppercase">LGAs</p>
                                <p className="text-sm font-medium text-foreground">774</p>
                            </div>
                            <div className="p-3 rounded-lg bg-muted/30 border border-border/30">
                                <p className="text-xs font-semibold text-muted-foreground uppercase">Wards</p>
                                <p className="text-sm font-medium text-foreground">8,809</p>
                            </div>
                            <div className="p-3 rounded-lg bg-muted/30 border border-border/30">
                                <p className="text-xs font-semibold text-muted-foreground uppercase">Polling Units</p>
                                <p className="text-sm font-medium text-foreground">176,846</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
