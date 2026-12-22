import { Head, useForm } from '@inertiajs/react';
import { HandCoins, ShieldCheck } from 'lucide-react';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { PublicLayout } from '@/layouts/PublicLayout';

type Pledge = {
    reference: string;
    donor_name: string;
    amount_kobo: number;
    currency: string;
    status: string;
    created_at: string | null;
};

type Props = {
    recentPledges: Pledge[];
    totals: {
        pledged_count: number;
        pledged_kobo: number;
        paid_count: number;
        paid_kobo: number;
    };
};

const naira = (kobo: number) =>
    new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN', maximumFractionDigits: 0 }).format(kobo / 100);

const inputClass =
    'h-11 w-full rounded-xl border border-border bg-input px-3.5 text-sm text-foreground outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/25';
const labelClass = 'mb-1 block text-sm font-medium';

export default function Donate({ recentPledges, totals }: Props) {
    const form = useForm({
        donor_name: '',
        email: '',
        amount_naira: '',
        method: 'bank_transfer',
        is_anonymous: false,
        message: '',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.post('/donate', { preserveScroll: true });
    };

    return (
        <PublicLayout>
            <Head title="Support APM REITS" />
            <main id="main-content" className="container-page py-10">
                <div className="max-w-3xl">
                    <h1 className="text-3xl font-semibold tracking-tight">Support realtime election tracking</h1>
                    <p className="mt-3 leading-relaxed text-muted">
                        APM REITS is sustained by voluntary support. Record a pledge below — our
                        team will contact you to complete it securely.
                    </p>
                </div>

                <div className="mt-6 flex items-start gap-3 rounded-2xl border border-primary/30 bg-primary/10 px-4 py-3" role="note">
                    <ShieldCheck className="mt-0.5 size-5 shrink-0 text-primary" aria-hidden="true" />
                    <p className="text-sm leading-relaxed">
                        <strong className="font-semibold">Pledges only — no payment is taken on this site.</strong>{' '}
                        Money only moves through a licensed provider with reconciliation, so every
                        record here stays “pledged” until completed off-platform. Nothing on this
                        page is a charge.
                    </p>
                </div>

                <div className="mt-8 grid items-start gap-6 lg:grid-cols-[1.2fr_1fr]">
                    <form onSubmit={submit} className="glass-card rounded-3xl p-5 sm:p-7" noValidate>
                        <h2 className="flex items-center gap-2 text-lg font-semibold">
                            <HandCoins className="size-5 text-primary" aria-hidden="true" />
                            Record a pledge
                        </h2>

                        <div className="mt-5 space-y-4">
                            <label className="flex min-h-11 items-center gap-3 text-sm">
                                <input
                                    type="checkbox"
                                    checked={form.data.is_anonymous}
                                    onChange={(event) => form.setData('is_anonymous', event.target.checked)}
                                    className="size-5 rounded border-border accent-primary"
                                />
                                <span>Keep my name anonymous in the public pledge list</span>
                            </label>

                            {!form.data.is_anonymous && (
                                <div>
                                    <label htmlFor="donor-name" className={labelClass}>Your name *</label>
                                    <Input
                                        id="donor-name"
                                        value={form.data.donor_name}
                                        onChange={(event) => form.setData('donor_name', event.target.value)}
                                        placeholder="Full name"
                                        className={inputClass}
                                    />
                                    {form.errors.donor_name && <p role="alert" className="mt-1 text-sm text-danger">{form.errors.donor_name}</p>}
                                </div>
                            )}

                            <div>
                                <label htmlFor="donor-email" className={labelClass}>Email *</label>
                                <Input
                                    id="donor-email"
                                    type="email"
                                    value={form.data.email}
                                    onChange={(event) => form.setData('email', event.target.value)}
                                    placeholder="you@example.org"
                                    className={inputClass}
                                />
                                {form.errors.email && <p role="alert" className="mt-1 text-sm text-danger">{form.errors.email}</p>}
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label htmlFor="donor-amount" className={labelClass}>Amount (₦) *</label>
                                    <Input
                                        id="donor-amount"
                                        type="number"
                                        min={100}
                                        step={100}
                                        inputMode="numeric"
                                        value={form.data.amount_naira}
                                        onChange={(event) => form.setData('amount_naira', event.target.value)}
                                        placeholder="5000"
                                        className={inputClass}
                                    />
                                    {form.errors.amount_naira && <p role="alert" className="mt-1 text-sm text-danger">{form.errors.amount_naira}</p>}
                                </div>
                                <div>
                                    <label htmlFor="donor-method" className={labelClass}>Preferred method</label>
                                    <select
                                        id="donor-method"
                                        value={form.data.method}
                                        onChange={(event) => form.setData('method', event.target.value)}
                                        className={inputClass}
                                    >
                                        <option value="bank_transfer">Bank transfer</option>
                                        <option value="card">Card (arranged securely)</option>
                                        <option value="cash">Cash (arranged with the team)</option>
                                    </select>
                                </div>
                            </div>

                            <div>
                                <label htmlFor="donor-message" className={labelClass}>Message (optional)</label>
                                <textarea
                                    id="donor-message"
                                    value={form.data.message}
                                    onChange={(event) => form.setData('message', event.target.value)}
                                    rows={3}
                                    placeholder="Anything you would like the team to know"
                                    className="w-full rounded-xl border border-border bg-input px-3.5 py-2.5 text-sm text-foreground outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/25"
                                />
                                {form.errors.message && <p role="alert" className="mt-1 text-sm text-danger">{form.errors.message}</p>}
                            </div>
                        </div>

                        <Button type="submit" disabled={form.processing} className="mt-6 min-h-11 w-full sm:w-auto">
                            {form.processing ? 'Recording…' : 'Record my pledge'}
                        </Button>
                    </form>

                    <section className="glass-card rounded-3xl p-5 sm:p-7" aria-label="Pledge transparency">
                        <h2 className="text-lg font-semibold">Funding transparency</h2>
                        <dl className="mt-4 space-y-3 text-sm">
                            <div className="flex items-center justify-between gap-3">
                                <dt className="text-muted">Pledges recorded</dt>
                                <dd className="font-semibold tabular-nums">{totals.pledged_count.toLocaleString()}</dd>
                            </div>
                            <div className="flex items-center justify-between gap-3">
                                <dt className="text-muted">Pledged total</dt>
                                <dd className="font-semibold tabular-nums">{naira(totals.pledged_kobo)}</dd>
                            </div>
                            <div className="flex items-center justify-between gap-3">
                                <dt className="text-muted">Completed (reconciled)</dt>
                                <dd className="font-semibold tabular-nums">
                                    {totals.paid_count.toLocaleString()} · {naira(totals.paid_kobo)}
                                </dd>
                            </div>
                        </dl>

                        <h3 className="mt-6 font-semibold">Recent pledges</h3>
                        {recentPledges.length === 0 ? (
                            <p className="mt-2 text-sm text-muted">No pledges recorded yet — be the first.</p>
                        ) : (
                            <ul className="mt-2 divide-y divide-border/60">
                                {recentPledges.map((pledge) => (
                                    <li key={pledge.reference} className="flex items-center justify-between gap-3 py-2.5 text-sm">
                                        <div className="min-w-0">
                                            <p className="truncate font-medium">{pledge.donor_name}</p>
                                            <p className="font-mono text-xs text-muted">{pledge.reference}</p>
                                        </div>
                                        <div className="shrink-0 text-right">
                                            <p className="font-semibold tabular-nums">{naira(pledge.amount_kobo)}</p>
                                            <p className="text-xs capitalize text-muted">{pledge.status}</p>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                        <p className="mt-4 text-xs leading-relaxed text-muted">
                            Donor email addresses are never published. “Pledged” means recorded here
                            and awaiting completion off-platform; only reconciled payments count as received.
                        </p>
                    </section>
                </div>
            </main>
        </PublicLayout>
    );
}
