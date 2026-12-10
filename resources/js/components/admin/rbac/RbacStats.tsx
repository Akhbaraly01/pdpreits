import { KeyRound, Layers, ShieldCheck, Users } from 'lucide-react';
import { matrixStats, type RbacMatrixRow } from '@/lib/rbac';

interface Props {
    rows: RbacMatrixRow[];
    catalogSize: number;
}

export function RbacStats({ rows, catalogSize }: Props) {
    const stats = matrixStats(rows, catalogSize);

    const items = [
        { label: 'Total roles', value: stats.totalRoles, icon: Layers },
        { label: 'Permissions', value: stats.totalPermissions, icon: KeyRound },
        { label: 'Core roles', value: stats.coreRoles, icon: ShieldCheck },
        { label: 'Role assignments', value: stats.assignments, icon: Users },
    ];

    return (
        <div className="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
            {items.map(({ label, value, icon: Icon }) => (
                <div
                    key={label}
                    className="glass-card lift-3d flex items-center gap-3 rounded-3xl p-4"
                >
                    <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                        <Icon className="h-5 w-5" aria-hidden="true" />
                    </span>
                    <span className="min-w-0">
                        <span className="block text-xs text-muted-foreground">{label}</span>
                        <span className="block text-xl font-bold tabular-nums text-foreground">
                            {new Intl.NumberFormat('en-NG').format(value)}
                        </span>
                    </span>
                </div>
            ))}
        </div>
    );
}

export default RbacStats;
