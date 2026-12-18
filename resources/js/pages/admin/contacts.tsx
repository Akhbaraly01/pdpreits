import { Head, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { api, errorMessage } from '@/lib/api';
import { Mail, Search, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import type { SharedProps } from '@/types';

type Message = {
    id: number;
    name: string;
    email: string;
    subject: string;
    message: string;
    status: string;
    created_at: string;
};

type Paginator<T> = {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
};

type Props = {
    messages: Paginator<Message>;
    filters: { search: string };
};

const STATUS_TONE: Record<string, 'success' | 'danger' | 'warning' | 'neutral'> = {
    new: 'warning',
    read: 'neutral',
    replied: 'success',
    closed: 'neutral',
};

export default function AdminContacts({ messages, filters }: Props) {
    const { props } = usePage<SharedProps>();
    const flash = props.flash;
    const [search, setSearch] = useState(filters.search);
    const [busyId, setBusyId] = useState<number | null>(null);
    const [message, setMessage] = useState<{ kind: 'success' | 'error'; text: string } | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<Message | null>(null);

    const applySearch = (event: FormEvent) => {
        event.preventDefault();
        router.get('/admin/contacts', { search: search.trim() || undefined }, { preserveScroll: true });
    };

    const setStatus = async (item: Message, status: string) => {
        setBusyId(item.id);
        setMessage(null);
        try {
            const json = await api.put<{ message: string }>(`/api/admin/civic/contacts/${item.id}`, { status });
            setMessage({ kind: 'success', text: json.message });
            router.reload({ only: ['messages'], preserveUrl: true });
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to update message') });
        } finally {
            setBusyId(null);
        }
    };

    const performDelete = async () => {
        if (!deleteTarget) return;
        const target = deleteTarget;
        setDeleteTarget(null);
        setBusyId(target.id);
        try {
            const json = await api.del<{ message: string }>(`/api/admin/civic/contacts/${target.id}`);
            setMessage({ kind: 'success', text: json.message });
            router.reload({ only: ['messages'], preserveUrl: true });
        } catch (e) {
            setMessage({ kind: 'error', text: errorMessage(e, 'Failed to delete message') });
        } finally {
            setBusyId(null);
        }
    };

    return (
        <AdminLayout title="Contact Messages">
            <Head title="Contact Messages" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Civic</p>
                <h1 className="mt-2 flex items-center gap-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                    <Mail className="h-8 w-8 text-primary" aria-hidden="true" /> Contact Messages
                </h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    The public inbox. Mark messages as read or replied, or delete them when they are resolved.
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

            <form onSubmit={applySearch} className="glass-card mb-6 grid gap-3 rounded-3xl p-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end">
                <div className="space-y-1">
                    <label className="text-xs font-medium text-foreground" htmlFor="contacts-search">Search</label>
                    <div className="relative">
                        <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                        <Input id="contacts-search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Name, email, or subject…" className="pl-10" />
                    </div>
                </div>
                <Button type="submit" className="btn-3d rounded-full">Search</Button>
            </form>

            <section className="glass-card overflow-hidden rounded-3xl shadow-sm ring-1 ring-transparent" aria-labelledby="contacts-heading">
                <div className="border-b border-border/60 px-5 py-4">
                    <h2 id="contacts-heading" className="text-base font-semibold text-foreground">Messages ({messages.total})</h2>
                </div>
                {messages.data.length === 0 ? (
                    <p className="px-5 py-10 text-center text-sm text-muted-foreground">No messages match this search.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[900px] text-sm">
                            <thead className="bg-muted/50 text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-3 text-left">Sender</th>
                                    <th className="px-4 py-3 text-left">Subject & message</th>
                                    <th className="px-4 py-3 text-left">Status</th>
                                    <th className="px-4 py-3 text-left">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {messages.data.map((item) => (
                                    <tr key={item.id} className="hover:bg-muted/30">
                                        <td className="px-4 py-3">
                                            <p className="font-medium text-foreground">{item.name}</p>
                                            <a href={`mailto:${item.email}`} className="text-xs text-primary hover:underline">{item.email}</a>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {new Date(item.created_at).toLocaleDateString(undefined, { dateStyle: 'medium' })}
                                            </p>
                                        </td>
                                        <td className="px-4 py-3">
                                            <p className="font-medium text-foreground">{item.subject}</p>
                                            <p className="mt-1 line-clamp-3 max-w-md whitespace-pre-line text-xs leading-relaxed text-muted-foreground">{item.message}</p>
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge tone={STATUS_TONE[item.status] ?? 'neutral'} size="sm">{item.status}</Badge>
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex flex-wrap gap-1">
                                                {item.status !== 'read' && (
                                                    <Button variant="secondary" size="sm" disabled={busyId === item.id} onClick={() => void setStatus(item, 'read')} className="btn-3d rounded-full">Mark read</Button>
                                                )}
                                                {item.status !== 'replied' && (
                                                    <Button variant="secondary" size="sm" disabled={busyId === item.id} onClick={() => void setStatus(item, 'replied')} className="btn-3d rounded-full">Mark replied</Button>
                                                )}
                                                {item.status !== 'closed' && (
                                                    <Button variant="ghost" size="sm" disabled={busyId === item.id} onClick={() => void setStatus(item, 'closed')} className="btn-3d rounded-full">Close</Button>
                                                )}
                                                <Button variant="ghost" size="sm" disabled={busyId === item.id} onClick={() => setDeleteTarget(item)} className="btn-3d rounded-full text-danger hover:text-danger" title="Delete message">
                                                    <Trash2 className="h-3.5 w-3.5" /> Delete
                                                </Button>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {messages.links.length > 3 && (
                    <div className="flex flex-wrap items-center gap-1 border-t border-border/60 px-5 py-3">
                        {messages.links.map((link, index) =>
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

            <ConfirmDialog
                open={deleteTarget !== null}
                title={`Delete message from ${deleteTarget?.name ?? ''}?`}
                description="This permanently removes the message from the inbox. This cannot be undone."
                confirmLabel="Delete message"
                onCancel={() => setDeleteTarget(null)}
                onConfirm={() => void performDelete()}
            />
        </AdminLayout>
    );
}
