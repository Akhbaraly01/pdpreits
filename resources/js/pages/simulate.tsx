import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Calculator, TriangleAlert } from 'lucide-react';
import { PublicLayout } from '@/layouts/PublicLayout';

type Candidate = {
    name: string;
    votes: number;
    statesOver25: number;
};

const UNITS = 37; // 36 states + FCT
const SPREAD_REQUIRED = Math.ceil((UNITS * 2) / 3); // two-thirds of units -> 25

const defaultCandidates: Candidate[] = [
    { name: 'APM candidate', votes: 8500000, statesOver25: 30 },
    { name: 'APC candidate', votes: 6400000, statesOver25: 22 },
    { name: 'PDP candidate', votes: 4100000, statesOver25: 18 },
];

export default function Simulate() {
    const [candidates, setCandidates] = useState<Candidate[]>(defaultCandidates);

    const outcome = useMemo(() => {
        const ranked = [...candidates].sort((a, b) => b.votes - a.votes);
        const leader = ranked[0] ?? null;
        const tied = ranked.length > 1 && leader !== null && ranked[1].votes === leader.votes;

        return {
            leader: tied ? null : leader,
            tied,
            spreadOk: leader !== null && leader.statesOver25 >= SPREAD_REQUIRED,
            shortBy: leader === null ? 0 : Math.max(0, SPREAD_REQUIRED - leader.statesOver25),
        };
    }, [candidates]);

    const update = (index: number, patch: Partial<Candidate>) => {
        setCandidates((current) => current.map((candidate, i) => (i === index ? { ...candidate, ...patch } : candidate)));
    };

    return (
        <PublicLayout>
            <Head title="Section 134 scenario calculator" />
            <main id="main-content" className="container-page py-10">
                <div className="max-w-3xl">
                    <h1 className="text-3xl font-semibold tracking-tight">Section 134 scenario calculator</h1>
                    <p className="mt-3 leading-relaxed text-muted">
                        Test a hypothetical presidential outcome against Section 134(2) of the
                        1999 Constitution: a candidate must win the most votes nationally
                        <strong className="font-semibold text-foreground"> and </strong>
                        score at least 25% of the votes in at least two-thirds of the 36 states
                        and the FCT — that is, in at least {SPREAD_REQUIRED} of the {UNITS} units.
                    </p>
                </div>

                <div className="mt-6 flex items-start gap-3 rounded-2xl border border-warning/40 bg-warning/10 px-4 py-3" role="note">
                    <TriangleAlert className="mt-0.5 size-5 shrink-0 text-warning" aria-hidden="true" />
                    <p className="text-sm leading-relaxed">
                        <strong className="font-semibold">This is a scenario tool, not a prediction and not a result.</strong>{' '}
                        Figures you enter are hypothetical. Official declarations remain the sole
                        responsibility of INEC.
                    </p>
                </div>

                <div className="mt-8 grid gap-6 lg:grid-cols-[1.4fr_1fr]">
                    <section className="glass-card rounded-3xl p-5 sm:p-7" aria-label="Scenario inputs">
                        <h2 className="flex items-center gap-2 text-lg font-semibold">
                            <Calculator className="size-5 text-primary" aria-hidden="true" />
                            Your scenario
                        </h2>
                        <div className="mt-5 space-y-5">
                            {candidates.map((candidate, index) => (
                                <div key={index} className="grid gap-3 rounded-2xl border border-border/60 p-4 sm:grid-cols-3">
                                    <label className="text-sm">
                                        <span className="mb-1 block font-medium text-muted">Candidate</span>
                                        <input
                                            value={candidate.name}
                                            onChange={(event) => update(index, { name: event.target.value })}
                                            className="w-full rounded-xl border border-border bg-input px-3 py-2.5 text-foreground outline-none focus:border-primary"
                                        />
                                    </label>
                                    <label className="text-sm">
                                        <span className="mb-1 block font-medium text-muted">National votes</span>
                                        <input
                                            type="number"
                                            min={0}
                                            inputMode="numeric"
                                            value={candidate.votes}
                                            onChange={(event) => update(index, { votes: Number(event.target.value) || 0 })}
                                            className="w-full rounded-xl border border-border bg-input px-3 py-2.5 text-foreground outline-none focus:border-primary"
                                        />
                                    </label>
                                    <label className="text-sm">
                                        <span className="mb-1 block font-medium text-muted">Units with ≥25% (of {UNITS})</span>
                                        <input
                                            type="number"
                                            min={0}
                                            max={UNITS}
                                            inputMode="numeric"
                                            value={candidate.statesOver25}
                                            onChange={(event) =>
                                                update(index, { statesOver25: Math.min(UNITS, Math.max(0, Number(event.target.value) || 0)) })
                                            }
                                            className="w-full rounded-xl border border-border bg-input px-3 py-2.5 text-foreground outline-none focus:border-primary"
                                        />
                                    </label>
                                </div>
                            ))}
                        </div>
                        <div className="mt-4 flex flex-wrap gap-2">
                            <button
                                type="button"
                                onClick={() => setCandidates((current) => [...current.slice(0, 5), { name: `Candidate ${current.length + 1}`, votes: 0, statesOver25: 0 }])}
                                disabled={candidates.length >= 6}
                                className="min-h-11 rounded-full border border-border px-4 py-2 text-sm font-medium transition hover:border-primary hover:text-foreground disabled:opacity-50"
                            >
                                Add candidate
                            </button>
                            <button
                                type="button"
                                onClick={() => setCandidates(defaultCandidates)}
                                className="min-h-11 rounded-full border border-border px-4 py-2 text-sm font-medium transition hover:border-primary hover:text-foreground"
                            >
                                Reset example
                            </button>
                        </div>
                    </section>

                    <section className="glass-card h-fit rounded-3xl p-5 sm:p-7 lg:sticky lg:top-24" aria-label="Scenario outcome" aria-live="polite">
                        <h2 className="text-lg font-semibold">Outcome in this scenario</h2>
                        {candidates.map((candidate, index) => {
                            const isLeader = outcome.leader !== null && candidate === outcome.leader;
                            return (
                                <div key={index} className="mt-4 border-b border-border/60 pb-4 last:border-0">
                                    <p className="font-semibold">{candidate.name}</p>
                                    <p className="mt-1 text-sm text-muted">
                                        {candidate.votes.toLocaleString()} national votes · ≥25% in {candidate.statesOver25} of {UNITS} units
                                        {isLeader && (
                                            <>
                                                {' — '}
                                                {outcome.spreadOk ? (
                                                    <span className="font-semibold text-success">meets the spread requirement ({SPREAD_REQUIRED}+ units)</span>
                                                ) : (
                                                    <span className="font-semibold text-danger">
                                                        falls {outcome.shortBy} unit(s) short of the spread requirement
                                                    </span>
                                                )}
                                            </>
                                        )}
                                    </p>
                                </div>
                            );
                        })}
                        <p className="mt-4 text-sm leading-relaxed text-muted">
                            {outcome.tied
                                ? 'No candidate leads this scenario outright (tied national votes), so Section 134 produces no winner here — a runoff would follow.'
                                : outcome.leader === null
                                    ? 'Enter at least one candidate with votes to see the outcome.'
                                    : outcome.spreadOk
                                        ? `${outcome.leader.name} leads nationally and meets the two-thirds spread — this scenario satisfies Section 134(2).`
                                        : `${outcome.leader.name} leads nationally but does not meet the two-thirds spread in this scenario — Section 134(2) is not satisfied and a runoff would follow.`}
                        </p>
                    </section>
                </div>
            </main>
        </PublicLayout>
    );
}
