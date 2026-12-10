import { Head, usePage, useForm } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Badge } from '@/components/ui/Badge';
import {
    Users,
    ShieldCheck,
    Settings,
    FileText,
    Building2,
    Mail,
} from 'lucide-react';
import type { SharedProps } from '@/types';

type SettingRow = {
    key: string;
    value: string | number | boolean | null;
    immutable: boolean;
};

type Props = {
    settings: SettingRow[];
};

export default function AdminSettings({ settings }: Props) {
    const { props } = usePage<SharedProps>();
    const auth = props.auth.user;
    const permissions = auth?.permissions ?? [];
    const isSuperAdmin = auth?.is_super_admin ?? false;
    const can = (permission: string) => isSuperAdmin || permissions.includes(permission);

    const { data, setData, processing, errors } = useForm({
        key: '',
        value: '',
    });

    const saveSetting = (setting: SettingRow) => {
        setData('key', setting.key);
        setData('value', String(setting.value ?? ''));
    };

    return (
        <AdminLayout title="Settings">
            <Head title="Settings" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">
                    Security
                </p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                    System Settings
                </h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Configure system-wide settings. Changes are audited and take effect immediately.
                </p>
            </div>

            {!can('settings.settings.manage') && (
                <div className="rounded-xl border border-border bg-card shadow-sm ring-1 ring-transparent p-8 text-center">
                    <Settings className="mx-auto h-12 w-12 text-muted-foreground mb-4" />
                    <h3 className="text-lg font-medium text-foreground">Access denied</h3>
                    <p className="text-sm text-muted-foreground">
                        You do not have permission to manage settings.
                    </p>
                </div>
            )}

            {can('settings.settings.manage') && (
                <div className="rounded-xl border border-border bg-card shadow-sm ring-1 ring-transparent overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[640px] text-sm">
                            <thead className="bg-muted/50 text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-3 text-left">Key</th>
                                    <th className="px-4 py-3 text-left">Value</th>
                                    <th className="px-4 py-3 text-left">Type</th>
                                    <th className="px-4 py-3 text-left">Immutable</th>
                                    <th className="px-4 py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {settings.map((s) => (
                                    <tr key={s.key} className="hover:bg-muted/30">
                                        <td className="px-4 py-3 text-sm font-medium text-foreground">
                                            {s.key}
                                        </td>
                                        <td className="px-4 py-3">
                                            {s.immutable ? (
                                                <span className="text-sm text-muted-foreground font-mono">
                                                    {String(s.value)}
                                                </span>
                                            ) : (
                                                <Input
                                                    value={data.key === s.key ? data.value : String(s.value ?? '')}
                                                    onChange={(e) => {
                                                        setData('key', s.key);
                                                        setData('value', e.target.value);
                                                    }}
                                                    className="w-full max-w-xs"
                                                />
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-sm text-muted-foreground">
                                            {typeof s.value === 'boolean' ? 'Boolean' : typeof s.value === 'number' ? 'Number' : 'String'}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge
                                                tone={s.immutable ? 'danger' : 'neutral'}
                                                size="sm"
                                            >
                                                {s.immutable ? 'Yes' : 'No'}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            {!s.immutable && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => {}}
                                                    disabled={processing}
                                                    className="text-muted-foreground hover:text-primary"
                                                >
                                                    Save
                                                </Button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                                {settings.length === 0 && (
                                    <tr>
                                        <td colSpan={5} className="px-4 py-8 text-center text-muted-foreground">
                                            No settings found.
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
