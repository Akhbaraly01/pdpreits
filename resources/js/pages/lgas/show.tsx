import { Head, Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { PublicLayout } from '@/layouts/PublicLayout';
import { UnitHeadCard, type UnitHeadContact } from '@/components/site/UnitHeadCard';
import { ArrowRight, MapPin, Users, Building2 } from 'lucide-react';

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

type Ward = {
    code: string;
    name: string;
    polling_unit_count: number;
    registered_voters: number;
};

type Lga = {
    code: string;
    name: string;
    state: { name: string; code: string } | null;
    registered_voters: number;
    ward_count: number;
    polling_unit_count: number;
};

type Props = {
    lga: Lga;
    wards: Ward[];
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

export default function LgaShow({ lga, wards, elections, head }: Props) {
    return (
        <PublicLayout>
            <Head title={`${lga.name} LGA — Election Results`} />

            <div className="mb-6">
                <UnitHeadCard head={head} level="LGA" />
            </div>

            <div className="mb-6 flex items-start gap-3">
                <div className="mt-0.5">
                    <Link
                        href={`/states/${lga.state?.code}`}
                        className="text-sm text-muted hover:underline"
                    >
                        {lga.state?.name} State
                    </Link>
                </div>
                <span className="mt-0.5 text-xs text-muted">/</span>
                <h1 className="mt-0 text-xl font-semibold tracking-tight">{lga.name} LGA</h1>
            </div>

            <div className="grid gap-4 md:grid-cols-4 mb-8">
                <div className="glass rounded-3xl p-5">
                    <p className="text-sm font-medium text-muted">Wards</p>
                    <p className="mt-1 text-3xl font-semibold tabular-nums">{lga.ward_count}</p>
                </div>
                <div className="glass rounded-3xl p-5">
                    <p className="text-sm font-medium text-muted">Polling Units</p>
                    <p className="mt-1 text-3xl font-semibold tabular-nums">{lga.polling_unit_count}</p>
                </div>
                <div className="glass rounded-3xl p-5">
                    <p className="text-sm font-medium text-muted">Registered Voters</p>
                    <p className="mt-1 text-3xl font-semibold tabular-nums">
                        {numberFormatter.format(lga.registered_voters)}
                    </p>
                </div>
                <div className="glass rounded-3xl p-5">
                    <p className="text-sm font-medium text-muted">State</p>
                    <p className="mt-1 text-3xl font-semibold">{lga.state?.name}</p>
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
                <h2 className="text-xl font-semibold tracking-tight mb-4">Wards</h2>
                <div className="overflow-x-auto rounded-3xl border border-border bg-card">
                    <table className="w-full min-w-[720px] text-left text-sm">
                        <thead className="bg-foreground/[0.02]">
                            <tr>
                                <th className="px-5 py-3 font-medium text-muted">Ward</th>
                                <th className="px-5 py-3 font-medium text-muted text-right">Polling Units</th>
                                <th className="px-5 py-3 font-medium text-muted text-right">Voters</th>
                                <th className="px-5 py-3 font-medium text-muted">View</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border/50">
                            {wards.map((ward) => (
                                <tr key={ward.code} className="hover:bg-foreground/[0.025]">
                                    <td className="px-5 py-3 font-medium">{ward.name}</td>
                                    <td className="px-5 py-3 text-right tabular-nums">{ward.polling_unit_count}</td>
                                    <td className="px-5 py-3 text-right tabular-nums">
                                        {numberFormatter.format(ward.registered_voters)}
                                    </td>
                                    <td className="px-5 py-3">
                                        <Link
                                            href={`/wards/${ward.code}`}
                                            className="text-primary hover:underline text-sm"
                                        >
                                            View polling units <ArrowRight className="ml-1 size-3.5" />
                                        </Link>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {wards.length === 0 && (
                    <p className="mt-4 text-sm text-muted">No wards found for this LGA.</p>
                )}
            </section>
        </PublicLayout>
    );
}
