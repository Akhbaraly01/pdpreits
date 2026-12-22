import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { api } from '@/lib/api';
import { CheckCircle2, HeartHandshake, MapPin } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import type { SharedProps } from '@/types';

type StateOption = { id: number; name: string; code: string };
type LgaOption = { id: number; name: string; code: string; state_id: number };
type WardOption = { id: number; name: string; code: string; lga_id: number };
type GeoOption = { code: string; name: string };

type Prefill = {
    full_name?: string;
    email?: string;
    phone?: string | null;
    state_id?: number | null;
    lga_id?: number | null;
    ward_id?: number | null;
    polling_unit_id?: number | null;
};

type Props = {
    states: StateOption[];
    lgas: LgaOption[];
    wards: WardOption[];
    prefill: Prefill;
};

const SELECT_CLASS =
    'h-11 w-full rounded-full border border-border bg-input/80 px-3 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60';

export default function Volunteer({ states, lgas: allLgas, wards: allWards, prefill }: Props) {
    const { props } = usePage<SharedProps>();
    const flash = props.flash;
    const [lgas, setLgas] = useState<GeoOption[]>([]);
    const [wards, setWards] = useState<GeoOption[]>([]);
    const [pus, setPus] = useState<{ id: number; code: string; name: string }[]>([]);
    const [stateCode, setStateCode] = useState('');
    const [lgaCode, setLgaCode] = useState('');
    const [wardCode, setWardCode] = useState('');

    const form = useForm({
        full_name: prefill.full_name ?? '',
        email: prefill.email ?? '',
        phone: prefill.phone ?? '',
        state_id: prefill.state_id ? String(prefill.state_id) : '',
        lga_id: prefill.lga_id ? String(prefill.lga_id) : '',
        ward_id: prefill.ward_id ? String(prefill.ward_id) : '',
        polling_unit_id: prefill.polling_unit_id ? String(prefill.polling_unit_id) : '',
        motivation: '',
        consent: false as boolean,
    });

    // The Geo API is code-keyed; look the matching prop row up by name.
    useEffect(() => {
        if (!form.data.state_id) return;
        const state = states.find((s) => String(s.id) === form.data.state_id);
        if (state) setStateCode(state.code);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [form.data.state_id, states]);

    useEffect(() => {
        if (!form.data.lga_id) return;
        const lga = allLgas.find((l) => String(l.id) === form.data.lga_id);
        if (lga) setLgaCode(lga.code);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [form.data.lga_id, allLgas]);

    useEffect(() => {
        if (!form.data.ward_id) return;
        const ward = allWards.find((w) => String(w.id) === form.data.ward_id);
        if (ward) setWardCode(ward.code);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [form.data.ward_id, allWards]);

    useEffect(() => {
        setLgas([]);
        if (!stateCode) return;
        let active = true;
        api.get<GeoOption[]>(`/api/lgas?state=${encodeURIComponent(stateCode)}`)
            .then((data) => active && setLgas(data))
            .catch(() => undefined);
        return () => {
            active = false;
        };
    }, [stateCode]);

    useEffect(() => {
        if (!lgaCode) return;
        const lga = lgas.find((l) => l.code === lgaCode);
        if (!lga) return;
        let active = true;
        api.get<GeoOption[]>(`/api/wards?lga=${encodeURIComponent(lgaCode)}`)
            .then((data) => active && setWards(data))
            .catch(() => undefined);
        return () => {
            active = false;
        };
    }, [lgaCode, lgas]);

    useEffect(() => {
        if (!wardCode) return;
        let active = true;
        api.get<{ id: number; code: string; name: string }[]>(`/api/polling-units?ward=${encodeURIComponent(wardCode)}`)
            .then((data) => active && setPus(data))
            .catch(() => undefined);
        return () => {
            active = false;
        };
    }, [wardCode]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/volunteer', { preserveScroll: true });
    };

    return (
        <PublicLayout>
            <Head title="Volunteer" />
            <main id="main-content" className="container-page py-10">
                <div className="mx-auto max-w-2xl">
                    <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Get involved</p>
                    <h1 className="mt-2 flex items-center gap-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                        <HeartHandshake className="h-8 w-8 text-primary" aria-hidden="true" /> Volunteer with APM REITS
                    </h1>
                    <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
                        Apply to support verified election reporting in your area. Volunteers are placed at polling-unit, ward, LGA, or state level and trained before deployment. Accounts are provisioned by administrators after review — applying does not create an account.
                    </p>

                    {flash?.success && (
                        <div className="mt-5 flex items-start gap-2 rounded-2xl border border-success/30 bg-success/10 px-4 py-3 text-sm text-success" role="status">
                            <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                            <p>{flash.success}</p>
                        </div>
                    )}

                    <form onSubmit={submit} className="glass-card mt-6 space-y-4 rounded-3xl p-5 sm:p-6">
                        <div className="space-y-1">
                            <label className="text-xs font-medium text-foreground" htmlFor="volunteer-name">Full name</label>
                            <Input id="volunteer-name" maxLength={160} value={form.data.full_name} onChange={(e) => form.setData('full_name', e.target.value)} disabled={form.processing} autoComplete="name" />
                            {form.errors.full_name && <p className="text-xs text-danger">{form.errors.full_name}</p>}
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-foreground" htmlFor="volunteer-email">Email</label>
                                <Input id="volunteer-email" type="email" maxLength={160} value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} disabled={form.processing} autoComplete="email" />
                                {form.errors.email && <p className="text-xs text-danger">{form.errors.email}</p>}
                            </div>
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-foreground" htmlFor="volunteer-phone">Phone</label>
                                <Input id="volunteer-phone" maxLength={32} value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} disabled={form.processing} autoComplete="tel" />
                                {form.errors.phone && <p className="text-xs text-danger">{form.errors.phone}</p>}
                            </div>
                        </div>

                        <div className="space-y-1">
                            <label className="flex items-center gap-1 text-xs font-medium text-foreground" htmlFor="volunteer-state">
                                <MapPin className="h-3 w-3" /> State you want to serve in
                            </label>
                            <select
                                id="volunteer-state"
                                className={SELECT_CLASS}
                                value={form.data.state_id}
                                onChange={(e) => {
                                    const value = e.target.value;
                                    form.setData((data) => ({ ...data, state_id: value, lga_id: '', ward_id: '', polling_unit_id: '' }));
                                    setStateCode(states.find((s) => String(s.id) === value)?.code ?? '');
                                    setLgaCode('');
                                    setWardCode('');
                                }}
                                disabled={form.processing}
                            >
                                <option value="">Select state</option>
                                {states.map((s) => (
                                    <option key={s.id} value={String(s.id)}>{s.name} ({s.code})</option>
                                ))}
                            </select>
                            {form.errors.state_id && <p className="text-xs text-danger">{form.errors.state_id}</p>}
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-foreground" htmlFor="volunteer-lga">LGA (optional)</label>
                                <select
                                    id="volunteer-lga"
                                    className={SELECT_CLASS}
                                    value={lgaCode}
                                    onChange={(e) => {
                                        setLgaCode(e.target.value);
                                        setWardCode('');
                                        const lga = allLgas.find((l) => l.code === e.target.value);
                                        form.setData((data) => ({ ...data, lga_id: lga ? String(lga.id) : '', ward_id: '', polling_unit_id: '' }));
                                    }}
                                    disabled={form.processing || !stateCode}
                                >
                                    <option value="">{stateCode ? 'Select LGA' : 'Select a state first'}</option>
                                    {lgas.map((l) => (
                                        <option key={l.code} value={l.code}>{l.name} ({l.code})</option>
                                    ))}
                                </select>
                                {form.errors.lga_id && <p className="text-xs text-danger">{form.errors.lga_id}</p>}
                            </div>
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-foreground" htmlFor="volunteer-ward">Ward (optional)</label>
                                <select
                                    id="volunteer-ward"
                                    className={SELECT_CLASS}
                                    value={wardCode}
                                    onChange={(e) => {
                                        setWardCode(e.target.value);
                                        const ward = allWards.find((w) => w.code === e.target.value);
                                        form.setData((data) => ({ ...data, ward_id: ward ? String(ward.id) : '', polling_unit_id: '' }));
                                    }}
                                    disabled={form.processing || !lgaCode}
                                >
                                    <option value="">{lgaCode ? 'Select ward' : 'Select an LGA first'}</option>
                                    {wards.map((w) => (
                                        <option key={w.code} value={w.code}>{w.name} ({w.code})</option>
                                    ))}
                                </select>
                                {form.errors.ward_id && <p className="text-xs text-danger">{form.errors.ward_id}</p>}
                            </div>
                        </div>

                        <div className="space-y-1">
                            <label className="text-xs font-medium text-foreground" htmlFor="volunteer-pu">Polling unit (optional)</label>
                            <select
                                id="volunteer-pu"
                                className={SELECT_CLASS}
                                value={form.data.polling_unit_id}
                                onChange={(e) => form.setData('polling_unit_id', e.target.value)}
                                disabled={form.processing || !wardCode}
                            >
                                <option value="">{wardCode ? 'Select polling unit' : 'Select a ward first'}</option>
                                {pus.map((pu) => (
                                    <option key={pu.id} value={String(pu.id)}>{pu.name} ({pu.code})</option>
                                ))}
                            </select>
                            {form.errors.polling_unit_id && <p className="text-xs text-danger">{form.errors.polling_unit_id}</p>}
                        </div>

                        <div className="space-y-1">
                            <label className="text-xs font-medium text-foreground" htmlFor="volunteer-motivation">Why do you want to volunteer? (optional)</label>
                            <textarea
                                id="volunteer-motivation"
                                rows={4}
                                maxLength={5000}
                                value={form.data.motivation}
                                onChange={(e) => form.setData('motivation', e.target.value)}
                                disabled={form.processing}
                                className="w-full rounded-2xl border border-border bg-input/80 px-4 py-3 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60"
                                placeholder="Tell us briefly about your experience and availability."
                            />
                            {form.errors.motivation && <p className="text-xs text-danger">{form.errors.motivation}</p>}
                        </div>

                        <label className="flex items-start gap-2 text-sm text-foreground">
                            <input
                                type="checkbox"
                                checked={form.data.consent}
                                onChange={(e) => form.setData('consent', e.target.checked)}
                                disabled={form.processing}
                                className="mt-0.5"
                            />
                            <span>I consent to APM REITS processing my details to review this application and contact me about placement.</span>
                        </label>
                        {form.errors.consent && <p className="text-xs text-danger">{form.errors.consent}</p>}

                        <Button type="submit" disabled={form.processing || !form.data.consent} className="btn-3d w-full rounded-full">
                            {form.processing ? 'Submitting…' : 'Submit application'}
                        </Button>

                        <p className="text-center text-xs text-muted-foreground">
                            Already have an account? <Link href="/login" className="font-medium text-primary hover:underline">Sign in</Link>
                        </p>
                    </form>
                </div>
            </main>
        </PublicLayout>
    );
}
