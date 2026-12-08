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
    total_votes: number;
    results: {
        party: { name: string; acronym: string; color: string | null } | null;
        votes: number;
        verification_status: string;
        verification_label: string;
    }[];
};

type PollingUnit = {
    code: string;
    name: string;
    registered_voters: number;
    status: string;
    ward: { name: string; code: string } | null;
    lga: { name: string; code: string } | null;
    state: { name: string; code: string } | null;
};

type Props = {
    polling_unit: PollingUnit;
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

const verificationTone: Record<string, 'success' | 'warning' | 'danger' | 'neutral'> = {
    verified: 'success',
    pending: 'warning',
    flagged: 'warning',
    rejected: 'danger',
};

const numberFormatter = new Intl.NumberFormat('en-NG');

export default function PollingUnitShow({ polling_unit, elections, head }: Props) {
    return (
        <PublicLayout>
            <Head title={`${polling_unit.name} — Polling Unit Results`} />

            <div className="mb-6">
                <UnitHeadCard head={head} level="Polling unit" />
            </div>

            <div className="mb-6 flex items-start gap-3">
                <div className="mt-0.5">
                    <Link
href={`/wards/${polling_unit.ward?.code}`}
                        className="text-sm text-muted hover:underline"
                    >
                        {polling_unit.ward?.name} Ward
                    </Link>
                </div>
                <span className="mt-0.5 text-xs text-muted">/</span>
                <h1 className="mt-0 text-xl font-semibold tracking-tight">{polling_unit.name}</h1>
            </div>

            <div className="grid gap-4 md:grid-cols-4 mb-8">
                <div className="glass rounded-3xl p-5">
                    <p className="text-sm font-medium text-muted">Code</p>
                    <p className="mt-1 text-3xl font-semibold tabular-nums font-mono text-xs">
                        {polling_unit.code}
                    </p>
                </div>
                <div className="glass rounded-3xl p-5">
                    <p className="text-sm font-medium text-muted">Registered Voters</p>
                    <p className="mt-1 text-3xl font-semibold tabular-nums">
                        {numberFormatter.format(polling_unit.registered_voters)}
                    </p>
                </div>
                <div className="glass rounded-3xl p-5">
                    <p className="text-sm font-medium text-muted">Ward</p>
                    <p className="mt-1 text-3xl font-semibold">{polling_unit.ward?.name}</p>
                </div>
                <div className="glass rounded-3xl p-5">
                    <p className="text-sm font-medium text-muted">LGA</p>
                    <p className="mt-1 text-3xl font-semibold">{polling_unit.lga?.name}</p>
                </div>
            </div>

            <div className="glass rounded-3xl p-5 mb-8">
                <h2 className="text-lg font-semibold mb-4">Location</h2>
                <p className="text-sm text-muted">
                    Polling Unit <strong>{polling_unit.name}</strong> in{' '}
                    {polling_unit.ward?.name} Ward, {polling_unit.lga?.name} LGA,
                    {polling_unit.state?.name} State.
                </p>
            </div>

            <section>
                <h2 className="text-xl font-semibold tracking-tight mb-4">Election Results by Polling Unit</h2>
                {elections.length === 0 ? (
                    <p className="text-sm text-muted">No election results available for this polling unit.</p>
                ) : (
                    <div className="space-y-3">
                        {elections.map((election) => (
                            <div key={election.slug} className="overflow-hidden rounded-3xl border border-border bg-card">
                                <div className="px-5 py-3 bg-foreground/[0.02] border-b border-border/50">
                                    <div className="flex items-center justify-between">
                                        <div>
                                            <div className="font-medium">{election.name}</div>
                                            <div className="text-xs text-muted">
                                                {election.type_label} • {election.status_label}
                                            </div>
                                        </div>
                                        <div className="text-right">
                                            <div className="font-semibold tabular-nums">
                                                {numberFormatter.format(election.total_votes)}
                                            </div>
                                            <div className="text-xs text-muted">Total Votes</div>
                                        </div>
                                    </div>
                                </div>
                                <div className="divide-y divide-border/50">
                                    {election.results.map((result) => (
                                        <div key={`${election.slug}-${result.party?.acronym}`} className="px-5 py-3 flex items-center justify-between">
                                            <div className="flex items-center gap-3">
                                                {result.party && result.party.color ? (
                                                    <span
                                                        className="inline-block w-3 h-3 rounded-full"
                                                        style={{ backgroundColor: result.party.color }}
                                                    />
                                                ) : (
                                                    <span className="inline-block w-3 h-3 rounded-full bg-border" />
                                                )}
                                                <div>
                                                    <div className="font-medium text-sm">
                                                        {result.party?.acronym ?? '—'}
                                                    </div>
                                                    <div className="text-xs text-muted">
                                                        {result.party?.name ?? '—'}
                                                    </div>
                                                </div>
                                            </div>
                                            <div className="flex items-center gap-4 text-right">
                                                <div className="tabular-nums font-semibold">
                                                    {numberFormatter.format(result.votes)}
                                                </div>
                                                <Badge tone={verificationTone[result.verification_status] ?? 'neutral'}>
                                                    {result.verification_label}
                                                </Badge>
                                            </div>
                                        </div>
                                    ))}
                                    {election.results.length === 0 && (
                                        <div className="px-5 py-4 text-center text-sm text-muted">
                                            No results recorded for this polling unit.
                                        </div>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </section>

            <div className="mt-8">
                <Link
                    href={`/wards/${polling_unit.ward?.code}`}
                    className="text-sm text-primary hover:underline flex items-center gap-1"
                >
                    <ArrowRight className="size-4 rotate-180" /> Back to {polling_unit.ward?.name} Ward
                </Link>
            </div>
        </PublicLayout>
    );
}
