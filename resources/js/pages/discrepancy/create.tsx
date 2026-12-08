import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { PublicLayout } from '@/layouts/PublicLayout';
import { AlertTriangle, ArrowLeft, Info } from 'lucide-react';
import { CascadingSelect, type GeoSelection } from '@/components/submission/CascadingSelect';

type Election = {
    id: number;
    name: string;
    slug: string;
    type_label: string;
    status: string;
    status_label: string;
    election_date: string | null;
};

type State = {
    code: string;
    name: string;
};

type Candidate = {
    id: number;
    name: string;
    party_id: number;
    party: { name: string; acronym: string; color: string | null } | null;
};

type Props = {
    elections: Election[];
    states: State[];
};

export default function DiscrepancyCreate({ elections, states }: Props) {
    const [selectedElection, setSelectedElection] = useState<Election | null>(null);
    const [candidates, setCandidates] = useState<Candidate[]>([]);
    const [geoSelection, setGeoSelection] = useState<GeoSelection | null>(null);

    const form = useForm({
        election_id: '',
        polling_unit_id: '',
        description: '',
        agent_reported_votes: {} as Record<number, number>,
        inec_reported_votes: {} as Record<number, number>,
    });

    const loadCandidates = (electionId: string, stateCode?: string) => {
        const slug = elections.find((e) => String(e.id) === electionId)?.slug;
        if (! slug) {
            setCandidates([]);
            return;
        }

        const query = stateCode ? `?state=${encodeURIComponent(stateCode)}` : '';

        fetch(`/api/elections/${encodeURIComponent(slug)}/candidates${query}`)
            .then((res) => res.json())
            .then((data: Candidate[]) => setCandidates(data))
            .catch(() => setCandidates([]));
    };

    const handleElectionChange = (e: React.ChangeEvent<HTMLSelectElement>) => {
        const id = e.target.value;
        const election = elections.find((item) => String(item.id) === id) ?? null;

        setSelectedElection(election);
        form.setData('election_id', id);
        form.setData('polling_unit_id', '');
        form.setData('agent_reported_votes', {});
        form.setData('inec_reported_votes', {});
        setGeoSelection(null);
        setCandidates([]);

        if (id) {
            loadCandidates(id);
        }
    };

    const handlePollingUnitSelect = (selection: GeoSelection) => {
        setGeoSelection(selection);
        form.setData('polling_unit_id', selection.polling_unit?.id ? String(selection.polling_unit.id) : '');
        form.setData('agent_reported_votes', {});
        form.setData('inec_reported_votes', {});

        if (form.data.election_id && selection.state?.code) {
            loadCandidates(form.data.election_id, selection.state.code);
        }
    };

    const updateVote = (field: 'agent_reported_votes' | 'inec_reported_votes', partyId: number, value: string) => {
        const votes = { ...(form.data[field] as Record<number, number>) };
        if (value === '') {
            delete votes[partyId];
        } else {
            votes[partyId] = parseInt(value, 10) || 0;
        }
        form.setData(field, votes);
    };

    const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        form.post('/discrepancies', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setSelectedElection(null);
                setCandidates([]);
                setGeoSelection(null);
            },
        });
    };

    const hasErrors = Object.keys(form.errors).length > 0;
    const canSubmit =
        !! form.data.election_id &&
        !! form.data.polling_unit_id &&
        form.data.description.trim().length >= 10 &&
        ! form.processing;

    return (
        <PublicLayout>
            <Head title="Report a Discrepancy" />

            <div className="mb-6">
                <a
                    href="/discrepancies"
                    className="inline-flex items-center gap-2 text-sm font-medium text-muted hover:text-foreground"
                >
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    Back to discrepancy reports
                </a>
                <h1 className="mt-4 text-3xl font-semibold tracking-tight sm:text-4xl">
                    Report a Discrepancy
                </h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted">
                    Record a difference between what was observed at a polling unit and the result
                    published for that unit. Reports are reviewed before any outcome is recorded.
                </p>
            </div>

            {hasErrors && (
                <div className="mb-6 rounded-2xl border border-danger/30 bg-danger/10 px-4 py-3">
                    <p className="text-sm font-semibold text-danger">
                        This report could not be submitted yet. Please correct the following:
                    </p>
                    <ul className="mt-2 list-disc space-y-1 pl-5 text-sm text-danger">
                        {Object.entries(form.errors).map(([field, message]) => (
                            <li key={field}>{message}</li>
                        ))}
                    </ul>
                </div>
            )}

            <form onSubmit={handleSubmit} className="space-y-6" noValidate>
                <div className="glass rounded-3xl p-6">
                    <h2 className="mb-4 text-lg font-semibold">1. Select Election</h2>
                    <select
                        value={form.data.election_id}
                        onChange={handleElectionChange}
                        className="w-full max-w-md rounded-2xl border border-border bg-card px-4 py-3 text-sm text-foreground outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/25"
                    >
                        <option value="">Choose an election</option>
                        {elections.map((election) => (
                            <option key={election.id} value={election.id}>
                                {election.name} ({election.type_label} — {election.status_label})
                            </option>
                        ))}
                    </select>
                    {selectedElection && (
                        <div className="mt-3 flex items-start gap-3 rounded-xl border border-primary/20 bg-primary/5 px-4 py-3">
                            <Info className="mt-0.5 size-4 text-primary" aria-hidden="true" />
                            <div>
                                <p className="text-sm font-semibold">{selectedElection.name}</p>
                                <p className="text-xs text-muted">
                                    {selectedElection.type_label} • {selectedElection.status_label} •{' '}
                                    {selectedElection.election_date ?? 'Date to be confirmed'}
                                </p>
                            </div>
                        </div>
                    )}
                </div>

                {form.data.election_id && (
                    <>
                        <div className="glass rounded-3xl p-6">
                            <h2 className="mb-4 text-lg font-semibold">2. Select Polling Unit</h2>
                            <p className="mb-3 text-sm text-muted">
                                Choose the state, LGA, ward and polling unit the report concerns.
                            </p>
                            <CascadingSelect states={states} onSelect={handlePollingUnitSelect} />
                            {geoSelection?.polling_unit && (
                                <p className="mt-3 rounded-xl border border-primary/20 bg-primary/5 px-4 py-3 text-sm text-muted">
                                    Selected:{' '}
                                    <span className="font-medium text-foreground">
                                        {geoSelection.polling_unit.name}
                                    </span>{' '}
                                    ({geoSelection.polling_unit.code}) — {geoSelection.ward?.name} ward,{' '}
                                    {geoSelection.lga?.name} LGA, {geoSelection.state?.name} State
                                </p>
                            )}
                        </div>

                        <div className="glass rounded-3xl p-6">
                            <h2 className="mb-4 text-lg font-semibold">3. Describe the Discrepancy</h2>
                            <textarea
                                value={form.data.description}
                                onChange={(e) => form.setData('description', e.target.value)}
                                rows={5}
                                placeholder="Explain what was observed at the polling unit and how it differs from the published result."
                                className="w-full rounded-2xl border border-border bg-card px-4 py-3 text-sm text-foreground outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/25"
                            />
                            {form.errors.description && (
                                <p className="mt-2 text-sm text-danger">{form.errors.description}</p>
                            )}
                        </div>

                        <div className="glass rounded-3xl p-6">
                            <h2 className="mb-2 text-lg font-semibold">4. Candidate Figures (optional)</h2>
                            <p className="mb-4 text-sm text-muted">
                                If you have both sets of figures for this polling unit, enter them per
                                candidate so reviewers can compare them directly.
                            </p>

                            {candidates.length === 0 ? (
                                <p className="rounded-xl border border-border bg-card px-4 py-3 text-sm text-muted">
                                    Select a polling unit above to load the candidates on that ballot.
                                </p>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left text-sm">
                                        <thead>
                                            <tr className="border-b border-border">
                                                <th className="px-3 py-2 font-medium text-muted">Candidate</th>
                                                <th className="px-3 py-2 font-medium text-muted">Agent figure</th>
                                                <th className="px-3 py-2 font-medium text-muted">Published figure</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border/50">
                                            {candidates.map((candidate) => (
                                                <tr key={candidate.id}>
                                                    <td className="px-3 py-2">
                                                        <div className="flex items-center gap-2">
                                                            <span
                                                                aria-hidden="true"
                                                                className="inline-block size-2.5 rounded-full"
                                                                style={{
                                                                    backgroundColor:
                                                                        candidate.party?.color ?? '#94a3b8',
                                                                }}
                                                            />
                                                            <span className="font-medium">{candidate.name}</span>
                                                            {candidate.party && (
                                                                <span className="text-xs text-muted">
                                                                    {candidate.party.acronym}
                                                                </span>
                                                            )}
                                                        </div>
                                                    </td>
                                                    <td className="px-3 py-2">
                                                        <Input
                                                            type="number"
                                                            min={0}
                                                            value={form.data.agent_reported_votes[candidate.party_id] ?? ''}
                                                            onChange={(e) =>
                                                                updateVote('agent_reported_votes', candidate.party_id, e.target.value)
                                                            }
                                                            placeholder="—"
                                                            className="w-28"
                                                        />
                                                    </td>
                                                    <td className="px-3 py-2">
                                                        <Input
                                                            type="number"
                                                            min={0}
                                                            value={form.data.inec_reported_votes[candidate.party_id] ?? ''}
                                                            onChange={(e) =>
                                                                updateVote('inec_reported_votes', candidate.party_id, e.target.value)
                                                            }
                                                            placeholder="—"
                                                            className="w-28"
                                                        />
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>

                        <div className="mb-8 flex items-start gap-3 rounded-3xl border border-primary/10 bg-primary/5 p-4">
                            <AlertTriangle className="mt-0.5 size-5 text-warning" aria-hidden="true" />
                            <div>
                                <h3 className="text-sm font-semibold text-warning">Before you submit</h3>
                                <p className="mt-1 text-xs text-muted">
                                    A discrepancy report does not change any published result. It enters a
                                    review queue, and reviewers may request more evidence before resolving
                                    it.
                                </p>
                            </div>
                        </div>

                        <Button type="submit" disabled={! canSubmit} className="w-full md:w-auto">
                            Submit Discrepancy Report
                        </Button>
                    </>
                )}
            </form>
        </PublicLayout>
    );
}
