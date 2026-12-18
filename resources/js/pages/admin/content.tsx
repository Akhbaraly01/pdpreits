import { Head, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Input } from '@/components/ui/Input';
import { api, errorMessage } from '@/lib/api';
import { FileText, Newspaper, Plus, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import type { SharedProps } from '@/types';

type FaqRow = { id: number; category: string; question: string; answer: string; sort_order: number; is_active: boolean };
type MediaRow = { id: number; outlet: string; title: string; url: string; published_at: string | null; excerpt: string | null; sort_order: number; is_active: boolean };

type Props = { faqs: FaqRow[]; media: MediaRow[] };

const SELECT_CLASS =
    'h-11 w-full rounded-full border border-border bg-input/80 px-3 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60';

export default function AdminContent({ faqs, media }: Props) {
    const { props } = usePage<SharedProps>();
    const flash = props.flash;
    const permissions = props.auth.user?.permissions ?? [];
    const isSuperAdmin = props.auth.user?.is_super_admin ?? false;
    const canManage = isSuperAdmin || permissions.includes('content.content.manage');

    const [banner, setBanner] = useState<{ kind: 'success' | 'error'; text: string } | null>(null);
    const [busy, setBusy] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState<{ kind: 'faq' | 'media'; row: FaqRow | MediaRow } | null>(null);

    const [faqForm, setFaqForm] = useState({ id: null as number | null, category: '', question: '', answer: '', sort_order: '0', is_active: true });
    const [mediaForm, setMediaForm] = useState({ id: null as number | null, outlet: '', title: '', url: '', published_at: '', excerpt: '', sort_order: '0', is_active: true });

    const reload = () => router.reload({ only: ['faqs', 'media'], preserveUrl: true });

    const submitFaq = async (event: FormEvent) => {
        event.preventDefault();
        setBusy(true);
        setBanner(null);
        try {
            const payload = {
                category: faqForm.category,
                question: faqForm.question,
                answer: faqForm.answer,
                sort_order: Number(faqForm.sort_order || 0),
                is_active: faqForm.is_active,
            };
            const json = faqForm.id
                ? await api.put<{ message: string }>(`/api/admin/civic/faqs/${faqForm.id}`, payload)
                : await api.post<{ message: string }>('/api/admin/civic/faqs', payload);
            setBanner({ kind: 'success', text: json.message });
            setFaqForm({ id: null, category: '', question: '', answer: '', sort_order: '0', is_active: true });
            reload();
        } catch (e) {
            setBanner({ kind: 'error', text: errorMessage(e, 'Failed to save FAQ') });
        } finally {
            setBusy(false);
        }
    };

    const submitMedia = async (event: FormEvent) => {
        event.preventDefault();
        setBusy(true);
        setBanner(null);
        try {
            const payload = {
                outlet: mediaForm.outlet,
                title: mediaForm.title,
                url: mediaForm.url,
                published_at: mediaForm.published_at || null,
                excerpt: mediaForm.excerpt || null,
                sort_order: Number(mediaForm.sort_order || 0),
                is_active: mediaForm.is_active,
            };
            const json = mediaForm.id
                ? await api.put<{ message: string }>(`/api/admin/civic/media/${mediaForm.id}`, payload)
                : await api.post<{ message: string }>('/api/admin/civic/media', payload);
            setBanner({ kind: 'success', text: json.message });
            setMediaForm({ id: null, outlet: '', title: '', url: '', published_at: '', excerpt: '', sort_order: '0', is_active: true });
            reload();
        } catch (e) {
            setBanner({ kind: 'error', text: errorMessage(e, 'Failed to save media citation') });
        } finally {
            setBusy(false);
        }
    };

    const performDelete = async () => {
        if (!deleteTarget) return;
        const target = deleteTarget;
        setDeleteTarget(null);
        setBusy(true);
        setBanner(null);
        try {
            const endpoint = target.kind === 'faq' ? `/api/admin/civic/faqs/${target.row.id}` : `/api/admin/civic/media/${target.row.id}`;
            const json = await api.del<{ message: string }>(endpoint);
            setBanner({ kind: 'success', text: json.message });
            reload();
        } catch (e) {
            setBanner({ kind: 'error', text: errorMessage(e, 'Failed to delete') });
        } finally {
            setBusy(false);
        }
    };

    return (
        <AdminLayout title="Public Content">
            <Head title="Public Content" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Civic</p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">Public Content</h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Manage the public FAQ and media citations shown on the site. Inactive items are hidden from visitors.
                </p>
            </div>

            {(flash?.success || banner) && (
                <div
                    className={`mb-4 rounded-2xl px-4 py-3 text-sm font-medium shadow-lg backdrop-blur-md border ${
                        (banner?.kind ?? 'success') === 'success'
                            ? 'bg-success/15 text-success border-success/30'
                            : 'bg-danger/15 text-danger border-danger/30'
                    }`}
                    role="status"
                >
                    {banner?.text ?? flash?.success}
                </div>
            )}

            <div className="grid gap-4 lg:grid-cols-2">
                <section className="glass-card rounded-3xl p-5" aria-labelledby="faq-admin-heading">
                    <h2 id="faq-admin-heading" className="flex items-center gap-2 text-base font-semibold text-foreground">
                        <FileText className="h-5 w-5 text-primary" /> FAQs ({faqs.length})
                    </h2>

                    {canManage && (
                        <form onSubmit={submitFaq} className="mt-4 space-y-3 rounded-2xl border border-border/60 bg-muted/20 p-4">
                            <p className="text-sm font-semibold text-foreground">{faqForm.id ? 'Edit FAQ' : 'Add FAQ'}</p>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="faq-category">Category</label>
                                    <Input id="faq-category" maxLength={64} required value={faqForm.category} onChange={(e) => setFaqForm({ ...faqForm, category: e.target.value })} placeholder="e.g. methodology" disabled={busy} />
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="faq-sort">Sort order</label>
                                    <Input id="faq-sort" type="number" min={0} max={100000} value={faqForm.sort_order} onChange={(e) => setFaqForm({ ...faqForm, sort_order: e.target.value })} disabled={busy} />
                                </div>
                            </div>
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-foreground" htmlFor="faq-question">Question</label>
                                <Input id="faq-question" maxLength={255} required value={faqForm.question} onChange={(e) => setFaqForm({ ...faqForm, question: e.target.value })} disabled={busy} />
                            </div>
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-foreground" htmlFor="faq-answer">Answer</label>
                                <textarea
                                    id="faq-answer"
                                    rows={4}
                                    maxLength={5000}
                                    required
                                    value={faqForm.answer}
                                    onChange={(e) => setFaqForm({ ...faqForm, answer: e.target.value })}
                                    disabled={busy}
                                    className="w-full rounded-2xl border border-border bg-input/80 px-4 py-3 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60"
                                />
                            </div>
                            <div className="flex flex-wrap items-center gap-3">
                                <label className="flex items-center gap-2 text-sm text-foreground">
                                    <input type="checkbox" checked={faqForm.is_active} onChange={(e) => setFaqForm({ ...faqForm, is_active: e.target.checked })} disabled={busy} />
                                    Visible on site
                                </label>
                                <Button type="submit" size="sm" disabled={busy} className="btn-3d rounded-full">
                                    <Plus className="h-3.5 w-3.5" /> {faqForm.id ? 'Save changes' : 'Add FAQ'}
                                </Button>
                                {faqForm.id && (
                                    <Button type="button" variant="ghost" size="sm" disabled={busy} onClick={() => setFaqForm({ id: null, category: '', question: '', answer: '', sort_order: '0', is_active: true })} className="btn-3d rounded-full">
                                        Cancel edit
                                    </Button>
                                )}
                            </div>
                        </form>
                    )}

                    <div className="mt-4 max-h-[32rem] space-y-2 overflow-y-auto pr-1">
                        {faqs.length === 0 ? (
                            <p className="rounded-2xl border border-border bg-muted/30 px-4 py-5 text-sm text-muted-foreground">No FAQs yet.</p>
                        ) : (
                            faqs.map((faq) => (
                                <div key={faq.id} className="glass-card rounded-2xl px-4 py-3">
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground capitalize">{faq.category}</p>
                                            <p className="mt-0.5 text-sm font-medium text-foreground">{faq.question}</p>
                                            <p className="mt-1 line-clamp-2 text-xs text-muted-foreground">{faq.answer}</p>
                                        </div>
                                        <Badge tone={faq.is_active ? 'success' : 'neutral'} size="sm" className="shrink-0">{faq.is_active ? 'Live' : 'Hidden'}</Badge>
                                    </div>
                                    {canManage && (
                                        <div className="mt-2 flex flex-wrap gap-1">
                                            <Button
                                                variant="secondary"
                                                size="sm"
                                                onClick={() => setFaqForm({ id: faq.id, category: faq.category, question: faq.question, answer: faq.answer, sort_order: String(faq.sort_order), is_active: faq.is_active })}
                                                className="btn-3d rounded-full"
                                            >
                                                Edit
                                            </Button>
                                            <Button variant="ghost" size="sm" onClick={() => setDeleteTarget({ kind: 'faq', row: faq })} className="btn-3d rounded-full text-danger hover:text-danger">
                                                <Trash2 className="h-3.5 w-3.5" /> Delete
                                            </Button>
                                        </div>
                                    )}
                                </div>
                            ))
                        )}
                    </div>
                </section>

                <section className="glass-card rounded-3xl p-5" aria-labelledby="media-admin-heading">
                    <h2 id="media-admin-heading" className="flex items-center gap-2 text-base font-semibold text-foreground">
                        <Newspaper className="h-5 w-5 text-primary" /> Media Citations ({media.length})
                    </h2>

                    {canManage && (
                        <form onSubmit={submitMedia} className="mt-4 space-y-3 rounded-2xl border border-border/60 bg-muted/20 p-4">
                            <p className="text-sm font-semibold text-foreground">{mediaForm.id ? 'Edit citation' : 'Add citation'}</p>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="media-outlet">Outlet</label>
                                    <Input id="media-outlet" maxLength={120} required value={mediaForm.outlet} onChange={(e) => setMediaForm({ ...mediaForm, outlet: e.target.value })} placeholder="e.g. Channels TV" disabled={busy} />
                                </div>
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="media-date">Published</label>
                                    <Input id="media-date" type="date" value={mediaForm.published_at} onChange={(e) => setMediaForm({ ...mediaForm, published_at: e.target.value })} disabled={busy} />
                                </div>
                            </div>
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-foreground" htmlFor="media-title">Title</label>
                                <Input id="media-title" maxLength={255} required value={mediaForm.title} onChange={(e) => setMediaForm({ ...mediaForm, title: e.target.value })} disabled={busy} />
                            </div>
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-foreground" htmlFor="media-url">URL</label>
                                <Input id="media-url" type="url" maxLength={2048} required value={mediaForm.url} onChange={(e) => setMediaForm({ ...mediaForm, url: e.target.value })} placeholder="https://…" disabled={busy} />
                            </div>
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-foreground" htmlFor="media-excerpt">Excerpt (optional)</label>
                                <textarea
                                    id="media-excerpt"
                                    rows={3}
                                    maxLength={1000}
                                    value={mediaForm.excerpt}
                                    onChange={(e) => setMediaForm({ ...mediaForm, excerpt: e.target.value })}
                                    disabled={busy}
                                    className="w-full rounded-2xl border border-border bg-input/80 px-4 py-3 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60"
                                />
                            </div>
                            <div className="grid gap-3 sm:grid-cols-2 sm:items-end">
                                <div className="space-y-1">
                                    <label className="text-xs font-medium text-foreground" htmlFor="media-sort">Sort order</label>
                                    <Input id="media-sort" type="number" min={0} max={100000} value={mediaForm.sort_order} onChange={(e) => setMediaForm({ ...mediaForm, sort_order: e.target.value })} disabled={busy} />
                                </div>
                                <label className="flex items-center gap-2 pb-2 text-sm text-foreground">
                                    <input type="checkbox" checked={mediaForm.is_active} onChange={(e) => setMediaForm({ ...mediaForm, is_active: e.target.checked })} disabled={busy} />
                                    Visible on site
                                </label>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Button type="submit" size="sm" disabled={busy} className="btn-3d rounded-full">
                                    <Plus className="h-3.5 w-3.5" /> {mediaForm.id ? 'Save changes' : 'Add citation'}
                                </Button>
                                {mediaForm.id && (
                                    <Button type="button" variant="ghost" size="sm" disabled={busy} onClick={() => setMediaForm({ id: null, outlet: '', title: '', url: '', published_at: '', excerpt: '', sort_order: '0', is_active: true })} className="btn-3d rounded-full">
                                        Cancel edit
                                    </Button>
                                )}
                            </div>
                        </form>
                    )}

                    <div className="mt-4 max-h-[32rem] space-y-2 overflow-y-auto pr-1">
                        {media.length === 0 ? (
                            <p className="rounded-2xl border border-border bg-muted/30 px-4 py-5 text-sm text-muted-foreground">No media citations yet.</p>
                        ) : (
                            media.map((item) => (
                                <div key={item.id} className="glass-card rounded-2xl px-4 py-3">
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{item.outlet}</p>
                                            <a href={item.url} target="_blank" rel="noopener noreferrer" className="mt-0.5 block truncate text-sm font-medium text-primary hover:underline">{item.title}</a>
                                            {item.published_at && <p className="mt-1 text-xs text-muted-foreground">{new Date(item.published_at).toLocaleDateString(undefined, { dateStyle: 'medium' })}</p>}
                                        </div>
                                        <Badge tone={item.is_active ? 'success' : 'neutral'} size="sm" className="shrink-0">{item.is_active ? 'Live' : 'Hidden'}</Badge>
                                    </div>
                                    {canManage && (
                                        <div className="mt-2 flex flex-wrap gap-1">
                                            <Button
                                                variant="secondary"
                                                size="sm"
                                                onClick={() => setMediaForm({ id: item.id, outlet: item.outlet, title: item.title, url: item.url, published_at: item.published_at ?? '', excerpt: item.excerpt ?? '', sort_order: String(item.sort_order), is_active: item.is_active })}
                                                className="btn-3d rounded-full"
                                            >
                                                Edit
                                            </Button>
                                            <Button variant="ghost" size="sm" onClick={() => setDeleteTarget({ kind: 'media', row: item })} className="btn-3d rounded-full text-danger hover:text-danger">
                                                <Trash2 className="h-3.5 w-3.5" /> Delete
                                            </Button>
                                        </div>
                                    )}
                                </div>
                            ))
                        )}
                    </div>
                </section>
            </div>

            <ConfirmDialog
                open={deleteTarget !== null}
                title={deleteTarget?.kind === 'faq' ? 'Delete this FAQ?' : 'Delete this media citation?'}
                description="It will be removed from the public site immediately. This cannot be undone."
                confirmLabel="Delete"
                onCancel={() => setDeleteTarget(null)}
                onConfirm={() => void performDelete()}
            />
        </AdminLayout>
    );
}
