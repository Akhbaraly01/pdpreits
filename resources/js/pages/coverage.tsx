import { Head } from '@inertiajs/react';
import { PublicLayout } from '@/layouts/PublicLayout';
import { MapPin } from 'lucide-react';

type StateCoverage = {
    code: string;
    name: string;
    polling_units: number;
    reporting_units: number;
    coverage_percent: number;
    registered_voters: number;
};

type Props = {
    states: StateCoverage[];
    summary: {
        polling_units: number;
        reporting_units: number;
        coverage_percent: number;
        registered_voters: number;
    };
    demo: boolean;
};

const number = (value: number) => new Intl.NumberFormat('en-NG').format(value);

export default function Coverage({ states, summary, demo }: Props) {
    return (
        <PublicLayout>
            <Head title="Coverage" />
            <main id="main-content" className="container-page py-10">
                <div className="mx-auto max-w-5xl">
                    <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted-foreground">Field network</p>
                    <h1 className="mt-2 flex items-center gap-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                        <MapPin className="h-8 w-8 text-primary" aria-hidden="true" /> Reporting coverage
                    </h1>
                    <p className="mt-3 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                        How many polling units have sent verified or pending results per state, against the full register. Coverage is
                        independent observation only{demo ? ' and includes clearly labelled demo data in this environment' : ''}.
                    </p>

                    <div className="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
                        {[
                            { label: 'Polling units', value: number(summary.polling_units) },
                            { label: 'Reporting units', value: number(summary.reporting_units) },
                            { label: 'Coverage', value: `${summary.coverage_percent}%` },
                            { label: 'Registered voters', value: number(summary.registered_voters) },
                        ].map((item) => (
                            <div key={item.label} className="glass-card lift-3d rounded-3xl p-4">
                                <p className="text-xs text-muted-foreground">{item.label}</p>
                                <p className="mt-1 text-xl font-bold tabular-nums text-foreground">{item.value}</p>
                            </div>
                        ))}
                    </div>

                    <section className="glass-card mt-6 overflow-hidden rounded-3xl shadow-sm ring-1 ring-transparent" aria-labelledby="coverage-heading">
                        <div className="border-b border-border/60 px-5 py-4">
                            <h2 id="coverage-heading" className="text-base font-semibold text-foreground">By state ({states.length})</h2>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[760px] text-sm">
                                <thead className="bg-muted/50 text-muted-foreground">
                                    <tr>
                                        <th className="px-4 py-3 text-left">State</th>
                                        <th className="px-4 py-3 text-left">Polling units</th>
                                        <th className="px-4 py-3 text-left">Reporting</th>
                                        <th className="px-4 py-3 text-left">Coverage</th>
                                        <th className="px-4 py-3 text-left">Registered voters</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {states.map((state) => (
                                        <tr key={state.code} className="hover:bg-muted/30">
                                            <td className="px-4 py-3 font-medium text-foreground">{state.name}</td>
                                            <td className="px-4 py-3 tabular-nums text-muted-foreground">{number(state.polling_units)}</td>
                                            <td className="px-4 py-3 tabular-nums text-muted-foreground">{number(state.reporting_units)}</td>
                                            <td className="px-4 py-3">
                                                <div className="flex items-center gap-2">
                                                    <div className="h-1.5 w-24 overflow-hidden rounded-full bg-muted" role="presentation">
                                                        <div className="h-full rounded-full bg-primary" style={{ width: `${Math.min(100, state.coverage_percent)}%` }} />
                                                    </div>
                                                    <span className="tabular-nums text-xs text-muted-foreground">{state.coverage_percent}%</span>
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 tabular-nums text-muted-foreground">{number(state.registered_voters)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            </main>
        </PublicLayout>
    );
}
