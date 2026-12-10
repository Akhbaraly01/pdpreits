import { Head, Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/Badge';
import { PublicLayout } from '@/layouts/PublicLayout';
import { UnitHeadCard, type UnitHeadContact } from '@/components/site/UnitHeadCard';
import { ArrowRight } from 'lucide-react';

type ElectionResult = {
    slug: string;
    name: string;
    type_label: string;
    status: string;
    status_label: string;
    results: {
        party: { name: string; acronym: string; color: string | null } | null;
        votes: number;
        units: number;
    }[];
};

type PollingUnit = {
    code: string;
    name: string;
    registered_voters: number;
    status: string;
};

type Ward = {
    code: string;
    name: string;
    lga: { name: string; code: string } | null;
    state: { name: string; code: string } | null;
    registered_voters: number;
    polling_unit_count: number;
};

type Props = {
    ward: Ward;
    polling_units: PollingUnit[];
    elections: ElectionResult[];
    head: UnitHeadContact | null;
};

const statusTone: Record<string, 'primary' | 'success' | 'warning' | 'neutral'> = {
    upcoming: 'primary',
    live: 'success',
    collation: 'warning',
    declared: 'success',
    archived: 'neutral',
};

const numberFormatter = new Intl.NumberFormat('en-NG');

export default function WardShow({ ward, polling_units, elections, head }: Props) {
    return (
        <PublicLayout>
            <Head title={`${ward.name} Ward — Election Results`} />

            <div className="mb-6">
                <UnitHeadCard head={head} level="Ward" />
            </div>

            <div className="mb-6 flex items-start gap-3">
                <div className="mt-0.5">
                    <Link
                        href={`/lgas/${ward.lga?.code}`}
                        className="text-sm text-muted hover:underline"
                    >
                        {ward.lga?.name} LGA
                    </Link>
                </div>
                <span className="mt-0.5 text-xs text-muted">/</span>
                <h1 className="mt-0 text-xl font-semibold tracking-tight">{ward.name} Ward</h1>
            </div>

            <div className="grid gap-4 md:grid-cols-4 mb-8">
                <div className="glass rounded-3xl p-5">
                    <p className="text-sm font-medium text-muted">Polling Units</p>
                    <p className="mt-1 text-3xl font-semibold tabular-nums">{ward.polling_unit_count}</p>
                </div>
                <div className="glass rounded-3xl p-5">
                    <p className="text-sm font-medium text-muted">Registered Voters</p>
                    <p className="mt-1 text-3xl font-semibold tabular-nums">
                        {numberFormatter.format(ward.registered_voters)}
                    </p>
                </div>
                <div className="glass rounded-3xl p-5">
                    <p className="text-sm font-medium text-muted">LGA</p>
                    <p className="mt-1 text-3xl font-semibold">{ward.lga?.name}</p>
                </div>
                <div className="glass rounded-3xl p-5">
                    <p className="text-sm font-medium text-muted">State</p>
                    <p className="mt-1 text-3xl font-semibold">{ward.state?.name}</p>
                </div>
            </div>

            <section className="mb-8">
                <h2 className="text-xl font-semibold tracking-tight mb-4">Election Results</h2>
                <div className="overflow-x-auto rounded-3xl border border-border bg-card">
                    <table className="w-full min-w-[720px] text-left text-sm">
                        <thead className="bg-foreground/[0.02]">
                            <tr>
                                <th className="px-5 py-3 font-medium text-muted">Election</th>
                                <th className="px-5 py-3 font-medium text-muted">Status</th>
                                <th className="px-5 py-3 font-medium text-muted">Leading Party</th>
                                <th className="px-5 py-3 font-medium text-muted text-right">Votes</th>
                                <th className="px-5 py-3 font-medium text-muted text-right">Units</th>
                                <th className="px-5 py-3 font-medium text-muted">View</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border/50">
                            {elections.map((election) => {
                                const top = election.results[0];
                                return (
                                    <tr key={election.slug} className="hover:bg-foreground/[0.025]">
                                        <td className="px-5 py-3">
                                            <div className="font-medium">{election.name}</div>
                                            <div className="text-xs text-muted">{election.type_label}</div>
                                        </td>
                                        <td className="px-5 py-3">
                                            <Badge tone={statusTone[election.status] ?? 'neutral'}>
                                                {election.status_label}
                                            </Badge>
                                        </td>
                                        <td className="px-5 py-3">
                                            {top?.party ? (
                                                <div className="flex items-center gap-2">
                                                    <span
                                                        className="inline-block w-3 h-3 rounded-full"
                                                        style={{ backgroundColor: top.party.color ?? '#94a3b8' }}
                                                    />
                                                    {top.party.acronym}
                                                </div>
                                            ) : (
                                                <span className="text-muted">—</span>
                                            )}
                                        </td>
                                        <td className="px-5 py-3 text-right tabular-nums">
                                            {top ? numberFormatter.format(top.votes) : '—'}
                                        </td>
                                        <td className="px-5 py-3 text-right tabular-nums">
                                            {top?.units ?? '—'}
                                        </td>
                                        <td className="px-5 py-3">
                                            <Link
                                                href={`/elections/${election.slug}`}
                                                className="text-primary hover:underline text-sm"
                                            >
                                                View results <ArrowRight className="ml-1 size-3.5" />
                                            </Link>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            </section>

            <section>
                <h2 className="text-xl font-semibold tracking-tight mb-4">Polling Units</h2>
                <div className="overflow-x-auto rounded-3xl border border-border bg-card">
                    <table className="w-full min-w-[720px] text-left text-sm">
                        <thead className="bg-foreground/[0.02]">
                            <tr>
                                <th className="px-5 py-3 font-medium text-muted">Polling Unit</th>
                                <th className="px-5 py-3 font-medium text-muted text-right">Code</th>
                                <th className="px-5 py-3 font-medium text-muted text-right">Voters</th>
                                <th className="px-5 py-3 font-medium text-muted">Status</th>
                                <th className="px-5 py-3 font-medium text-muted">View</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border/50">
                            {polling_units.map((pu) => (
                                <tr key={pu.code} className="hover:bg-foreground/[0.025]">
                                    <td className="px-5 py-3 font-medium">{pu.name}</td>
                                    <td className="px-5 py-3 text-right tabular-nums font-mono text-xs">
                                        {pu.code}
                                    </td>
                                    <td className="px-5 py-3 text-right tabular-nums">
                                        {numberFormatter.format(pu.registered_voters)}
                                    </td>
                                    <td className="px-5 py-3">
                                        <Badge tone="neutral">{pu.status}</Badge>
                                    </td>
                                    <td className="px-5 py-3">
                                        <Link
                                            href={`/polling-units/${pu.code}`}
                                            className="text-primary hover:underline text-sm"
                                        >
                                            View results <ArrowRight className="ml-1 size-3.5" />
                                        </Link>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {polling_units.length === 0 && (
                    <p className="mt-4 text-sm text-muted">No polling units found for this ward.</p>
                )}
            </section>
        </PublicLayout>
    );
}
