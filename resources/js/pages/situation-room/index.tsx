import { Head, router, usePage } from '@inertiajs/react';
import { Fragment, useState } from 'react';
import { CheckCircle2, Clock3, FileCheck2, FileX2, Files, Inbox, ShieldCheck, X } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { AppLayout } from '@/layouts/AppLayout';
import type { SharedProps } from '@/types';

type VerificationChecks = Record<string, { passed: boolean; detail: string }> | null;

type Review = {
    decision: string;
    decision_label: string | null;
    notes: string | null;
    checks: VerificationChecks;
    reviewer: string | null;
    reviewed_at: string | null;
};

const checkLabels: Record<string, string> = {
    completeness: 'Completeness',
    arithmetic: 'Arithmetic',
    turnout: 'Turnout plausibility',
    evidence: 'Evidence attached',
    cross_source: 'Cross-source consistency',
};

type Submission = {
    id: number;
    reference: string;
    election: string | null;
    polling_unit: string | null;
    submitter: string | null;
    status: string;
    status_label: string;
    reported_at: string | null;
    can_review: boolean;
    checks: VerificationChecks;
    review: Review | null;
};

type SituationRoomProps = {
    stats: {
        pending: number;
        under_review: number;
        verified: number;
        rejected: number;
        total: number;
        evidence_files: number;
    };
    recentSubmissions: Submission[];
    capabilities: {
        verify: boolean;
        manage_users: boolean;
        manage_party_results: boolean;
    };
};

const statusTone: Record<string, 'warning' | 'primary' | 'success' | 'danger'> = {
    pending: 'warning',
    under_review: 'primary',
    verified: 'success',
    rejected: 'danger',
};

