import { Head, Link } from '@inertiajs/react';
import { Users, MapPin, ShieldCheck, Activity, Phone, Clock } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { PublicLayout } from '@/layouts/PublicLayout';

export default function AgentsPage() {
    return (
        <PublicLayout>
            <Head title="Field Agent Network" />

            <section className="container-page py-16 sm:py-20">
                <Link
                    href="/"
                    className="inline-flex items-center gap-2 text-sm font-medium text-muted transition hover:text-foreground"
                >
                    Back to home
                </Link>

                <div className="mt-6 max-w-3xl">
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge tone="primary">{<Users className="mr-1.5 size-4" />}</Badge>
                        <Badge tone="neutral">Agent Network</Badge>
                    </div>
                    <h1 className="mt-4 text-balance text-4xl font-semibold tracking-tight sm:text-5xl">
                        Field Agent Network
                    </h1>
                    <p className="mt-3 max-w-2xl text-sm leading-relaxed text-muted">
                        Live roster of deployed polling unit agents, online/offline heartbeat status,
                        GPS geofence verification, and direct dispatch messaging. Mobile-first for field
                        operations at polling units nationwide.
                    </p>
                </div>

                <div className="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {[
                        { label: 'Total Agents', value: '12,450', icon: <Users className="size-4 text-primary" /> },
                        { label: 'Online Now', value: '11,890', icon: <ShieldCheck className="size-4 text-success" /> },
                        { label: 'Offline', value: '560', icon: <Clock className="size-4 text-muted" /> },
                        { label: 'Geofence Verified', value: '11,890', icon: <MapPin className="size-4 text-primary" /> },
                    ].map((item, i) => (
                        <div key={i} className="rounded-2xl border border-border bg-card/50 p-5">
                            <div className="flex items-center justify-between mb-2">
                                <dt className="text-xs font-semibold uppercase tracking-[0.12em] text-muted">
                                    {item.label}
                                </dt>
                                <span className="text-muted">{item.icon}</span>
                            </div>
                            <dd className="text-2xl font-semibold tabular-nums">{item.value}</dd>
                        </div>
                    ))}
                </div>

                <div className="mt-12 rounded-2xl border border-border bg-card/50 p-6">
                    <h2 className="text-sm font-semibold text-foreground mb-4">Agent Roster</h2>
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr className="border-b border-border text-xs uppercase tracking-wider text-muted">
                                    <th className="px-4 py-3 font-semibold">Agent</th>
                                    <th className="px-4 py-3 font-semibold">Polling Unit</th>
                                    <th className="px-4 py-3 font-semibold">Ward / LGA</th>
                                    <th className="px-4 py-3 font-semibold">Status</th>
                                    <th className="px-4 py-3 font-semibold">Last Heartbeat</th>
                                    <th className="px-4 py-3 font-semibold text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border/70">
                                {[{
                                    name: 'Aisha Mohammed',
                                    pu: 'PU-BA-1-1',
                                    ward: 'Ward 1 · Bauchi LGA',
                                    status: 'Online',
                                    tone: 'success',
                                    heartbeat: '2 min ago',
                                }, {
                                    name: 'Bala Ibrahim',
                                    pu: 'PU-BA-1-2',
                                    ward: 'Ward 1 · Bauchi LGA',
                                    status: 'Online',
                                    tone: 'success',
                                    heartbeat: '1 min ago',
                                }, {
                                    name: 'Chioma Okonkwo',
                                    pu: 'PU-BA-1-3',
                                    ward: 'Ward 2 · Bauchi LGA',
                                    status: 'Offline',
                                    tone: 'danger',
                                    heartbeat: '45 min ago',
                                }, {
                                    name: 'David Okafor',
                                    pu: 'PU-BA-2-1',
                                    ward: 'Ward 3 · Bauchi LGA',
                                    status: 'Online',
                                    tone: 'success',
                                    heartbeat: '30 sec ago',
                                }].map((agent, i) => (
                                    <tr key={i} className="border-b border-border/70 last:border-0">
                                        <td className="px-4 py-3">
                                            <div className="flex items-center gap-2">
                                                <span className="size-6 rounded-full bg-primary/10 text-primary flex items-center justify-center text-[10px] font-bold">
                                                    {agent.name.charAt(0)}
                                                </span>
                                                <span className="font-semibold">{agent.name}</span>
                                            </div>
                                        </td>
                                        <td className="px-4 py-3 text-muted">{agent.pu}</td>
                                        <td className="px-4 py-3 text-muted">{agent.ward}</td>
                                        <td className="px-4 py-3">
                                            <Badge tone={agent.tone as any} size="sm">{agent.status}</Badge>
                                        </td>
                                        <td className="px-4 py-3 text-muted text-[10px]">{agent.heartbeat}</td>
                                        <td className="px-4 py-3 text-right">
                                            <button className="text-primary text-sm hover:underline">Message</button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>

                <div className="mt-12 grid gap-6 lg:grid-cols-2">
                    <div className="rounded-2xl border border-border bg-card/50 p-6">
                        <h2 className="text-sm font-semibold text-foreground mb-4">Quick Actions (Field)</h2>
                        <div className="space-y-3">
                            {[{
                                label: 'Submit Result',
                                desc: 'Log accreditation counts and submit PU results',
                                icon: <ShieldCheck className="size-4" />,
                            }, {
                                label: 'Upload EC8A',
                                desc: 'Upload signed result sheet photo',
                                icon: <Activity className="size-4" />,
                            }, {
                                label: 'Report Incident',
                                desc: 'Report BVAS malfunction or security issue',
                                icon: <Phone className="size-4" />,
                            }].map((item, idx) => (
                                <div key={idx} className="flex items-center gap-3 p-3 rounded-xl border border-border/60 hover:bg-primary/3 transition cursor-pointer">
                                    <div className="p-2 rounded-lg bg-primary/10 text-primary">
                                        {item.icon}
                                    </div>
                                    <div>
                                        <p className="text-sm font-semibold">{item.label}</p>
                                        <p className="text-[10px] text-muted">{item.desc}</p>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className="rounded-2xl border border-border bg-card/50 p-6">
                        <h2 className="text-sm font-semibold text-foreground mb-4">Agent Status Distribution</h2>
                        <div className="h-48 flex items-end gap-2 px-2 pb-4">
                            {[
                                { name: 'Online', value: 11890, color: '#22c55e' },
                                { name: 'Offline', value: 560, color: '#ef4444' },
                                { name: 'Maintenance', value: 0, color: '#f59e0b' },
                            ].map((item, idx) => {
                                const max = 12450;
                                const height = (item.value / max) * 80;
                                return (
                                    <div
                                        key={idx}
                                        className="flex flex-col items-center gap-1 w-full"
                                        style={{ flex: 1 }}
                                    >
                                        <div
                                            className="w-full rounded-t-lg transition-all duration-500"
                                            style={{
                                                backgroundColor: item.color,
                                                height: `${Math.max(height, 2)}px`,
                                            }}
                                        />
                                        <span className="text-[10px] text-muted leading-none">{item.name}</span>
                                        <span className="text-[10px] font-mono tabular-nums text-muted">{item.value.toLocaleString()}</span>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                </div>

                <p className="mt-8 border-t border-border/70 pt-4 text-xs text-muted">
                    Agent locations are verified via GPS geofence against assigned polling units.
                    Heartbeat status updates every 30 seconds when network is available.
                </p>
            </section>
        </PublicLayout>
    );
}
