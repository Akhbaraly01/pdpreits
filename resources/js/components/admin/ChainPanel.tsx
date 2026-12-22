import { useEffect, useState } from 'react';
import { api, errorMessage } from '@/lib/api';
import { Badge } from '@/components/ui/Badge';
import { Phone, Mail, MessageCircle, ChevronDown, ChevronRight, Users, ArrowUpRight } from 'lucide-react';

type Person = {
    id: number;
    name: string;
    initials: string;
    role: string | null;
    role_label: string | null;
    phone: string | null;
    whatsapp_phone: string | null;
    email: string | null;
    scope: string;
};

type Head = {
    name: string;
    role: string;
    role_label: string;
    phone: string | null;
    email: string | null;
};

type ChainPayload = {
    scope: { level: string | null; label: string; is_national: boolean };
    head: Head | null;
    reports: Person[];
    counts: Record<string, number>;
};

function telHref(phone: string | null): string | undefined {
    if (!phone) return undefined;
    return `tel:${phone.replace(/[^\d+]/g, '')}`;
}

function waHref(phone: string | null): string | undefined {
    if (!phone) return undefined;
    const digits = phone.replace(/[^\d]/g, '');
    return `https://wa.me/${digits.replace(/^0/, '234')}`;
}

/**
 * "My chain of command" panel.
 *
 * Shows the officer above you (with a tap-to-call number) and everyone
 * reporting to you, so any level can escalate instantly.
 */