export default function SituationRoomIndex({ stats, recentSubmissions, capabilities }: SituationRoomProps) {
    const { demoMode } = usePage<SharedProps>().props;
    const [reviewingId, setReviewingId] = useState<number | null>(null);
    const [note, setNote] = useState('');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const cards = [
        { label: 'Pending review', value: stats.pending, icon: Clock3, tone: 'text-warning' },
        { label: 'Under review', value: stats.under_review, icon: Files, tone: 'text-primary' },
        { label: 'Verified', value: stats.verified, icon: FileCheck2, tone: 'text-success' },
        { label: 'Rejected', value: stats.rejected, icon: FileX2, tone: 'text-danger' },
    ];

    const columnCount = capabilities.verify ? 7 : 6;

    function startReview(submission: Submission) {
        setReviewingId(submission.id);
        setNote('');
        setErrors({});
    }

    function cancelReview() {
        setReviewingId(null);
        setNote('');
        setErrors({});
    }

    function submitReview(submission: Submission, decision: 'verified' | 'rejected') {
        router.post(
            `/situation-room/submissions/${submission.id}/review`,
            { decision, notes: note },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                onError: (validationErrors) => setErrors(validationErrors),
                onSuccess: () => {
                    setReviewingId(null);
                    setNote('');
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <AppLayout>
            <Head title="Situation room" />

            <div>
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted">Private operations</p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">Situation room</h1>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted">
                    Review field submissions and evidence. Only verified polling-unit results may feed published
                    figures.
                </p>
            </div>

            {demoMode && (
                <p className="mt-6 rounded-2xl border border-warning/25 bg-warning/10 px-4 py-3 text-sm text-warning">
                    Demo mode is enabled. Any sample submissions are labelled and excluded from official totals.
                </p>
            )}

            <section aria-labelledby="queue-summary" className="mt-8">
                <h2 id="queue-summary" className="sr-only">
                    Submission queue summary
                </h2>
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {cards.map((card) => (
                        <div key={card.label} className="glass rounded-3xl p-5">
                            <div className="flex items-center justify-between">
                                <p className="text-sm font-medium text-muted">{card.label}</p>
                                <card.icon className={`size-5 ${card.tone}`} aria-hidden="true" />
                            </div>
                            <p className="mt-3 text-4xl font-semibold tabular-nums">{card.value}</p>
                        </div>
                    ))}
                </div>
            </section>

            <section aria-labelledby="recent-submissions" className="mt-10">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 id="recent-submissions" className="text-xl font-semibold tracking-tight">
                            Recent submissions
                        </h2>
                        <p className="mt-1 text-sm text-muted">
                            {stats.total} total — {stats.evidence_files} evidence files on record
                        </p>
                    </div>
                </div>

                {recentSubmissions.length === 0 ? (
                    <div className="glass mt-5 rounded-3xl p-10 text-center">
                        <Inbox className="mx-auto size-10 text-muted" aria-hidden="true" />
                        <h3 className="mt-4 text-base font-semibold">No submissions yet</h3>
                        <p className="mx-auto mt-2 max-w-md text-sm leading-relaxed text-muted">
                            Field reports will appear here as agents submit polling-unit figures and evidence. Nothing
                            is published until it has been verified.
                        </p>
                    </div>
                ) : (
                    <div className="glass mt-5 overflow-hidden rounded-3xl">
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[880px] text-left text-sm">
                                <thead className="border-b border-border/60 bg-foreground/[0.02] text-xs uppercase tracking-wider text-muted">
                                    <tr>
                                        <th scope="col" className="px-5 py-3 font-medium">
                                            Reference
                                        </th>
                                        <th scope="col" className="px-5 py-3 font-medium">
                                            Election
                                        </th>
                                        <th scope="col" className="px-5 py-3 font-medium">
                                            Polling unit
                                        </th>
                                        <th scope="col" className="px-5 py-3 font-medium">
                                            Submitted by
                                        </th>
                                        <th scope="col" className="px-5 py-3 font-medium">
                                            Status
                                        </th>
                                        <th scope="col" className="px-5 py-3 font-medium">
                                            Reported
                                        </th>
                                        {capabilities.verify && (
                                            <th scope="col" className="px-5 py-3 font-medium">
                                                Review
                                            </th>
                                        )}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border/50">
                                    {recentSubmissions.map((submission) => (
                                        <Fragment key={submission.id}>
                                            <tr className="hover:bg-foreground/[0.025]">
                                                <td className="px-5 py-3 font-mono text-xs">{submission.reference}</td>
                                                <td className="px-5 py-3">{submission.election ?? '—'}</td>
                                                <td className="px-5 py-3">{submission.polling_unit ?? '—'}</td>
                                                <td className="px-5 py-3">{submission.submitter ?? '—'}</td>
                                                <td className="px-5 py-3">
                                                    <Badge tone={statusTone[submission.status] ?? 'neutral'}>
                                                        {submission.status_label}
                                                    </Badge>
                                                    {submission.review && (
                                                        <p
                                                            className="mt-1 text-xs text-muted"
                                                            title={submission.review.notes ?? undefined}
                                                        >
                                                            by {submission.review.reviewer ?? 'unknown reviewer'}
                                                        </p>
                                                    )}
                                                </td>
                                                <td className="px-5 py-3 text-muted">
                                                    {submission.reported_at
                                                        ? new Date(submission.reported_at).toLocaleString('en-NG')
                                                        : '—'}
                                                </td>
                                                {capabilities.verify && (
                                                    <td className="px-5 py-3">
                                                        {submission.can_review ? (
                                                            <Button
                                                                size="sm"
                                                                variant="secondary"
                                                                onClick={() => startReview(submission)}
                                                                aria-expanded={reviewingId === submission.id}
                                                            >
                                                                <ShieldCheck className="size-4" aria-hidden="true" />
                                                                Review
                                                            </Button>
                                                        ) : (
                                                            <span className="text-xs text-muted">
                                                                {submission.review
                                                                    ? (submission.review.decision_label ?? 'Reviewed')
                                                                    : '—'}
                                                            </span>
                                                        )}
                                                    </td>
                                                )}
                                            </tr>

                                            {reviewingId === submission.id && (
                                                <tr key={`${submission.id}-review`} className="bg-foreground/[0.03]">
                                                    <td colSpan={columnCount} className="px-5 py-5">
                                                        <div className="max-w-2xl">
                                                            <div className="flex items-start gap-3">
                                                                <CheckCircle2
                                                                    className="mt-0.5 size-5 shrink-0 text-primary"
                                                                    aria-hidden="true"
                                                                />
                                                                <div>
                                                                    <p className="text-sm font-semibold">
                                                                        Review {submission.reference}
                                                                    </p>
                                                                    <p className="mt-1 text-xs leading-relaxed text-muted">
                                                                        Verifying marks this submission and its tallies
                                                                        as verified. Rejecting requires a reason. Both
                                                                        decisions are recorded in the audit trail.
                                                                    </p>
                                                                </div>
                                                            </div>

                                                            {submission.checks && (
                                                                <div className="mt-4">
                                                                    <p className="text-sm font-medium">
                                                                        Computed verification checks
                                                                    </p>
                                                                    <ul className="mt-2 space-y-1.5">
                                                                        {Object.entries(submission.checks).map(([key, check]) => (
                                                                            <li key={key} className="flex items-start gap-2 text-sm">
                                                                                {check.passed ? (
                                                                                    <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-success" aria-hidden="true" />
                                                                                ) : (
                                                                                    <X className="mt-0.5 size-4 shrink-0 text-danger" aria-hidden="true" />
                                                                                )}
                                                                                <span>
                                                                                    <strong className="font-semibold">{checkLabels[key] ?? key}:</strong>{' '}
                                                                                    <span className="text-muted">{check.detail}</span>
                                                                                </span>
                                                                            </li>
                                                                        ))}
                                                                    </ul>
                                                                    <p className="mt-2 text-xs text-muted">
                                                                        Checks are computed from this submission — a failed check does not block your decision, but it is recorded with it.
                                                                    </p>
                                                                </div>
                                                            )}

                                                            <label
                                                                htmlFor={`review-note-${submission.id}`}
                                                                className="mt-4 block text-sm font-medium"
                                                            >
                                                                Reviewer note
                                                                <span className="ml-1 font-normal text-muted">
                                                                    (required to reject)
                                                                </span>
                                                            </label>
                                                            <textarea
                                                                id={`review-note-${submission.id}`}
                                                                value={note}
                                                                onChange={(event) => setNote(event.target.value)}
                                                                rows={3}
                                                                placeholder="Checks performed, discrepancies, or the reason for rejection."
                                                                className="mt-2 w-full rounded-2xl border border-border bg-card px-4 py-3 text-sm text-foreground outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/25"
                                                            />

                                                            {errors.notes && (
                                                                <p role="alert" className="mt-2 text-sm text-danger">
                                                                    {errors.notes}
                                                                </p>
                                                            )}
                                                            {errors.decision && (
                                                                <p role="alert" className="mt-2 text-sm text-danger">
                                                                    {errors.decision}
                                                                </p>
                                                            )}
                                                            {!errors.notes && note.length > 0 && note.trim().length < 5 && (
                                                                <p className="mt-2 text-xs text-muted">
                                                                    Add at least 5 characters to use this note for a
                                                                    rejection.
                                                                </p>
                                                            )}

                                                            <div className="mt-4 flex flex-wrap gap-2">
                                                                <Button
                                                                    size="sm"
                                                                    onClick={() =>
                                                                        submitReview(submission, 'verified')
                                                                    }
                                                                    disabled={processing}
                                                                >
                                                                    <ShieldCheck
                                                                        className="size-4"
                                                                        aria-hidden="true"
                                                                    />
                                                                    Verify submission
                                                                </Button>
                                                                <Button
                                                                    size="sm"
                                                                    variant="danger"
                                                                    onClick={() =>
                                                                        submitReview(submission, 'rejected')
                                                                    }
                                                                    disabled={
                                                                        processing || note.trim().length < 5
                                                                    }
                                                                >
                                                                    <X className="size-4" aria-hidden="true" />
                                                                    Reject
                                                                </Button>
                                                                <Button
                                                                    size="sm"
                                                                    variant="ghost"
                                                                    onClick={cancelReview}
                                                                    disabled={processing}
                                                                >
                                                                    Cancel
                                                                </Button>
                                                            </div>
                                                        </div>
                                                    </td>
                                                </tr>
                                            )}
                                        </Fragment>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}
            </section>
        </AppLayout>
    );
}
