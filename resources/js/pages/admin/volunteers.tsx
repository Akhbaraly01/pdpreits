import { Head, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { api, errorMessage } from '@/lib/api';
import { HeartHandshake, Search } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import type { SharedProps } from '@/types';

type GeoRef = { id: number; name: string } | null;

type Application = {
    id: number;
    full_name: string;
    email: string;
    phone: string;
    motivation: string | null;
    status: string;
    created_at: string;
    state: GeoRef;
    lga: GeoRef;
    ward: GeoRef;
    polling_unit: GeoRef & { code?: string };
};

type Paginator<T> = {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
};

type Props = {
    applications: Paginator<Application>;
    statuses: { value: string; label: string }[];
    filters: { status: string; search: string };
};

const STATUS_TONE: Record<string, 'success' | 'danger' | 'warning' | 'neutral'> = {
    approved: 'success',
    rejected: 'danger',
    waitlisted: 'warning',
    pending: 'neutral',
};

export default function AdminVolunteers({ applications, statuses, filters }: Props) {
    const { props } = usePage<SharedProps>();
    const flash = props.flash;
    const [search, setSearch] = useState(filters.search);
    const [busyId, setBusyId] = useState<number | null>(null);
    const [message, setMessage] = useState<{ kind: 'success' | 'error'; text: string } | null>(null);

    const applyFilters = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/admin/volunteers',
            { search: search.trim() || undefined, status: filters.status || undefined },
            { preserveScroll: true },
        );
    };

    const setStatus = async (application: Application, status: string) => {
        setBusyId(application.id);
        setMessage(null);
        try {
            const json = await api.put<{ message: string }>(`/api/admin/civic/volunteers/${application.id}`, { status });
            setMessage({ kind: 'success', text: json.message });
            router.reload({ only: ['applications'], preserveUrl: true });
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to update application') });
        } finally {
            setBusyId(null);
        }
    };

    return (
        <AdminLayout title="Volunteer Applications">
            <Head title="Volunteer Applications" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Civic</p>
                <h1 className="mt-2 flex items-center gap-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                    <HeartHandshake className="h-8 w-8 text-primary" aria-hidden="true" /> Volunteer Applications
                </h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Review public volunteer applications, approve or waitlist them, then onboard approved applicants through Enrollment.
                </p>
            </div>

            {(flash?.success || message) && (
                <div
                    className={`mb-4 rounded-2xl px-4 py-3 text-sm font-medium shadow-lg backdrop-blur-md border ${
                        (message?.kind ?? 'success') === 'success'
                            ? 'bg-success/15 text-success border-success/30'
                            : 'bg-danger/15 text-danger border-danger/30'
                    }`}
                    role="status"
                >
                    {message?.text ?? flash?.success}
                </div>
            )}

            <form onSubmit={applyFilters} className="glass-card mb-6 grid gap-3 rounded-3xl p-4 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:items-end">
                <div className="space-y-1">
                    <label className="text-xs font-medium text-foreground" htmlFor="volunteer-search">Search</label>
                    <div className="relative">
                        <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                        <Input id="volunteer-search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Name, email, or phone…" className="pl-10" />
                    </div>
                </div>
                <div className="space-y-1">
                    <label className="text-xs font-medium text-foreground" htmlFor="volunteer-status">Status</label>
                    <select
                        id="volunteer-status"
                        className="h-11 w-full rounded-full border border-border bg-input/80 px-3 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25"
                        value={filters.status}
                        onChange={(e) => router.get('/admin/volunteers', { status: e.target.value || undefined, search: search.trim() || undefined }, { preserveScroll: true })}
                    >
                        <option value="">All statuses</option>
                        {statuses.map((s) => (
                            <option key={s.value} value={s.value}>{s.label}</option>
                        ))}
                    </select>
                </div>
                <Button type="submit" className="btn-3d rounded-full">Search</Button>
            </form>

            <section className="glass-card overflow-hidden rounded-3xl shadow-sm ring-1 ring-transparent" aria-labelledby="volunteers-heading">
                <div className="border-b border-border/60 px-5 py-4">
                    <h2 id="volunteers-heading" className="text-base font-semibold text-foreground">
                        Applications ({applications.total})
                    </h2>
                </div>
                {applications.data.length === 0 ? (
                    <p className="px-5 py-10 text-center text-sm text-muted-foreground">No applications match these filters.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[900px] text-sm">
                            <thead className="bg-muted/50 text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-3 text-left">Applicant</th>
                                    <th className="px-4 py-3 text-left">Placement</th>
                                    <th className="px-4 py-3 text-left">Motivation</th>
                                    <th className="px-4 py-3 text-left">Status</th>
                                    <th className="px-4 py-3 text-left">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {applications.data.map((application) => (
                                    <tr key={application.id} className="hover:bg-muted/30">
                                        <td className="px-4 py-3">
                                            <p className="font-medium text-foreground">{application.full_name}</p>
                                            <p className="text-xs text-muted-foreground">{application.email}</p>
                                            <p className="text-xs text-muted-foreground">{application.phone}</p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {new Date(application.created_at).toLocaleDateString(undefined, { dateStyle: 'medium' })}
                                            </p>
                                        </td>
                                        <td className="px-4 py-3 text-xs text-muted-foreground">
                                            {[application.state?.name, application.lga?.name, application.ward?.name, application.polling_unit?.name]
                                                .filter(Boolean)
                                                .join(' → ') || '—'}
                                        </td>
                                        <td className="px-4 py-3 text-xs text-muted-foreground">
                                            <p className="line-clamp-3 max-w-xs">{application.motivation ?? '—'}</p>
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge tone={STATUS_TONE[application.status] ?? 'neutral'} size="sm">{application.status}</Badge>
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex flex-wrap gap-1">
                                                {application.status !== 'approved' && (
                                                    <Button size="sm" disabled={busyId === application.id} onClick={() => void setStatus(application, 'approved')} className="btn-3d rounded-full">Approve</Button>
                                                )}
                                                {application.status !== 'waitlisted' && (
                                                    <Button variant="secondary" size="sm" disabled={busyId === application.id} onClick={() => void setStatus(application, 'waitlisted')} className="btn-3d rounded-full">Waitlist</Button>
                                                )}
                                                {application.status !== 'rejected' && (
                                                    <Button variant="ghost" size="sm" disabled={busyId === application.id} onClick={() => void setStatus(application, 'rejected')} className="btn-3d rounded-full text-danger hover:text-danger">Reject</Button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {applications.links.length > 3 && (
                    <div className="flex flex-wrap items-center gap-1 border-t border-border/60 px-5 py-3">
                        {applications.links.map((link, index) =>
                            link.url ? (
                                <button
                                    key={index}
                                    type="button"
                                    onClick={() => router.get(link.url as string, {}, { preserveScroll: true })}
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