export function ChainPanel({ compact = false }: { compact?: boolean }) {
    const [data, setData] = useState<ChainPayload | null>(null);
    const [open, setOpen] = useState(!compact);
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        let cancelled = false;
        void (async () => {
            try {
                const res = await api.get<ChainPayload>('/admin/hierarchy/chain');
                if (!cancelled) setData(res);
            } catch (err) {
                if (!cancelled) console.warn(errorMessage(err, 'Failed to load chain'));
            } finally {
                if (!cancelled) setLoading(false);
            }
        })();
        return () => {
            cancelled = true;
        };
    }, []);

    if (loading) {
        return (
            <div className="glass rounded-3xl p-6">
                <p className="text-sm text-muted">Loading command chain...</p>
            </div>
        );
    }

    if (!data) return null;

    return (
        <div className="glass rounded-3xl p-6">
            <div className="flex items-start justify-between gap-3">
                <div>
                    <h2 className="text-lg font-semibold">Chain of command</h2>
                    <p className="text-sm text-muted">
                        Scope: <span className="font-medium text-foreground">{data.scope.label}</span>
                    </p>
                </div>
                {compact && (
                    <button
                        type="button"
                        onClick={() => setOpen((v) => !v)}
                        className="rounded-full p-1.5 text-muted transition hover:bg-foreground/5"
                        aria-label={open ? 'Collapse' : 'Expand'}
                    >
                        {open ? <ChevronDown className="h-4 w-4" /> : <ChevronRight className="h-4 w-4" />}
                    </button>
                )}
            </div>

            {data.head && (
                <div className="mt-4 rounded-2xl border border-primary/25 bg-primary/5 p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-primary">
                        Your reporting head
                    </p>
                    <div className="mt-2 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <p className="font-semibold text-foreground">{data.head.name}</p>
                            <p className="text-xs text-muted">{data.head.role_label}</p>
                        </div>
                        <div className="flex items-center gap-1.5">
                            {data.head.phone && (
                                <a
                                    href={telHref(data.head.phone)}
                                    className="inline-flex items-center gap-1.5 rounded-full bg-primary px-3 py-1.5 text-xs font-semibold text-primary-foreground"
                                >
                                    <Phone className="h-3.5 w-3.5" />
                                    {data.head.phone}
                                </a>
                            )}
                            {data.head.email && (
                                <a
                                    href={`mailto:${data.head.email}`}
                                    className="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-3 py-1.5 text-xs font-semibold text-foreground"
                                >
                                    <Mail className="h-3.5 w-3.5" />
                                    Email
                                </a>
                            )}
                        </div>
                    </div>
                </div>
            )}

            {open && (
                <>
                    <div className="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
                        {[
                            { label: 'People', value: data.counts.people },
                            { label: 'Agents', value: data.counts.agents },
                            { label: 'Wards', value: data.counts.wards },
                            { label: 'Polling units', value: data.counts.polling_units },
                        ].map((item) => (
                            <div key={item.label} className="rounded-xl bg-foreground/[0.03] p-3">
                                <p className="text-xs text-muted">{item.label}</p>
                                <p className="text-xl font-semibold tabular-nums">
                                    {new Intl.NumberFormat('en-NG').format(item.value ?? 0)}
                                </p>
                            </div>
                        ))}
                    </div>

                    <div className="mt-4">
                        <div className="flex items-center justify-between">
                            <p className="flex items-center gap-2 text-sm font-semibold">
                                <Users className="h-4 w-4 text-muted" />
                                Under you ({data.reports.length})
                            </p>
                        </div>

                        {data.reports.length === 0 ? (
                            <p className="mt-3 rounded-xl bg-foreground/[0.03] p-3 text-sm text-muted">
                                Nobody is assigned beneath you yet.
                            </p>
                        ) : (
                            <ul className="mt-2 max-h-80 divide-y divide-border/50 overflow-y-auto">
                                {data.reports.map((person) => (
                                    <li key={person.id} className="flex min-w-0 items-center justify-between gap-3 py-2.5">
                                        <div className="flex min-w-0 flex-1 items-center gap-2.5">
                                            <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-bold text-primary">
                                                {person.initials}
                                            </span>
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-medium">{person.name}</p>
                                                <p className="truncate text-xs text-muted">
                                                    {person.role_label} · {person.scope}
                                                </p>
                                            </div>
                                        </div>
                                        <div className="flex shrink-0 items-center gap-1">
                                            {person.phone && (
                                                <a
                                                    href={telHref(person.phone)}
                                                    className="rounded-full p-2 text-muted transition hover:bg-foreground/5 hover:text-primary"
                                                    title={person.phone}
                                                >
                                                    <Phone className="h-3.5 w-3.5" />
                                                </a>
                                            )}
                                            {(person.whatsapp_phone || person.phone) && (
                                                <a
                                                    href={waHref(person.whatsapp_phone ?? person.phone)}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="rounded-full p-2 text-muted transition hover:bg-foreground/5 hover:text-success"
                                                    title="WhatsApp"
                                                >
                                                    <MessageCircle className="h-3.5 w-3.5" />
                                                </a>
                                            )}
                                            {person.email && (
                                                <a
                                                    href={`mailto:${person.email}`}
                                                    className="rounded-full p-2 text-muted transition hover:bg-foreground/5 hover:text-primary"
                                                    title={person.email}
                                                >
                                                    <Mail className="h-3.5 w-3.5" />
                                                </a>
                                            )}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </>
            )}
        </div>
    );
}

/**
 * Compact "head of unit" strip for unit dashboards (state/LGA/ward/PU pages).
 */
export function HeadContactCard({ head, level }: { head: Head | null; level: string }) {
    if (!head) {
        return (
            <div className="glass rounded-2xl p-4">
                <p className="text-xs font-semibold uppercase tracking-wider text-muted">
                    {level} head
                </p>
                <p className="mt-1 text-sm text-muted">No head assigned yet.</p>
            </div>
        );
    }

    return (
        <div className="glass rounded-2xl p-4">
            <div className="flex items-center justify-between">
                <div>
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">
                        {level} head
                    </p>
                    <p className="mt-1 font-semibold">{head.name}</p>
                    <Badge tone="primary" size="sm">{head.role_label}</Badge>
                </div>
                <div className="flex flex-col items-end gap-1.5">
                    {head.phone && (
                        <a
                            href={telHref(head.phone)}
                            className="inline-flex items-center gap-1.5 rounded-full bg-primary px-3 py-1.5 text-xs font-semibold text-primary-foreground"
                        >
                            <Phone className="h-3.5 w-3.5" />
                            {head.phone}
                        </a>
                    )}
                    {head.email && (
                        <a
                            href={`mailto:${head.email}`}
                            className="inline-flex items-center gap-1 text-xs text-primary hover:underline"
                        >
                            <ArrowUpRight className="h-3 w-3" />
                            Email head
                        </a>
                    )}
                </div>
            </div>
        </div>
    );
}
