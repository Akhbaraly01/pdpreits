import { Head, Link, router, usePage } from '@inertiajs/react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { PublicLayout } from '@/layouts/PublicLayout';
import { ArrowRight, RefreshCw } from 'lucide-react';

type Submission = {
    id: number;
    reference: string;
    election: string | null;
    polling_unit: string | null;
    polling_unit_code: string | null;
    status: string;
    status_label: string;
    total_valid_votes: number | null;
    rejected_votes: number | null;
    accredited_voters: number | null;
    reported_at: string | null;
    is_demo: boolean;
    latest_review: {
        decision: string;
        reviewer: string | null;
        reviewed_at: string | null;
        notes: string | null;
    } | null;
};

type StatusOption = {
    value: string;
    label: string;
};

type Props = {
    submissions: {
        data: Submission[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    statuses: StatusOption[];
    selectedStatus: string;
};

const statusTone: Record<string, 'primary' | 'success' | 'warning' | 'neutral' | 'danger'> = {
    pending: 'warning',
    under_review: 'primary',
    verified: 'success',
    rejected: 'danger',
};

const numberFormatter = new Intl.NumberFormat('en-NG');

export default function SubmissionIndex({ submissions, statuses, selectedStatus }: Props) {
    const { url } = usePage();

    const urlObj = new URL(url, window.location.origin);
    const statusFilterParams = new URLSearchParams(urlObj.searchParams);
    if (selectedStatus !== 'all') {
        statusFilterParams.set('status', selectedStatus);
    } else {
        statusFilterParams.delete('status');
    }

    const updateStatusFilter = (val: string) => {
        if (val === 'all') {
            statusFilterParams.delete('status');
        } else {
            statusFilterParams.set('status', val);
        }
        const params = Object.fromEntries(statusFilterParams.entries());
        router.get(url, params, { preserveScroll: true });
    };

    return (
        <PublicLayout>
            <Head title="My Submissions" />

            <div className="mb-6">
                <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted">
                    Result Submissions
                </p>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                    My Submissions
                </h1>
                <p className="mt-2 text-sm text-muted">
                    View and track your polling-unit result submissions and their verification status.
                </p>
            </div>

            <div className="flex flex-wrap items-end justify-between gap-3 mb-6">
                <div>
                    <Link
                        href="/submission/create"
                    >
                        <Button>
                            <PlusIcon className="size-4" aria-hidden="true" />
                            New Submission
                        </Button>
                    </Link>
                </div>
                <div className="flex items-center gap-2">
                    <span className="text-sm text-muted">Filter by status:</span>
                    <select
                        value={selectedStatus}
                        onChange={(e) => updateStatusFilter(e.target.value)}
                        className="rounded-xl border border-border bg-card px-3 py-2 text-sm text-foreground outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/25"
                    >
                        <option value="all">All Statuses</option>
                        {statuses.map((s) => (
                            <option key={s.value} value={s.value}>
                                {s.label}
                            </option>
                        ))}
                    </select>
                </div>
            </div>

            {submissions.data.length === 0 ? (
                <div className="glass rounded-3xl p-10 text-center">
                    <RefreshCw className="mx-auto size-10 text-muted" aria-hidden="true" />
                    <h3 className="mt-4 text-base font-semibold">No submissions yet</h3>
                    <p className="mx-auto mt-2 max-w-md text-sm leading-relaxed text-muted">
                        You haven't submitted any polling-unit results yet. Start by selecting an
                        election and polling unit.
                    </p>
                </div>
            ) : (
                <div className="overflow-x-auto rounded-3xl border border-border bg-card">
                    <table className="w-full min-w-[720px] text-left text-sm">
                        <thead className="bg-foreground/[0.02]">
                            <tr>
                                <th className="px-5 py-3 font-medium text-muted">Reference</th>
                                <th className="px-5 py-3 font-medium text-muted">Election</th>
                                <th className="px-5 py-3 font-medium text-muted">Polling Unit</th>
                                <th className="px-5 py-3 font-medium text-muted text-right">
                                    Valid Votes
                                </th>
                                <th className="px-5 py-3 font-medium text-muted">Status</th>
                                <th className="px-5 py-3 font-medium text-muted">Review</th>
                                <th className="px-5 py-3 font-medium text-muted">Reported</th>
                                <th className="px-5 py-3 font-medium text-muted">View</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border/50">
                            {submissions.data.map((s) => (
                                <tr key={s.id} className="hover:bg-foreground/[0.025]">
                                    <td className="px-5 py-3 font-mono text-xs">
                                        {s.reference}
                                    </td>
                                    <td className="px-5 py-3">{s.election ?? '—'}</td>
                                    <td className="px-5 py-3">
                                        {s.polling_unit ?? '—'}
                                        <br />
                                        <span className="text-xs text-muted font-mono">
                                            {s.polling_unit_code ?? '—'}
                                        </span>
                                    </td>
                                    <td className="px-5 py-3 text-right tabular-nums text-muted">
                                        {s.total_valid_votes !== null
                                            ? numberFormatter.format(s.total_valid_votes)
                                            : '—'}
                                    </td>
                                    <td className="px-5 py-3">
                                        <Badge tone={statusTone[s.status] ?? 'neutral'}>
                                            {s.status_label}
                                        </Badge>
                                    </td>
                                    <td className="px-5 py-3">
                                        {s.latest_review ? (
                                            <div className="flex items-center gap-2">
                                                <Badge
                                                    tone={
                                                        s.latest_review.decision === 'verified'
                                                            ? 'success'
                                                            : s.latest_review.decision === 'rejected'
                                                            ? 'danger'
                                                            : 'warning'
                                                    }
                                                >
                                                    {s.latest_review.decision}
                                                </Badge>
                                                <span className="text-xs text-muted">
                                                    by {s.latest_review.reviewer ?? '—'}
                                                </span>
                                            </div>
                                        ) : (
                                            <span className="text-muted">—</span>
                                        )}
                                    </td>
                                    <td className="px-5 py-3 text-muted">
                                        {s.reported_at
                                            ? new Date(s.reported_at).toLocaleString('en-NG')
                                            : '—'}
                                    </td>
                                    <td className="px-5 py-3">
                                        <Link
                                            href={`/submission/${s.id}`}
                                            className="text-primary hover:underline text-sm"
                                        >
                                            View <ArrowRight className="ml-1 size-3.5" />
                                        </Link>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>

                    {submissions.last_page > 1 && (
                        <div className="mt-6 flex items-center justify-between">
                            <p className="text-sm text-muted">
                                Showing {submissions.from} to {submissions.to} of{' '}
                                {submissions.total} submissions
                            </p>
                            <div className="flex gap-2">
                                {submissions.current_page > 1 && (
                                    <Button
                                        size="sm"
                                        onClick={() => {
                                            const nextParams = Object.fromEntries(statusFilterParams.entries());
                                            nextParams['page'] = String(submissions.current_page - 1);
                                            router.get(url, nextParams, { preserveScroll: true });
                                        }}
                                    >
                                        ← Previous
                                    </Button>
                                )}
                                {submissions.current_page < submissions.last_page && (
                                    <Button
                                        size="sm"
                                        onClick={() => {
                                            const nextParams = Object.fromEntries(statusFilterParams.entries());
                                            nextParams['page'] = String(submissions.current_page + 1);
                                            router.get(url, nextParams, { preserveScroll: true });
                                        }}
                                    >
                                        Next →
                                    </Button>
                                )}
                            </div>
                        </div>
                    )}
                </div>
            )}
        </PublicLayout>
    );
}

function PlusIcon({ className }: { className?: string }) {
    return (
        <svg
            className={className}
            xmlns="http://www.w3.org/2000/svg"
            width="24"
            height="24"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2"
            strokeLinecap="round"
            strokeLinejoin="round"
        >
            <line x1="12" y1="5" x2="12" y2="19" />
            <line x1="5" y1="12" x2="19" y2="12" />
        </svg>
    );
}
