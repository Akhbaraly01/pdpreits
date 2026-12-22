import { Head, Link, router } from '@inertiajs/react';
import { Badge } from '@/components/ui/Badge';
import { PublicLayout } from '@/layouts/PublicLayout';
import { ArrowRight, Upload } from 'lucide-react';
import { numberToWords } from '@/lib/number-to-words';

type Submission = {
    id: number;
    reference: string;
    election: {
        name: string;
        slug: string;
        type: string;
        status: string;
        election_date: string | null;
    } | null;
    polling_unit: {
        name: string;
        code: string;
        registered_voters: number | null;
        status: string;
    } | null;
    ward: { name: string; code: string } | null;
    lga: { name: string; code: string } | null;
    state: { name: string; code: string } | null;
    submitted_by: { name: string | null; email: string | null } | null;
    status: string;
    status_label: string;
    registered_voters: number | null;
    accredited_voters: number | null;
    ballot_papers_issued: number | null;
    unused_ballot_papers: number | null;
    spoiled_ballot_papers: number | null;
    total_used_ballot_papers: number | null;
    total_valid_votes: number | null;
    rejected_votes: number | null;
    presiding_officer_name: string | null;
    presiding_officer_phone: string | null;
    agent_phone: string | null;
    result_announced_at: string | null;
    gps_latitude: number | null;
    gps_longitude: number | null;
    device_id: string | null;
    notes: string | null;
    reported_at: string | null;
    is_demo: boolean;
};

type Candidate = {
    id: number;
    name: string;
    party: { name: string; acronym: string; color: string | null } | null;
    declared_votes: number | null;
};

type Result = {
    party: { name: string; acronym: string; color: string | null } | null;
    votes: number;
    agent_name: string | null;
    verification_status: string;
    verification_label: string;
};

type Review = {
    decision: string;
    reviewer: string | null;
    notes: string | null;
    reviewed_at: string | null;
    checks: unknown;
};

type EvidenceFile = {
    id: number;
    original_name: string;
    mime_type: string;
    size: number;
    sha256: string;
    captured_at: string | null;
    is_public: boolean;
    uploader: string | null;
};

type Props = {
    submission: Submission;
    candidates: Candidate[];
    results: Result[];
    reviews: Review[];
    evidence_files: EvidenceFile[];
    can_edit: boolean;
    can_manage: boolean;
    can_verify: boolean;
};

const statusTone: Record<string, 'primary' | 'success' | 'warning' | 'neutral' | 'danger'> = {
    pending: 'warning',
    under_review: 'primary',
    verified: 'success',
    rejected: 'danger',
};

const verificationTone: Record<string, 'success' | 'warning' | 'danger' | 'neutral'> = {
    verified: 'success',
    pending: 'warning',
    flagged: 'warning',
    rejected: 'danger',
};

const numberFormatter = new Intl.NumberFormat('en-NG');

function formatNumber(value: number | null) {
    return numberFormatter.format(value ?? 0);
}

