import { Input } from '@/components/ui/Input';

export type BallotOption = {
    party_id: number;
    party_name: string;
    acronym: string | null;
    candidate_name: string | null;
};

export type Ec8TallyState = {
    accredited_voters: string;
    ballot_papers_issued: string;
    unused_ballot_papers: string;
    spoiled_ballot_papers: string;
    rejected_votes: string;
    total_valid_votes: string;
    agent_name: string;
    agent_phone: string;
    presiding_officer_name: string;
    presiding_officer_phone: string;
    result_announced_at: string;
    gps_latitude: string;
    gps_longitude: string;
    candidate_votes: Record<number, string>;
};

export const emptyTally = (): Ec8TallyState => ({
    accredited_voters: '',
    ballot_papers_issued: '',
    unused_ballot_papers: '',
    spoiled_ballot_papers: '',
    rejected_votes: '',
    total_valid_votes: '',
    agent_name: '',
    agent_phone: '',
    presiding_officer_name: '',
    presiding_officer_phone: '',
    result_announced_at: '',
    gps_latitude: '',
    gps_longitude: '',
    candidate_votes: {},
});

const NUM = (v: string) => (v.trim() === '' || Number.isNaN(Number(v)) ? 0 : Number(v));

/** Client-side mirror of the server tally checks (exact ballot equality + vote sum). */
export function tallyIsValid(tally: Ec8TallyState, ballot: BallotOption[]): boolean {
    const required = [
        tally.ballot_papers_issued,
        tally.unused_ballot_papers,
        tally.spoiled_ballot_papers,
        tally.rejected_votes,
        tally.total_valid_votes,
    ];
    if (required.some((v) => v.trim() === '' || !Number.isInteger(Number(v)) || Number(v) < 0)) return false;

    const voteSum = ballot.reduce((sum, b) => sum + NUM(tally.candidate_votes[b.party_id] ?? ''), 0);
    if (voteSum !== NUM(tally.total_valid_votes)) return false;

    const used = NUM(tally.total_valid_votes) + NUM(tally.rejected_votes) + NUM(tally.spoiled_ballot_papers);
    return NUM(tally.unused_ballot_papers) + used === NUM(tally.ballot_papers_issued);
}

export function appendTally(formData: FormData, tally: Ec8TallyState): void {
    const put = (key: string, value: string) => {
        if (value.trim() !== '') formData.append(key, value.trim());
    };
    put('accredited_voters', tally.accredited_voters);
    put('ballot_papers_issued', tally.ballot_papers_issued);
    put('unused_ballot_papers', tally.unused_ballot_papers);
    put('spoiled_ballot_papers', tally.spoiled_ballot_papers);
    put('rejected_votes', tally.rejected_votes);
    put('total_valid_votes', tally.total_valid_votes);
    put('agent_name', tally.agent_name);
    put('agent_phone', tally.agent_phone);
    put('presiding_officer_name', tally.presiding_officer_name);
    put('presiding_officer_phone', tally.presiding_officer_phone);
    put('result_announced_at', tally.result_announced_at ? new Date(tally.result_announced_at).toISOString() : '');
    put('gps_latitude', tally.gps_latitude);
    put('gps_longitude', tally.gps_longitude);

    Object.entries(tally.candidate_votes).forEach(([partyId, value]) => {
        if (value.trim() !== '') formData.append(`candidate_votes[${partyId}]`, value.trim());
    });
}

interface Props {
    idPrefix: string;
    tally: Ec8TallyState;
    onChange: (next: Ec8TallyState) => void;
    ballot: BallotOption[];
    disabled?: boolean;
    presidingLabel?: string;
}

const FIELD =
    'h-11 w-full rounded-full border border-border bg-input/80 px-3 text-sm text-foreground shadow-sm outline-none backdrop-blur-md focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:opacity-60';

