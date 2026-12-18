import { Head, useForm, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Badge } from '@/components/ui/Badge';
import { CalendarClock, KeyRound, MapPin, ShieldCheck, UserRound } from 'lucide-react';
import { useMemo, type FormEvent } from 'react';
import type { SharedProps } from '@/types';

type ProfileData = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    whatsapp_phone: string | null;
    role: string | null;
    role_label: string | null;
    role_expires_at: string | null;
    role_expired: boolean;
    status: string;
    status_label: string;
    placement_label: string;
    placement_level: string | null;
    party: { id: number; name: string; acronym: string } | null;
    enrollment_status: string | null;
    enrolled_at: string | null;
    last_login_at: string | null;
    created_at: string | null;
};

type Props = {
    profile: ProfileData;
};

const formatDate = (value: string | null): string =>
    value
        ? new Date(value).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' })
        : '—';

export default function Profile({ profile }: Props) {
    const { props } = usePage<SharedProps>();
    const permissions = props.auth.user?.permissions ?? [];

    const details = useForm({
        name: profile.name,
        email: profile.email,
        phone: profile.phone ?? '',
        whatsapp_phone: profile.whatsapp_phone ?? '',
    });

    const password = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const groupedPermissions = useMemo(() => {
        const groups = new Map<string, string[]>();
        for (const permission of permissions) {
            const module = permission.split('.')[0] ?? permission;
            const bucket = groups.get(module);
            if (bucket) bucket.push(permission);
            else groups.set(module, [permission]);
        }
        return Array.from(groups, ([module, items]) => ({ module, items: items.sort() })).sort((a, b) =>
            a.module.localeCompare(b.module),
        );
    }, [permissions]);

    const submitDetails = (event: FormEvent) => {
        event.preventDefault();
        details.put('/profile', { preserveScroll: true });
    };

    const submitPassword = (event: FormEvent) => {
        event.preventDefault();
        password.put('/profile/password', {
            preserveScroll: true,
            onSuccess: () => password.reset(),
        });
    };

    return (
        <AdminLayout title="My Profile">
            <Head title="My Profile" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Account</p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">My Profile</h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Your sign-in details, security settings, and current access. Role and placement changes are made by a super admin in Roles &amp; Permissions.
                </p>
            </div>

            <div className="grid gap-4 lg:grid-cols-2">
                <section className="glass-card rounded-3xl p-5" aria-labelledby="profile-details-heading">
                    <div className="mb-4 flex items-center justify-between gap-3">
                        <h2 id="profile-details-heading" className="flex items-center gap-2 text-base font-semibold text-foreground">
                            <UserRound className="h-5 w-5 text-primary" /> Account details
                        </h2>
                        <Badge tone={profile.status === 'active' ? 'success' : 'danger'} size="sm">
                            {profile.status_label}
                        </Badge>
                    </div>
                    <form onSubmit={submitDetails} className="space-y-3">
                        <div className="space-y-1">
                            <label className="text-xs font-medium text-foreground" htmlFor="profile-name">Full name</label>
                            <Input id="profile-name" value={details.data.name} onChange={(e) => details.setData('name', e.target.value)} disabled={details.processing} />
                            {details.errors.name && <p className="text-xs text-danger">{details.errors.name}</p>}
                        </div>
                        <div className="space-y-1">
                            <label className="text-xs font-medium text-foreground" htmlFor="profile-email">Email address</label>
                            <Input id="profile-email" type="email" value={details.data.email} onChange={(e) => details.setData('email', e.target.value)} disabled={details.processing} />
                            {details.errors.email && <p className="text-xs text-danger">{details.errors.email}</p>}
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-foreground" htmlFor="profile-phone">Phone</label>
                                <Input id="profile-phone" value={details.data.phone} onChange={(e) => details.setData('phone', e.target.value)} placeholder="Optional" disabled={details.processing} />
                                {details.errors.phone && <p className="text-xs text-danger">{details.errors.phone}</p>}
                            </div>
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-foreground" htmlFor="profile-whatsapp">WhatsApp</label>
                                <Input id="profile-whatsapp" value={details.data.whatsapp_phone} onChange={(e) => details.setData('whatsapp_phone', e.target.value)} placeholder="Optional" disabled={details.processing} />
                                {details.errors.whatsapp_phone && <p className="text-xs text-danger">{details.errors.whatsapp_phone}</p>}
                            </div>
                        </div>
                        <Button type="submit" disabled={details.processing} className="btn-3d rounded-full">
                            {details.processing ? 'Saving…' : 'Save details'}
                        </Button>
                    </form>
                </section>

                <section className="glass-card rounded-3xl p-5" aria-labelledby="profile-password-heading">
                    <h2 id="profile-password-heading" className="mb-4 flex items-center gap-2 text-base font-semibold text-foreground">
                        <KeyRound className="h-5 w-5 text-primary" /> Change password
                    </h2>
                    <form onSubmit={submitPassword} className="space-y-3">
                        <div className="space-y-1">
                            <label className="text-xs font-medium text-foreground" htmlFor="profile-current-password">Current password</label>
                            <Input id="profile-current-password" type="password" autoComplete="current-password" value={password.data.current_password} onChange={(e) => password.setData('current_password', e.target.value)} disabled={password.processing} />
                            {password.errors.current_password && <p className="text-xs text-danger">{password.errors.current_password}</p>}
                        </div>
                        <div className="space-y-1">
                            <label className="text-xs font-medium text-foreground" htmlFor="profile-new-password">New password</label>
                            <Input id="profile-new-password" type="password" autoComplete="new-password" value={password.data.password} onChange={(e) => password.setData('password', e.target.value)} disabled={password.processing} />
                            {password.errors.password && <p className="text-xs text-danger">{password.errors.password}</p>}
                        </div>
                        <div className="space-y-1">
                            <label className="text-xs font-medium text-foreground" htmlFor="profile-confirm-password">Confirm new password</label>
                            <Input id="profile-confirm-password" type="password" autoComplete="new-password" value={password.data.password_confirmation} onChange={(e) => password.setData('password_confirmation', e.target.value)} disabled={password.processing} />
                            {password.errors.password_confirmation && <p className="text-xs text-danger">{password.errors.password_confirmation}</p>}
                        </div>
                        <p className="text-xs text-muted-foreground">At least 8 characters. Changing your password signs out your other sessions.</p>
                        <Button type="submit" variant="secondary" disabled={password.processing} className="btn-3d rounded-full">
                            {password.processing ? 'Changing…' : 'Change password'}
                        </Button>
                    </form>
                </section>
            </div>

            <section className="glass-card mt-4 rounded-3xl p-5" aria-labelledby="profile-access-heading">
                <h2 id="profile-access-heading" className="flex items-center gap-2 text-base font-semibold text-foreground">
                    <ShieldCheck className="h-5 w-5 text-primary" /> Your access
                </h2>
                <div className="mt-4 grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <p className="text-xs text-muted-foreground">Role</p>
                        <p className="mt-1 font-medium text-foreground">
                            {profile.role_label ?? profile.role ?? '—'}
                            {profile.role_expired && (
                                <Badge tone="danger" size="sm" className="ml-2">Expired</Badge>
                            )}
                        </p>
                        {profile.role_expires_at && (
                            <p className="mt-1 flex items-center gap-1 text-xs text-muted-foreground">
                                <CalendarClock className="h-3 w-3" /> Until {formatDate(profile.role_expires_at)}
                            </p>
                        )}
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">Placement</p>
                        <p className="mt-1 flex items-center gap-1 font-medium text-foreground">
                            <MapPin className="h-3.5 w-3.5 text-muted-foreground" /> {profile.placement_label}
                        </p>
                        {profile.placement_level && <p className="mt-1 text-xs capitalize text-muted-foreground">{profile.placement_level.replace('_', ' ')} level</p>}
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">Party</p>
                        <p className="mt-1 font-medium text-foreground">{profile.party ? `${profile.party.name} (${profile.party.acronym})` : '—'}</p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">Activity</p>
                        <p className="mt-1 text-foreground">Last sign-in: {formatDate(profile.last_login_at)}</p>
                        <p className="mt-1 text-xs text-muted-foreground">Member since {formatDate(profile.created_at)}</p>
                    </div>
                </div>

                <div className="mt-5 border-t border-border/60 pt-4">
                    <p className="text-sm font-semibold text-foreground">
                        Effective permissions ({permissions.length})
                    </p>
                    {groupedPermissions.length === 0 ? (
                        <p className="mt-2 text-sm text-muted-foreground">No permissions granted. Ask a super admin to assign a role with access.</p>
                    ) : (
                        <div className="mt-3 space-y-3">
                            {groupedPermissions.map((group) => (
                                <div key={group.module}>
                                    <p className="mb-1 text-xs font-semibold uppercase tracking-wide text-muted-foreground">{group.module}</p>
                                    <div className="flex flex-wrap gap-1.5">
                                        {group.items.map((permission) => (
                                            <span key={permission} className="inline-flex items-center rounded-full bg-primary/10 px-2.5 py-0.5 text-[11px] font-medium text-primary">
                                                {permission}
                                            </span>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </section>
        </AdminLayout>
    );
}