export default function SubmissionShow({ submission, results, reviews, evidence_files, can_manage, can_verify }: Props) {
    const totalCast = (submission.total_valid_votes ?? 0) + (submission.rejected_votes ?? 0);

    return (
        <PublicLayout>
            <Head title={`Submission ${submission.reference}`} />

            <div className="mb-6 flex items-start justify-between gap-3">
                <div>
                    <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted">
                        Submission Detail
                    </p>
                    <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                        {submission.reference}
                    </h1>
                </div>
                <div className="flex items-end gap-2">
                    <Badge tone={statusTone[submission.status] ?? 'neutral'}>
                        {submission.status_label}
                    </Badge>
                    {can_manage && (
                        <button
                            type="button"
                            onClick={() => {
                                if (
                                    window.confirm(
                                        `Delete submission ${submission.reference}? The assigned agent will be able to re-upload it.`,
                                    )
                                ) {
                                    router.delete(`/submission/${submission.id}`);
                                }
                            }}
                            className="text-sm font-medium text-danger hover:underline"
                        >
                            Delete
                        </button>
                    )}
                    {can_verify && (
                        <Link
                            href="/situation-room"
                            className="text-sm text-primary hover:underline flex items-center gap-1"
                        >
                            Review in Situation Room <ArrowRight className="ml-1 size-3.5" />
                        </Link>
                    )}
                </div>
            </div>

            <div className="grid gap-6 md:grid-cols-3 mb-8">
                <div className="glass rounded-3xl p-5 col-span-3 md:col-span-1">
                    <p className="text-sm font-medium text-muted">Election</p>
                    <p className="mt-1 text-lg font-semibold">{submission.election?.name}</p>
                    <p className="mt-1 text-xs text-muted">
                        {submission.election?.type} · {submission.election?.status} ·{' '}
                        {submission.election?.election_date}
                    </p>
                </div>

                <div className="glass rounded-3xl p-5 col-span-3 md:col-span-1">
                    <p className="text-sm font-medium text-muted">Polling Unit</p>
                    <p className="mt-1 text-lg font-semibold">{submission.polling_unit?.name}</p>
                    <p className="mt-1 text-xs text-muted font-mono">
                        {submission.polling_unit?.code}
                    </p>
                </div>

                <div className="glass rounded-3xl p-5 col-span-3 md:col-span-1">
                    <p className="text-sm font-medium text-muted">Location</p>
                    <p className="mt-1 text-lg font-semibold">
                        {submission.ward?.name}, {submission.lga?.name}
                    </p>
                    <p className="mt-1 text-xs text-muted">{submission.state?.name}</p>
                </div>
            </div>

            <div className="glass rounded-3xl p-6 mb-8">
                <div className="mb-4 flex flex-wrap items-end justify-between gap-2">
                    <h2 className="text-lg font-semibold">Voter &amp; Ballot Accounting</h2>
                    <span className="text-xs text-muted">
                        Presiding Officer: {submission.presiding_officer_name ?? '—'}
                        {submission.presiding_officer_phone
                            ? ` (${submission.presiding_officer_phone})`
                            : ''}
                        {submission.agent_phone ? ` · Agent phone: ${submission.agent_phone}` : ''}
                    </span>
                </div>
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <Stat label="Registered Voters" value={submission.registered_voters} />
                    <Stat label="Accredited Voters" value={submission.accredited_voters} />
                    <Stat label="Ballot Papers Issued" value={submission.ballot_papers_issued} />
                    <Stat label="Unused Ballot Papers" value={submission.unused_ballot_papers} />
                    <Stat label="Spoiled Ballot Papers" value={submission.spoiled_ballot_papers} />
                    <Stat label="Total Used Ballot Papers" value={submission.total_used_ballot_papers} />
                    <Stat label="Total Valid Votes" value={submission.total_valid_votes} />
                    <Stat label="Rejected Ballots" value={submission.rejected_votes} danger />
                    <Stat label="Total Votes Cast" value={totalCast} />
                </div>
            </div>

            <div className="glass rounded-3xl p-6 mb-8">
                <h2 className="text-lg font-semibold mb-4">Results by Party</h2>
                <div className="overflow-x-auto rounded-2xl border border-border bg-card">
                    <table className="min-w-[760px] w-full text-left text-sm">
                        <thead className="bg-foreground/[0.02]">
                            <tr>
                                <th className="px-5 py-3 font-medium text-muted">Party</th>
                                <th className="px-5 py-3 font-medium text-muted text-right">Votes</th>
                                <th className="px-5 py-3 font-medium text-muted">Votes in Words</th>
                                <th className="px-5 py-3 font-medium text-muted">Agent</th>
                                <th className="px-5 py-3 font-medium text-muted">Verification</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border/50">
                            {results.length > 0 ? (
                                results.map((r) => (
                                    <tr key={`${r.party?.acronym}-${r.votes}`} className="hover:bg-foreground/[0.025]">
                                        <td className="px-5 py-3">
                                            <div className="flex items-center gap-2">
                                                {r.party && r.party.color ? (
                                                    <span
                                                        className="inline-block w-3 h-3 rounded-full"
                                                        style={{ backgroundColor: r.party.color }}
                                                    />
                                                ) : (
                                                    <span className="inline-block w-3 h-3 rounded-full bg-border" />
                                                )}
                                                <div>
                                                    <div className="font-medium text-sm">
                                                        {r.party?.acronym ?? '—'}
                                                    </div>
                                                    <div className="text-xs text-muted">
                                                        {r.party?.name ?? '—'}
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td className="px-5 py-3 text-right tabular-nums font-semibold">
                                            {numberFormatter.format(r.votes)}
                                        </td>
                                        <td className="px-5 py-3 text-sm text-muted">
                                            {numberToWords(r.votes)}
                                        </td>
                                        <td className="px-5 py-3 text-sm text-muted">
                                            {r.agent_name ?? '—'}
                                        </td>
                                        <td className="px-5 py-3">
                                            <Badge
                                                tone={
                                                    verificationTone[r.verification_status] ?? 'neutral'
                                                }
                                            >
                                                {r.verification_label}
                                            </Badge>
                                        </td>
                                    </tr>
                                ))
                            ) : (
                                <tr>
                                    <td colSpan={5} className="px-5 py-8 text-center text-sm text-muted">
                                        No results recorded yet.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            {reviews.length > 0 && (
                <div className="glass rounded-3xl p-6 mb-8">
                    <h2 className="text-lg font-semibold mb-4">Verification Reviews</h2>
                    <div className="space-y-3">
                        {reviews.map((r) => (
                            <div key={r.reviewed_at} className="p-4 rounded-2xl border border-border bg-card">
                                <div className="flex items-center justify-between mb-2">
                                    <Badge
                                        tone={
                                            r.decision === 'verified'
                                                ? 'success'
                                                : r.decision === 'rejected'
                                                ? 'danger'
                                                : 'warning'
                                        }
                                    >
                                        {r.decision}
                                    </Badge>
                                    <span className="text-xs text-muted">
                                        {r.reviewed_at
                                            ? new Date(r.reviewed_at).toLocaleString('en-NG')
                                            : '—'}
                                    </span>
                                </div>
                                <p className="text-sm text-muted">
                                    Reviewed by {r.reviewer ?? 'unknown reviewer'}
                                </p>
                                {r.notes && (
                                    <p className="mt-2 text-sm">{r.notes}</p>
                                )}
                            </div>
                        ))}
                    </div>
                </div>
            )}

            {evidence_files.length > 0 && (
                <div className="glass rounded-3xl p-6 mb-8">
                    <h2 className="text-lg font-semibold mb-4">Evidence Files</h2>
                    <div className="space-y-2">
                        {evidence_files.map((f) => (
                            <div
                                key={f.id}
                                className="flex items-center justify-between px-4 py-3 glass-card rounded-3xl"
                            >
                                <div className="flex items-center gap-3">
                                    <Upload className="size-4 text-muted" aria-hidden="true" />
                                    <div>
                                        <div className="font-medium text-sm">{f.original_name}</div>
                                        <div className="text-xs text-muted">
                                            {f.mime_type} · {(f.size / 1024).toFixed(1)} KB
                                        </div>
                                    </div>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Badge tone="neutral">
                                        SHA: {f.sha256?.slice(0, 16)}…
                                    </Badge>
                                    <span className="text-xs text-muted">
                                        Uploaded by {f.uploader ?? '—'}
                                    </span>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            )}

            <div className="bg-primary/5 rounded-3xl p-6 mb-8 border border-primary/10">
                <h2 className="text-lg font-semibold mb-3">Certification &amp; Submission Details</h2>
                <div className="grid gap-3 md:grid-cols-2 text-sm">
                    <div className="flex flex-col">
                        <span className="text-muted text-xs">Reference</span>
                        <span className="font-mono font-semibold">{submission.reference}</span>
                    </div>
                    <div className="flex flex-col">
                        <span className="text-muted text-xs">Presiding Officer</span>
                        <span>{submission.presiding_officer_name ?? '—'}</span>
                    </div>
                    <div className="flex flex-col">
                        <span className="text-muted text-xs">Result Announced At</span>
                        <span>
                            {submission.result_announced_at
                                ? new Date(submission.result_announced_at).toLocaleString('en-NG')
                                : '—'}
                        </span>
                    </div>
                    <div className="flex flex-col">
                        <span className="text-muted text-xs">Submitted By</span>
                        <span>{submission.submitted_by?.name ?? '—'}</span>
                    </div>
                    <div className="flex flex-col">
                        <span className="text-muted text-xs">Email</span>
                        <span>{submission.submitted_by?.email ?? '—'}</span>
                    </div>
                    <div className="flex flex-col">
                        <span className="text-muted text-xs">Reported At</span>
                        <span>
                            {submission.reported_at
                                ? new Date(submission.reported_at).toLocaleString('en-NG')
                                : '—'}
                        </span>
                    </div>
                    <div className="flex flex-col">
                        <span className="text-muted text-xs">Device ID</span>
                        <span>{submission.device_id ?? '—'}</span>
                    </div>
                    <div className="flex flex-col">
                        <span className="text-muted text-xs">GPS</span>
                        <span>
                            {submission.gps_latitude !== null && submission.gps_longitude !== null
                                ? `${submission.gps_latitude}, ${submission.gps_longitude}`
                                : '—'}
                        </span>
                    </div>
                    {submission.notes && (
                        <div className="flex flex-col md:col-span-2">
                            <span className="text-muted text-xs">Notes</span>
                            <span>{submission.notes}</span>
                        </div>
                    )}
                </div>
            </div>
        </PublicLayout>
    );
}

function Stat({
    label,
    value,
    danger = false,
}: {
    label: string;
    value: number | null;
    danger?: boolean;
}) {
    return (
        <div className="rounded-2xl border border-border bg-card px-4 py-3">
            <p className="text-xs font-medium text-muted">{label}</p>
            <p
                className={`mt-1 text-2xl font-semibold tabular-nums ${
                    danger ? 'text-danger' : ''
                }`}
            >
                {formatNumber(value)}
            </p>
        </div>
    );
}