export function Ec8TallyFields({ idPrefix, tally, onChange, ballot, disabled = false, presidingLabel = 'Presiding officer name' }: Props) {
    const set = (patch: Partial<Ec8TallyState>) => onChange({ ...tally, ...patch });
    const setVote = (partyId: number, value: string) =>
        set({ candidate_votes: { ...tally.candidate_votes, [partyId]: value } });

    const voteSum = ballot.reduce((sum, b) => sum + NUM(tally.candidate_votes[b.party_id] ?? ''), 0);
    const used = NUM(tally.total_valid_votes) + NUM(tally.rejected_votes) + NUM(tally.spoiled_ballot_papers);
    const balances = NUM(tally.unused_ballot_papers) + used === NUM(tally.ballot_papers_issued);

    return (
        <fieldset className="space-y-4 rounded-2xl border border-border/60 bg-muted/20 p-4" disabled={disabled}>
            <legend className="px-1 text-sm font-semibold text-foreground">Tally — copy exactly from the signed form</legend>

            <div className="grid gap-3 sm:grid-cols-2">
                <div className="space-y-1">
                    <label className="text-xs font-medium text-foreground" htmlFor={`${idPrefix}-accredited`}>Accredited voters (optional)</label>
                    <Input id={`${idPrefix}-accredited`} type="number" min={0} max={100000000} inputMode="numeric" value={tally.accredited_voters} onChange={(e) => set({ accredited_voters: e.target.value })} disabled={disabled} placeholder="0" />
                </div>
                <div className="space-y-1">
                    <label className="text-xs font-medium text-foreground" htmlFor={`${idPrefix}-issued`}>Ballot papers issued</label>
                    <Input id={`${idPrefix}-issued`} type="number" min={0} max={100000000} inputMode="numeric" required value={tally.ballot_papers_issued} onChange={(e) => set({ ballot_papers_issued: e.target.value })} disabled={disabled} placeholder="0" />
                </div>
                <div className="space-y-1">
                    <label className="text-xs font-medium text-foreground" htmlFor={`${idPrefix}-unused`}>Unused ballot papers</label>
                    <Input id={`${idPrefix}-unused`} type="number" min={0} max={100000000} inputMode="numeric" required value={tally.unused_ballot_papers} onChange={(e) => set({ unused_ballot_papers: e.target.value })} disabled={disabled} placeholder="0" />
                </div>
                <div className="space-y-1">
                    <label className="text-xs font-medium text-foreground" htmlFor={`${idPrefix}-spoiled`}>Spoiled ballot papers</label>
                    <Input id={`${idPrefix}-spoiled`} type="number" min={0} max={100000000} inputMode="numeric" required value={tally.spoiled_ballot_papers} onChange={(e) => set({ spoiled_ballot_papers: e.target.value })} disabled={disabled} placeholder="0" />
                </div>
                <div className="space-y-1">
                    <label className="text-xs font-medium text-foreground" htmlFor={`${idPrefix}-rejected`}>Rejected votes</label>
                    <Input id={`${idPrefix}-rejected`} type="number" min={0} max={100000000} inputMode="numeric" required value={tally.rejected_votes} onChange={(e) => set({ rejected_votes: e.target.value })} disabled={disabled} placeholder="0" />
                </div>
                <div className="space-y-1">
                    <label className="text-xs font-medium text-foreground" htmlFor={`${idPrefix}-valid`}>Total valid votes</label>
                    <Input id={`${idPrefix}-valid`} type="number" min={0} max={100000000} inputMode="numeric" required value={tally.total_valid_votes} onChange={(e) => set({ total_valid_votes: e.target.value })} disabled={disabled} placeholder="0" />
                    <p className="text-xs text-muted-foreground">
                        Candidate votes sum: <span className="font-medium tabular-nums">{voteSum}</span>
                        {tally.total_valid_votes.trim() !== '' && voteSum !== NUM(tally.total_valid_votes) && (
                            <span className="text-danger"> — must equal total valid votes.</span>
                        )}
                    </p>
                </div>
            </div>

            {tally.ballot_papers_issued.trim() !== '' && !balances && (
                <p className="text-xs text-danger" role="alert">
                    Ballot papers issued must equal unused + valid + rejected + spoiled.
                </p>
            )}

            <div className="space-y-2">
                <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Votes per party / candidate</p>
                {ballot.length === 0 ? (
                    <p className="text-sm text-muted-foreground">Select an election first — its ballot parties will appear here.</p>
                ) : (
                    ballot.map((option) => (
                        <div key={option.party_id} className="rounded-2xl border border-border/60 bg-background/60 p-3">
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-foreground" htmlFor={`${idPrefix}-votes-${option.party_id}`}>
                                    {option.party_name}{option.acronym ? ` (${option.acronym})` : ''}
                                    {option.candidate_name ? ` — ${option.candidate_name}` : ''}
                                </label>
                                <Input
                                    id={`${idPrefix}-votes-${option.party_id}`}
                                    type="number"
                                    min={0}
                                    max={100000000}
                                    inputMode="numeric"
                                    required
                                    value={tally.candidate_votes[option.party_id] ?? ''}
                                    onChange={(e) => setVote(option.party_id, e.target.value)}
                                    disabled={disabled}
                                    placeholder="0"
                                />
                            </div>
                        </div>
                    ))
                )}
            </div>

            <div className="grid gap-3 sm:grid-cols-2">
                <div className="space-y-1">
                    <label className="text-xs font-medium text-foreground" htmlFor={`${idPrefix}-agent-name`}>Submitting agent name (optional)</label>
                    <Input id={`${idPrefix}-agent-name`} maxLength={160} value={tally.agent_name} onChange={(e) => set({ agent_name: e.target.value })} disabled={disabled} placeholder="Defaults to your account name" />
                </div>
                <div className="space-y-1">
                    <label className="text-xs font-medium text-foreground" htmlFor={`${idPrefix}-agent-phone`}>Submitting agent phone (optional)</label>
                    <Input id={`${idPrefix}-agent-phone`} type="tel" maxLength={32} value={tally.agent_phone} onChange={(e) => set({ agent_phone: e.target.value })} disabled={disabled} placeholder="e.g. 0803 000 0000" />
                </div>
                <div className="space-y-1">
                    <label className="text-xs font-medium text-foreground" htmlFor={`${idPrefix}-officer`}>{presidingLabel} (optional)</label>
                    <Input id={`${idPrefix}-officer`} maxLength={160} value={tally.presiding_officer_name} onChange={(e) => set({ presiding_officer_name: e.target.value })} disabled={disabled} />
                </div>
                <div className="space-y-1">
                    <label className="text-xs font-medium text-foreground" htmlFor={`${idPrefix}-officer-phone`}>Presiding officer phone (optional)</label>
                    <Input id={`${idPrefix}-officer-phone`} type="tel" maxLength={32} value={tally.presiding_officer_phone} onChange={(e) => set({ presiding_officer_phone: e.target.value })} disabled={disabled} placeholder="e.g. 0803 000 0000" />
                </div>
                <div className="space-y-1">
                    <label className="text-xs font-medium text-foreground" htmlFor={`${idPrefix}-announced`}>Result announced at (optional)</label>
                    <Input id={`${idPrefix}-announced`} type="datetime-local" value={tally.result_announced_at} onChange={(e) => set({ result_announced_at: e.target.value })} disabled={disabled} className={FIELD} />
                </div>
                <div className="space-y-1">
                    <label className="text-xs font-medium text-foreground" htmlFor={`${idPrefix}-lat`}>GPS latitude (optional)</label>
                    <Input id={`${idPrefix}-lat`} type="number" step="any" min={-90} max={90} value={tally.gps_latitude} onChange={(e) => set({ gps_latitude: e.target.value })} disabled={disabled} placeholder="0" />
                </div>
                <div className="space-y-1">
                    <label className="text-xs font-medium text-foreground" htmlFor={`${idPrefix}-lng`}>GPS longitude (optional)</label>
                    <Input id={`${idPrefix}-lng`} type="number" step="any" min={-180} max={180} value={tally.gps_longitude} onChange={(e) => set({ gps_longitude: e.target.value })} disabled={disabled} placeholder="0" />
                </div>
            </div>
        </fieldset>
    );
}

export default Ec8TallyFields;
