import { Head, useForm, usePage } from '@inertiajs/react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { CheckCircle2, Mail } from 'lucide-react';
import type { FormEvent } from 'react';
import type { SharedProps } from '@/types';

export default function Contact() {
    const { props } = usePage<SharedProps>();
    const flash = props.flash;

    const form = useForm({
        name: '',
        email: '',
        subject: '',
        message: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/contact', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <PublicLayout>
            <Head title="Contact" />
            <main id="main-content" className="container-page py-10">
                <div className="mx-auto max-w-2xl">
                    <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Get in touch</p>
                    <h1 className="mt-2 flex items-center gap-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                        <Mail className="h-8 w-8 text-primary" aria-hidden="true" /> Contact APM REITS
                    </h1>
                    <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
                        Questions about results, methodology, volunteering, or a submission? Send us a message and we will reply to your email.
                    </p>

                    {flash?.success && (
                        <div className="mt-5 flex items-start gap-2 rounded-2xl border border-success/30 bg-success/10 px-4 py-3 text-sm text-success" role="status">
                            <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                            <p>{flash.success}</p>
                        </div>
                    )}

                    <form onSubmit={submit} className="glass-card mt-6 space-y-4 rounded-3xl p-5 sm:p-6">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-foreground" htmlFor="contact-name">Your name</label>
                                <Input id="contact-name" maxLength={160} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} disabled={form.processing} autoComplete="name" />
                                {form.errors.name && <p className="text-xs text-danger">{form.errors.name}</p>}
                            </div>
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-foreground" htmlFor="contact-email">Email</label>
                                <Input id="contact-email" type="email" maxLength={160} value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} disabled={form.processing} autoComplete="email" />
                                {form.errors.email && <p className="text-xs text-danger">{form.errors.email}</p>}
                            </div>
                        </div>
                        <div className="space-y-1">
                            <label className="text-xs font-medium text-foreground" htmlFor="contact-subject">Subject</label>
                            <Input id="contact-subject" maxLength={200} value={form.data.subject} onChange={(e) => form.setData('subject', e.target.value)} disabled={form.processing} />
                            {form.errors.subject && <p className="text-xs text-danger">{form.errors.subject}</p>}
                        </div>
                        <div className="space-y-1">
                            <label className="text-xs font-medium text-foreground" htmlFor="contact-message">Message</label>
                            <textarea
                                id="contact-message"
                                rows={6}
                                maxLength={5000}
                                value={form.data.message}
                                onChange={(e) => form.setData('message', e.target.value)}
                                disabled={form.processing}
                                className="w-full rounded-2xl border border-border bg-input/80 px-4 py-3 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60"
                            />
                            {form.errors.message && <p className="text-xs text-danger">{form.errors.message}</p>}
                        </div>
                        <Button type="submit" disabled={form.processing} className="btn-3d w-full rounded-full">
                            {form.processing ? 'Sending…' : 'Send message'}
                        </Button>
                    </form>
                </div>
            </main>
        </PublicLayout>
    );
}
