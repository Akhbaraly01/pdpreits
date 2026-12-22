import { Head, Link } from '@inertiajs/react';
import { Send, ShieldCheck, Users, Activity, Mail, Phone, Clock } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { PublicLayout } from '@/layouts/PublicLayout';

export default function CommunicationsPage() {
    return (
        <PublicLayout>
            <Head title="Communications Hub" />

            <section className="container-page py-16 sm:py-20">
                <Link
                    href="/"
                    className="inline-flex items-center gap-2 text-sm font-medium text-muted transition hover:text-foreground"
                >
                    <Link
                        href="/"
                        onClick={(e) => {
                            e.preventDefault();
                        }}
                        className="text-sm font-medium text-muted transition hover:text-foreground"
                    >
                        Back to home
                    </Link>
                </Link>

                <div className="mt-6 max-w-3xl">
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge tone="primary">{<Send className="mr-1.5 size-4" />}</Badge>
                        <Badge tone="neutral">Broadcast Hub</Badge>
                    </div>
                    <h1 className="mt-4 text-balance text-4xl font-semibold tracking-tight sm:text-5xl">
                        Communications & Broadcast
                    </h1>
                    <p className="mt-3 max-w-2xl text-sm leading-relaxed text-muted">
                        Targeted SMS and in-app alerts to field agents by State, LGA, or Ward, plus two-way
                        situation room support tickets. All messages are logged and auditable.
                    </p>
                </div>

                <div className="mt-12 grid gap-6 lg:grid-cols-2">
                    <div className="rounded-2xl border border-border bg-card/50 p-6">
                        <h2 className="text-sm font-semibold text-foreground mb-4 flex items-center gap-2">
                            <Mail className="size-4 text-primary" aria-hidden="true" />
                            Broadcast Alerts
                        </h2>
                        <p className="text-sm text-muted mb-6">
                            Send targeted alerts to field agents by geographic scope. Messages are delivered
                            via in-app notification and SMS where available.
                        </p>
                        <div className="space-y-3">
                            {[{
                                label: 'All agents nationwide',
                                desc: 'Broadcast to every deployed APM agent',
                                badge: 'National',
                            }, {
                                label: 'State-level alert',
                                desc: 'Target agents in a specific state',
                                badge: 'State',
                            }, {
                                label: 'LGA-level alert',
                                desc: 'Target agents in a specific LGA',
                                badge: 'LGA',
                            }, {
                                label: 'Ward-level alert',
                                desc: 'Target agents in a specific ward',
                                badge: 'Ward',
                            }].map((item, i) => (
                                <div key={i} className="flex items-center justify-between p-3 rounded-xl border border-border/60 hover:bg-primary/3 transition">
                                    <div>
                                        <p className="text-sm font-semibold">{item.label}</p>
                                        <p className="text-[10px] text-muted">{item.desc}</p>
                                    </div>
                                    <Badge tone="neutral" size="sm">{item.badge}</Badge>
                                </div>
                            ))}
                        </div>
                        <div className="mt-6">
                            <button className="w-full flex items-center justify-center gap-2 rounded-xl bg-primary px-4 py-3 text-sm font-semibold text-primary-foreground hover:bg-primary/90 transition">
                                <Send className="size-4" />
                                Compose New Broadcast
                            </button>
                        </div>
                    </div>

                    <div className="rounded-2xl border border-border bg-card/50 p-6">
                        <h2 className="text-sm font-semibold text-foreground mb-4 flex items-center gap-2">
                            <ShieldCheck className="size-4 text-primary" aria-hidden="true" />
                            Situation Room Support
                        </h2>
                        <p className="text-sm text-muted mb-6">
                            Two-way support tickets between field agents and the national situation room.
                            Track status from open to resolved.
                        </p>
                        <div className="space-y-3">
                            {[{
                                label: 'Open Tickets',
                                value: '12',
                                tone: 'warning',
                            }, {
                                label: 'In Progress',
                                value: '5',
                                tone: 'primary',
                            }, {
                                label: 'Resolved Today',
                                value: '23',
                                tone: 'success',
                            }].map((item, i) => (
                                <div key={i} className="flex items-center justify-between p-3 rounded-xl border border-border/60 hover:bg-primary/3 transition">
                                    <div>
                                        <p className="text-sm font-semibold">{item.label}</p>
                                        <p className="text-[10px] text-muted">Support tickets</p>
                                    </div>
                                    <Badge tone={item.tone as any} size="sm">{item.value}</Badge>
                                </div>
                            ))}
                        </div>
                        <div className="mt-6">
                            <button className="w-full flex items-center justify-center gap-2 rounded-xl border border-primary px-4 py-3 text-sm font-semibold text-primary hover:bg-primary/5 transition">
                                <Clock className="size-4" />
                                Open a Support Ticket
                            </button>
                        </div>
                    </div>
                </div>

                <div className="mt-12 rounded-2xl border border-border bg-card/50 p-6">
                    <h2 className="text-sm font-semibold text-foreground mb-4">Recent Broadcasts</h2>
                    <div className="space-y-3">
                        {[{
                            time: '2h ago',
                            title: 'Security advisory: polling unit access',
                            scope: 'All states',
                            status: 'Delivered',
                        }, {
                            time: '5h ago',
                            title: 'EC8A submission deadline reminder',
                            scope: 'Bauchi State',
                            status: 'Delivered',
                        }, {
                            time: '1d ago',
                            title: 'Materials arrival update',
                            scope: 'Kano LGA',
                            status: 'Read by 89%',
                        }].map((item, i) => (
                            <div key={i} className="flex items-center justify-between p-3 rounded-xl border border-border/60 hover:bg-primary/3 transition">
                                <div>
                                    <p className="text-sm font-semibold">{item.title}</p>
                                    <p className="text-[10px] text-muted">{item.scope} · {item.time}</p>
                                </div>
                                <Badge tone="success" size="sm">{item.status}</Badge>
                            </div>
                        ))}
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
