import { Head, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import SearchSelect from '@/components/ui/SearchSelect';
import { PublicLayout } from '@/layouts/PublicLayout';
import { Plus, AlertTriangle, Info, FileText } from 'lucide-react';
import {
    CascadingSelect,
    type GeoSelection,
} from '@/components/submission/CascadingSelect';
import { numberToWords } from '@/lib/number-to-words';

type Election = {
    slug: string;
    name: string;
    type_label: string;
    status: string;
    status_label: string;
    election_date: string | null;
    candidate_count: number;
    state_code: string | null;
    state_name: string | null;
};

type State = {
    code: string;
    name: string;
};

type Candidate = {
    id: number;
    name: string;
    party_id: number;
    party: { name: string; acronym: string; color: string | null };
    declared_votes: number | null;
};

type Props = {
    elections: Election[];
    states: State[];
    assignment?: Assignment;
};

type Assignment = {
    level: string | null;
    locked: boolean;
    state_name?: string | null;
    state_code?: string | null;
    lga_name?: string | null;
    ward_name?: string | null;
    polling_unit_id?: number | null;
    polling_unit_name?: string | null;
    polling_unit_code?: string | null;
    registered_voters?: number | null;
};

const statusTone: Record<string, 'primary' | 'success' | 'warning' | 'neutral'> = {
    upcoming: 'primary',
    live: 'success',
    collation: 'warning',
    declared: 'success',
    archived: 'neutral',
};

export default function SubmissionCreate({ elections, states, assignment }: Props) {
    const lockedPollingUnit = assignment?.locked && assignment.polling_unit_code ? assignment : null;
    const [selectedElection, setSelectedElection] = useState<Election | null>(null);
    const [candidates, setCandidates] = useState<Candidate[]>([]);
    const [candidatesLoading, setCandidatesLoading] = useState(false);
    const candidateRequest = useRef(0);
    const [geoSelection, setGeoSelection] = useState<GeoSelection | null>(null);
    const fileInputRef = useRef<HTMLInputElement>(null);

    const form = useForm({
        election_slug: '',
        polling_unit_code: '',
        registered_voters: '',
        accredited_voters: '',
        ballot_papers_issued: '',
        unused_ballot_papers: '',
        spoiled_ballot_papers: '',
        rejected_votes: '',
        total_valid_votes: '',
        candidate_votes: {} as Record<number, number>,
        agent_name: '',
        agent_phone: '',
        presiding_officer_name: '',
        presiding_officer_phone: '',
        result_announced_at: '',
        device_id: '',
        notes: '',
        evidence_files: [] as File[],
    });

    const loadCandidates = (slug: string, stateCode?: string) => {
        const query = stateCode ? `?state=${encodeURIComponent(stateCode)}` : '';
        const requestId = ++candidateRequest.current;

        setCandidatesLoading(true);

        fetch(`/api/elections/${encodeURIComponent(slug)}/candidates${query}`)
            .then((res) => {
                if (! res.ok) throw new Error('Failed to load candidates.');
                return res.json();
            })
            .then((data: Candidate[]) => {
                if (requestId === candidateRequest.current) setCandidates(data);
            })
            .catch(() => {
                if (requestId === candidateRequest.current) setCandidates([]);
            })
            .finally(() => {
                if (requestId === candidateRequest.current) setCandidatesLoading(false);
            });
    };

    const resetBallotState = () => {
        form.setData((data) => ({
            ...data,
            candidate_votes: {},
            total_valid_votes: '',
            registered_voters: '',
            accredited_voters: '',
            ballot_papers_issued: '',
            unused_ballot_papers: '',
            spoiled_ballot_papers: '',
            rejected_votes: '',
            presiding_officer_name: '',
            result_announced_at: '',
        }));
    };

    const handleElectionChange = (slug: string) => {
        const election = elections.find((e) => e.slug === slug);
        if (! election) return;

        setSelectedElection(election);
        form.setData('election_slug', slug);
        form.setData('polling_unit_code', lockedPollingUnit?.polling_unit_code ?? '');
        setCandidates([]);
        resetBallotState();
        setGeoSelection(null);

        if (lockedPollingUnit) {
            form.setData(
                'registered_voters',
                lockedPollingUnit.registered_voters ? String(lockedPollingUnit.registered_voters) : '',
            );
        }

        loadCandidates(slug, lockedPollingUnit?.state_code ?? undefined);
    };

    useEffect(() => {
        if (! lockedPollingUnit) return;

        form.setData((data) => ({
            ...data,
            polling_unit_code: lockedPollingUnit.polling_unit_code ?? '',
            registered_voters:
                data.registered_voters === '' && lockedPollingUnit.registered_voters
                    ? String(lockedPollingUnit.registered_voters)
                    : data.registered_voters,
        }));
        // The assignment is fixed for the session; only its identity matters here.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [lockedPollingUnit?.polling_unit_code]);

    const handlePollingUnitSelect = (selection: GeoSelection | null) => {
        setGeoSelection(selection);
        form.setData('polling_unit_code', selection?.polling_unit?.code ?? '');
        resetBallotState();

        const registeredVoters = Number(selection?.polling_unit?.registered_voters);
        form.setData(
            'registered_voters',
            Number.isFinite(registeredVoters) && registeredVoters > 0
                ? String(registeredVoters)
                : '',
        );

        if (form.data.election_slug && selection?.polling_unit && selection.state?.code) {
            loadCandidates(form.data.election_slug, selection.state.code);
        } else {
            setCandidates([]);
            setCandidatesLoading(false);
        }
    };

    const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        form.post('/submission', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setSelectedElection(null);
                setCandidates([]);
                setCandidatesLoading(false);
                setGeoSelection(null);
                if (fileInputRef.current) {
                    fileInputRef.current.value = '';
                }
            },
        });
    };

    const updateVote = (partyId: number, value: string) => {
        const votes = { ...form.data.candidate_votes };
        if (value === '') {
            delete votes[partyId];
        } else {
            votes[partyId] = parseInt(value, 10) || 0;
        }
        form.setData('candidate_votes', votes);

        const total = Object.values(votes).reduce((sum, vote) => sum + vote, 0);
        form.setData('total_valid_votes', String(total));
    };

    const candidateVotes = form.data.candidate_votes;
    const totalVotes = Object.values(candidateVotes).reduce((sum, vote) => sum + vote, 0);
    const rejectedVotes = parseInt(form.data.rejected_votes, 10) || 0;
    const spoiledBallotPapers = parseInt(form.data.spoiled_ballot_papers, 10) || 0;
    const totalCast = totalVotes + rejectedVotes;
    const totalUsedBallotPapers = totalCast + spoiledBallotPapers;
    const registeredVoters = parseInt(form.data.registered_voters, 10) || 0;
    const accreditedVoters = parseInt(form.data.accredited_voters, 10) || 0;
    const ballotPapersIssued = parseInt(form.data.ballot_papers_issued, 10) || 0;
    const unusedBallotPapers = parseInt(form.data.unused_ballot_papers, 10) || 0;
    const missingVotes = candidates.some((c) => candidateVotes[c.party_id] === undefined);
    const hasErrors = Object.keys(form.errors).length > 0;

    const accountingEntered =
        form.data.registered_voters !== '' &&
        form.data.accredited_voters !== '' &&
        form.data.ballot_papers_issued !== '' &&
        form.data.unused_ballot_papers !== '' &&
        form.data.spoiled_ballot_papers !== '' &&
        form.data.rejected_votes !== '';

    const accountingBalanced =
        accountingEntered && ballotPapersIssued === unusedBallotPapers + totalUsedBallotPapers;
    const registeredCoversAccredited =
        ! accountingEntered || registeredVoters >= accreditedVoters;
    const castWithinAccredited = ! accountingEntered || totalCast <= accreditedVoters;

    const canSubmit =
        !! form.data.election_slug &&
        !! form.data.polling_unit_code &&
        candidates.length > 0 &&
        ! missingVotes &&
        accountingEntered &&
        accountingBalanced &&
        registeredCoversAccredited &&
        castWithinAccredited &&
        form.data.presiding_officer_name.trim() !== '' &&
        form.data.evidence_files.length > 0;

    return (
        <PublicLayout>
            <Head title="Submit Polling Unit Result" />

            <form onSubmit={handleSubmit} noValidate>
                <div className="mb-6">
                    <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted">
                        Polling Unit Result Submission
                    </p>
                    <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                        Submit Result
                    </h1>
                    <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted">
                        Record the polling-unit result statement, ballot accounting, candidate votes,
                        polling agents, and signed Presiding Officer form for verification.
                    </p>
                </div>

                {hasErrors && (
                    <div className="mb-6 rounded-2xl border border-danger/30 bg-danger/10 px-4 py-3">
                        <p className="text-sm font-semibold text-danger">
                            This submission could not be recorded yet. Please correct the following:
                        </p>
                        <ul className="mt-2 list-disc space-y-1 pl-5 text-sm text-danger">
                            {Object.entries(form.errors).map(([field, message]) => (
                                <li key={field}>{message}</li>
                            ))}
                        </ul>
                    </div>
                )}

                <div className="glass rounded-3xl p-6 mb-8">
                    <h2 className="text-lg font-semibold mb-4">1. Select Election</h2>
                    <SearchSelect
                        className="max-w-md"
                        value={form.data.election_slug || null}
                        onChange={(value) => handleElectionChange(value ?? '')}
                        options={elections.map((e) => ({
                            value: e.slug,
                            label: `${e.name} (${e.type_label} - ${e.status_label})`,
                            keywords: e.state_name ?? undefined,
                        }))}
                        placeholder="Choose an election"
                        searchPlaceholder="Search elections by name or type…"
                    />
                    {selectedElection && (
                        <div className="mt-3 rounded-xl border border-primary/20 bg-primary/5 px-4 py-3">
                            <div className="flex items-start gap-3">
                                <Info className="mt-0.5 size-4 text-primary" aria-hidden="true" />
                                <div>
                                    <p className="text-sm font-semibold">{selectedElection.name}</p>
                                    <p className="text-xs text-muted">
                                        {selectedElection.type_label} | {selectedElection.status_label} |{' '}
                                        {selectedElection.election_date}
                                    </p>
                                    <p className="mt-1 text-sm text-muted">
                                        {selectedElection.candidate_count} candidate(s) registered
                                    </p>
                                </div>
                            </div>
                        </div>
                    )}
                </div>

                {selectedElection && (
                    <>
                        <div className="glass rounded-3xl p-6 mb-8">
                            <h2 className="text-lg font-semibold mb-4">2. Select Polling Unit</h2>
                            {lockedPollingUnit ? (
                                <div className="rounded-2xl border border-primary/20 bg-primary/5 px-4 py-4">
                                    <p className="text-xs font-semibold uppercase tracking-wider text-primary">
                                        Assigned jurisdiction
                                    </p>
                                    <p className="mt-1 text-sm font-medium text-foreground">
                                        {lockedPollingUnit.polling_unit_name} ({lockedPollingUnit.polling_unit_code})
                                    </p>
                                    <p className="mt-1 text-sm text-muted">
                                        {[lockedPollingUnit.ward_name, lockedPollingUnit.lga_name, lockedPollingUnit.state_name]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                    <p className="mt-2 text-xs text-muted">
                                        Your polling unit is set by the administrator and cannot be changed here.
                                    </p>
                                </div>
                            ) : (
                                <>
                                    <p className="text-sm text-muted mb-3">
                                        Select the state, LGA, ward, and polling unit where votes were counted.
                                    </p>
                                    <CascadingSelect
                                        key={selectedElection.slug}
                                        states={states}
                                        lockedStateCode={assignment?.state_code ?? selectedElection.state_code}
                                        onSelect={handlePollingUnitSelect}
                                    />
                                    {geoSelection?.polling_unit && (
                                        <p className="mt-3 rounded-xl border border-primary/20 bg-primary/5 px-4 py-3 text-sm text-muted">
                                            Selected:{' '}
                                            <span className="font-medium text-foreground">
                                                {geoSelection.polling_unit.name}
                                            </span>{' '}
                                            ({geoSelection.polling_unit.code}) | {geoSelection.ward?.name} ward,{' '}
                                            {geoSelection.lga?.name} LGA, {geoSelection.state?.name} State
                                        </p>
                                    )}
                                </>
                            )}
                        </div>

                        <div className="glass rounded-3xl p-6 mb-8">
                            <h2 className="text-lg font-semibold mb-4">
                                3. Voter &amp; Ballot Accounting
                            </h2>
                            <p className="text-sm text-muted mb-4">
                                Enter the voter register, accreditation, and ballot paper figures exactly
                                as recorded on the Presiding Officer statement.
                            </p>

                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                <div>
                                    <label className="block text-sm font-medium text-muted mb-1">
                                        Registered Voters
                                    </label>
                                    <Input
                                        type="number"
                                        min="0"
                                        value={form.data.registered_voters}
                                        onChange={(e) =>
                                            form.setData('registered_voters', e.target.value)
                                        }
                                        placeholder="Number on the register"
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-muted mb-1">
                                        Accredited Voters
                                    </label>
                                    <Input
                                        type="number"
                                        min="0"
                                        value={form.data.accredited_voters}
                                        onChange={(e) =>
                                            form.setData('accredited_voters', e.target.value)
                                        }
                                        placeholder="Accredited voters"
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-muted mb-1">
                                        Ballot Papers Issued
                                    </label>
                                    <Input
                                        type="number"
                                        min="0"
                                        value={form.data.ballot_papers_issued}
                                        onChange={(e) =>
                                            form.setData('ballot_papers_issued', e.target.value)
                                        }
                                        placeholder="Ballot papers issued"
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-muted mb-1">
                                        Unused Ballot Papers
                                    </label>
                                    <Input
                                        type="number"
                                        min="0"
                                        value={form.data.unused_ballot_papers}
                                        onChange={(e) =>
                                            form.setData('unused_ballot_papers', e.target.value)
                                        }
                                        placeholder="Unused ballot papers"
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-muted mb-1">
                                        Spoiled Ballot Papers
                                    </label>
                                    <Input
                                        type="number"
                                        min="0"
                                        value={form.data.spoiled_ballot_papers}
                                        onChange={(e) =>
                                            form.setData('spoiled_ballot_papers', e.target.value)
                                        }
                                        placeholder="Spoiled ballot papers"
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-muted mb-1">
                                        Rejected Ballots
                                    </label>
                                    <Input
                                        type="number"
                                        min="0"
                                        value={form.data.rejected_votes}
                                        onChange={(e) =>
                                            form.setData('rejected_votes', e.target.value)
                                        }
                                        placeholder="Rejected ballots"
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <p className="block text-sm font-medium text-muted mb-1">
                                        Total Used Ballot Papers
                                    </p>
                                    <p className="rounded-2xl border border-border bg-card px-4 py-3 text-sm font-semibold tabular-nums">
                                        {totalUsedBallotPapers}
                                    </p>
                                </div>
                                <div>
                                    <p className="block text-sm font-medium text-muted mb-1">
                                        Total Valid Votes
                                    </p>
                                    <p className="rounded-2xl border border-border bg-card px-4 py-3 text-sm font-semibold tabular-nums">
                                        {totalVotes}
                                    </p>
                                </div>
                                <div>
                                    <p className="block text-sm font-medium text-muted mb-1">
                                        Total Votes Cast
                                    </p>
                                    <p className="rounded-2xl border border-border bg-card px-4 py-3 text-sm font-semibold tabular-nums">
                                        {totalCast}
                                    </p>
                                </div>
                            </div>

                            {! accountingBalanced && accountingEntered && (
                                <p className="mt-4 rounded-xl border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger">
                                    Ballot papers issued must equal unused ballot papers plus total
                                    used ballot papers.
                                </p>
                            )}
                            {! registeredCoversAccredited && (
                                <p className="mt-4 rounded-xl border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger">
                                    Registered voters cannot be fewer than accredited voters.
                                </p>
                            )}
                            {! castWithinAccredited && (
                                <p className="mt-4 rounded-xl border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger">
                                    Total votes cast cannot exceed accredited voters.
                                </p>
                            )}
                        </div>

                        <div className="glass rounded-3xl p-6 mb-8">
                            <h2 className="text-lg font-semibold mb-4">4. Votes by Candidate</h2>
                            <p className="text-sm text-muted mb-4">
                                Enter the votes recorded for every candidate and the name of the party
                                polling agent where available. Votes in words are generated
                                automatically.
                            </p>

                            {! form.data.polling_unit_code && (
                                <p className="mb-4 glass-card rounded-3xl px-4 py-3 text-sm text-muted">
                                    Select a polling unit above to load the candidates on that ballot.
                                </p>
                            )}

                            {form.data.polling_unit_code && candidatesLoading && (
                                <p className="mb-4 text-sm text-muted">Loading candidates...</p>
                            )}

                            {form.data.polling_unit_code &&
                                ! candidatesLoading &&
                                candidates.length === 0 && (
                                    <p className="mb-4 glass-card rounded-3xl px-4 py-3 text-sm text-muted">
                                        No candidates have been published for this election yet.
                                    </p>
                                )}

                            <div className="space-y-3">
                                {candidates.map((c) => {
                                    const vote = candidateVotes[c.party_id];

                                    return (
                                        <div
                                            key={c.id}
                                            className="glass-card rounded-3xl px-4 py-3"
                                        >
                                            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                                <div className="flex items-center gap-3">
                                                    <span
                                                        className="inline-block w-3 h-3 rounded-full"
                                                        style={{
                                                            backgroundColor: c.party.color ?? '#94a3b8',
                                                        }}
                                                    />
                                                    <div>
                                                        <div className="font-medium text-sm">
                                                            {c.name}
                                                        </div>
                                                        <div className="text-xs text-muted">
                                                            {c.party.acronym}
                                                        </div>
                                                    </div>
                                                </div>
                                                <Input
                                                    type="number"
                                                    min="0"
                                                    value={vote ?? ''}
                                                    onChange={(e) =>
                                                        updateVote(c.party_id, e.target.value)
                                                    }
                                                    placeholder="0"
                                                    className="w-32"
                                                />
                                            </div>

                                            <div className="mt-3">
                                                <p className="text-xs font-medium text-muted mb-1">
                                                    Votes in Words
                                                </p>
                                                <p className="text-sm font-medium">
                                                    {vote === undefined
                                                        ? 'Not entered'
                                                        : numberToWords(vote)}
                                                </p>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>

                            {missingVotes && candidates.length > 0 && (
                                <p className="mt-3 text-sm text-danger">
                                    Enter a vote count, including zero, for every candidate.
                                </p>
                            )}
                        </div>

                        <div className="glass rounded-3xl p-6 mb-8">
                            <h2 className="text-lg font-semibold mb-4">
                                5. Certification &amp; Additional Details
                            </h2>
                            <div className="grid gap-4 md:grid-cols-2">
                                <div>
                                    <label className="block text-sm font-medium text-muted mb-1">
                                        Submitting Agent Name
                                    </label>
                                    <Input
                                        value={form.data.agent_name}
                                        onChange={(e) => form.setData('agent_name', e.target.value)}
                                        placeholder="Your name as the submitting agent"
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-muted mb-1">
                                        Submitting Agent Phone
                                    </label>
                                    <Input
                                        type="tel"
                                        value={form.data.agent_phone}
                                        onChange={(e) => form.setData('agent_phone', e.target.value)}
                                        placeholder="e.g. 0803 000 0000"
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-muted mb-1">
                                        Presiding Officer Name
                                    </label>
                                    <Input
                                        value={form.data.presiding_officer_name}
                                        onChange={(e) =>
                                            form.setData('presiding_officer_name', e.target.value)
                                        }
                                        placeholder="Full name of the Presiding Officer"
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-muted mb-1">
                                        Presiding Officer Phone
                                    </label>
                                    <Input
                                        type="tel"
                                        value={form.data.presiding_officer_phone}
                                        onChange={(e) =>
                                            form.setData('presiding_officer_phone', e.target.value)
                                        }
                                        placeholder="e.g. 0803 000 0000"
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-muted mb-1">
                                        Result Announced At
                                    </label>
                                    <Input
                                        type="datetime-local"
                                        value={form.data.result_announced_at}
                                        onChange={(e) =>
                                            form.setData('result_announced_at', e.target.value)
                                        }
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-muted mb-1">
                                        Device ID
                                    </label>
                                    <Input
                                        value={form.data.device_id}
                                        onChange={(e) => form.setData('device_id', e.target.value)}
                                        placeholder="Optional device identifier"
                                        className="w-full"
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-muted mb-1">
                                        Notes
                                    </label>
                                    <Input
                                        value={form.data.notes}
                                        onChange={(e) => form.setData('notes', e.target.value)}
                                        placeholder="Optional notes about the submission"
                                        className="w-full"
                                    />
                                </div>
                            </div>
                        </div>

                        <div className="glass rounded-3xl p-6 mb-8">
                            <h2 className="text-lg font-semibold mb-4">
                                6. Upload Signed EC8A Form
                            </h2>
                            <p className="text-sm text-muted mb-4">
                                Upload a clear photograph or scan of the signed Presiding Officer
                                (EC8A) form from this polling unit. It is stored privately and is
                                required before the result can be verified.
                            </p>
                            <input
                                ref={fileInputRef}
                                id="evidence-files"
                                type="file"
                                multiple
                                accept="application/pdf,image/jpeg,image/png,image/webp"
                                onChange={(e) =>
                                    form.setData(
                                        'evidence_files',
                                        Array.from(e.target.files ?? []),
                                    )
                                }
                                className="block w-full cursor-pointer rounded-2xl border border-border bg-card px-4 py-3 text-sm text-foreground file:mr-3 file:rounded-xl file:border-0 file:bg-primary file:px-3 file:py-2 file:text-sm file:font-medium file:text-primary-foreground"
                            />
                            <p className="mt-2 text-xs text-muted">
                                PDF, JPEG, PNG or WebP - up to 10 MB each - maximum 5 files.
                            </p>
                            {form.data.evidence_files.length > 0 && (
                                <ul className="mt-3 space-y-1">
                                    {form.data.evidence_files.map((file) => (
                                        <li
                                            key={file.name + file.size}
                                            className="flex items-center gap-2 text-sm text-muted"
                                        >
                                            <FileText className="size-4" aria-hidden="true" />
                                            {file.name}
                                            <span className="text-xs">
                                                ({Math.max(1, Math.ceil(file.size / 1024))} KB)
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {form.errors.evidence_files && (
                                <p className="mt-2 text-sm text-danger">
                                    {form.errors.evidence_files}
                                </p>
                            )}
                            {form.errors['evidence_files.0'] && (
                                <p className="mt-2 text-sm text-danger">
                                    {form.errors['evidence_files.0']}
                                </p>
                            )}
                        </div>

                        <div className="bg-primary/5 rounded-3xl p-4 mb-8 border border-primary/10">
                            <div className="flex items-start gap-3">
                                <AlertTriangle
                                    className="mt-0.5 size-5 text-warning"
                                    aria-hidden="true"
                                />
                                <div>
                                    <h3 className="text-sm font-semibold text-warning">Important</h3>
                                    <p className="text-xs text-muted mt-1">
                                        You will need to upload the signed Presiding Officer (EC8A)
                                        form as evidence before this submission can be verified. Only
                                        one submission per polling unit per election is allowed per
                                        agent.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <Button
                            type="submit"
                            disabled={! canSubmit || form.processing}
                            className="w-full md:w-auto"
                        >
                            <Plus className="size-4" aria-hidden="true" />
                            Submit Result for Verification
                        </Button>
                    </>
                )}
            </form>
        </PublicLayout>
    );
}
