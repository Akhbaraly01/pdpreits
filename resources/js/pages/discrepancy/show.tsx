import { Head, router, useForm } from '@inertiajs/react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { PublicLayout } from '@/layouts/PublicLayout';
import { FileText, ShieldCheck, Trash2, Upload } from 'lucide-react';
import { useState, type FormEvent } from 'react';

type EvidenceFile = {
  path: string;
  name: string;
};

type DiscrepancyReport = {
  id: number;
  reference: string;
  election: { name: string; slug: string } | null;
  polling_unit: { name: string; code: string } | null;
  ward: { name: string; code: string } | null;
  lga: { name: string; code: string } | null;
  state: { name: string; code: string } | null;
  reported_by: { name: string | null; email: string | null } | null;
  reported_by_name: string | null;
  reported_by_email: string | null;
  description: string | null;
  agent_reported_votes: Record<string, number> | null;
  inec_reported_votes: Record<string, number> | null;
  evidence_files: EvidenceFile[];
  status: string;
  status_label: string;
  resolution: string | null;
  resolution_label: string | null;
  reviewed_by: { name: string | null } | null;
  reviewed_at: string | null;
  review_notes: string | null;
  created_at: string;
  can_review: boolean;
  can_delete: boolean;
};

type Props = {
  report: DiscrepancyReport;
};

const statusTone: Record<string, 'primary' | 'success' | 'warning' | 'danger'> = {
  pending: 'warning',
  under_review: 'primary',
  confirmed: 'success',
  dismissed: 'danger',
  partially_confirmed: 'warning',
};

const resolutionTone: Record<string, 'success' | 'warning' | 'danger' | 'neutral'> = {
  confirmed: 'success',
  dismissed: 'neutral',
  partially_confirmed: 'warning',
};

const statusOptions = [
  { value: 'pending', label: 'Pending' },
  { value: 'under_review', label: 'Under review' },
  { value: 'confirmed', label: 'Confirmed' },
  { value: 'dismissed', label: 'Dismissed' },
  { value: 'partially_confirmed', label: 'Partially confirmed' },
];

const resolutionOptions = [
  { value: '', label: 'No resolution' },
  { value: 'confirmed', label: 'Confirmed' },
  { value: 'dismissed', label: 'Dismissed' },
  { value: 'partially_confirmed', label: 'Partially confirmed' },
];

const numberFormatter = new Intl.NumberFormat('en-NG');

export default function DiscrepancyShow({ report }: Props) {
  const [confirmDeleteOpen, setConfirmDeleteOpen] = useState(false);
  const form = useForm({
    status: report.status,
    resolution: report.resolution ?? '',
    review_notes: report.review_notes ?? '',
  });

  const submitReview = (event: FormEvent) => {
    event.preventDefault();
    form.put(`/discrepancies/${report.reference}`, { preserveScroll: true });
  };

  const deleteReport = () => {
    setConfirmDeleteOpen(true);
  };

  const performDelete = () => {
    setConfirmDeleteOpen(false);
    router.delete(`/discrepancies/${report.reference}`, { preserveScroll: true });
  };

  return (
    <PublicLayout>
      <Head title={`Review ${report.reference}`} />

      <div className="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
          <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted">Discrepancy Report</p>
          <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">{report.reference}</h1>
          <p className="mt-1 text-sm text-muted">{report.description}</p>
        </div>
        <div className="flex items-end gap-2">
          <Badge tone={statusTone[report.status] ?? 'neutral'}>{report.status_label}</Badge>
          <Badge tone={resolutionTone[report.resolution ?? 'neutral'] ?? 'neutral'}>
            {report.resolution_label ?? 'No resolution'}
          </Badge>
        </div>
      </div>

      <div className="mb-8 grid gap-6 md:grid-cols-3">
        <div className="glass col-span-3 rounded-3xl p-5 md:col-span-1">
          <p className="text-sm font-medium text-muted">Election</p>
          <p className="mt-1 text-lg font-semibold">{report.election?.name}</p>
          <p className="mt-1 text-xs text-muted">{report.election?.slug}</p>
        </div>
        <div className="glass col-span-3 rounded-3xl p-5 md:col-span-1">
          <p className="text-sm font-medium text-muted">Polling Unit</p>
          <p className="mt-1 text-lg font-semibold">{report.polling_unit?.name}</p>
          <p className="mt-1 font-mono text-xs text-muted">{report.polling_unit?.code}</p>
        </div>
        <div className="glass col-span-3 rounded-3xl p-5 md:col-span-1">
          <p className="text-sm font-medium text-muted">Ward</p>
          <p className="mt-1 text-lg font-semibold">{report.ward?.name}</p>
          <p className="mt-1 font-mono text-xs text-muted">{report.ward?.code}</p>
        </div>
        <div className="glass col-span-3 rounded-3xl p-5 md:col-span-1">
          <p className="text-sm font-medium text-muted">LGA</p>
          <p className="mt-1 text-lg font-semibold">{report.lga?.name}</p>
          <p className="mt-1 font-mono text-xs text-muted">{report.lga?.code}</p>
        </div>
        <div className="glass col-span-3 rounded-3xl p-5 md:col-span-1">
          <p className="text-sm font-medium text-muted">State</p>
          <p className="mt-1 text-lg font-semibold">{report.state?.name}</p>
          <p className="mt-1 font-mono text-xs text-muted">{report.state?.code}</p>
        </div>
        <div className="glass col-span-3 rounded-3xl p-5 md:col-span-1">
          <p className="text-sm font-medium text-muted">Reported By</p>
          <p className="mt-1 text-lg font-semibold">{report.reported_by_name ?? 'Anonymous'}</p>
          <p className="mt-1 text-xs text-muted">{report.reported_by_email}</p>
        </div>
      </div>

      <div className="glass mb-8 rounded-3xl p-6">
        <h2 className="mb-4 text-lg font-semibold">Vote Comparison</h2>
        <div className="overflow-x-auto rounded-2xl border border-border bg-card">
          <table className="w-full min-w-[560px] text-left text-sm">
            <thead className="bg-foreground/[0.02]">
              <tr>
                <th className="px-5 py-3 font-medium text-muted">Party</th>
                <th className="px-5 py-3 text-right font-medium text-muted">Agent Votes</th>
                <th className="px-5 py-3 text-right font-medium text-muted">INEC Votes</th>
                <th className="px-5 py-3 text-right font-medium text-muted">Difference</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border/50">
              {report.agent_reported_votes ? Object.entries(report.agent_reported_votes).map(([party, votes]) => {
                const inecVotes = report.inec_reported_votes?.[party] ?? 0;
                const diff = votes - inecVotes;
                return (
                  <tr key={party} className="hover:bg-foreground/[0.025]">
                    <td className="px-5 py-3 font-medium">{party}</td>
                    <td className="px-5 py-3 text-right text-sm tabular-nums text-muted">{numberFormatter.format(votes)}</td>
                    <td className="px-5 py-3 text-right text-sm tabular-nums text-muted">{numberFormatter.format(inecVotes)}</td>
                    <td className="px-5 py-3 text-right text-sm tabular-nums text-muted">
                      {diff >= 0 ? '+' : ''}
                      {numberFormatter.format(diff)}
                    </td>
                  </tr>
                );
              }) : (
                <tr>
                  <td colSpan={4} className="px-5 py-8 text-center text-sm text-muted">No vote data reported.</td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </div>

      {report.evidence_files.length > 0 && (
        <div className="glass mb-8 rounded-3xl p-6">
          <h2 className="mb-4 text-lg font-semibold">Evidence Files</h2>
          <div className="space-y-2">
            {report.evidence_files.map((file) => (
              <div key={file.path} className="flex items-center justify-between glass-card rounded-3xl px-4 py-3">
                <div className="flex items-center gap-3">
                  <Upload className="size-4 text-muted" aria-hidden="true" />
                  <div>
                    <div className="text-sm font-medium">{file.name}</div>
                    <div className="font-mono text-xs text-muted">{file.path}</div>
                  </div>
                </div>
                <ShieldCheck className="size-4 text-muted" aria-hidden="true" />
              </div>
            ))}
          </div>
        </div>
      )}

      <div className="mb-8 rounded-3xl border border-primary/10 bg-primary/5 p-6">
        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
          <h2 className="text-lg font-semibold">Review Decision</h2>
          {report.can_delete && (
            <Button variant="danger" size="sm" onClick={deleteReport}>
              <Trash2 className="size-4" aria-hidden="true" />
              Delete report
            </Button>
          )}
        </div>

        <div className="mb-5 grid gap-3 text-sm md:grid-cols-2">
          <div className="flex flex-col">
            <span className="text-xs text-muted">Current Status</span>
            <span className="font-mono font-semibold">{report.status_label}</span>
          </div>
          <div className="flex flex-col">
            <span className="text-xs text-muted">Current Resolution</span>
            <span className="font-mono font-semibold">{report.resolution_label ?? 'No resolution'}</span>
          </div>
          {report.reviewed_by && (
            <div className="flex flex-col">
              <span className="text-xs text-muted">Reviewed By</span>
              <span>{report.reviewed_by.name}</span>
            </div>
          )}
          {report.reviewed_at && (
            <div className="flex flex-col">
              <span className="text-xs text-muted">Reviewed At</span>
              <span>{new Date(report.reviewed_at).toLocaleString('en-NG')}</span>
            </div>
          )}
          {report.review_notes && (
            <div className="flex flex-col md:col-span-2">
              <span className="text-xs text-muted">Review Notes</span>
              <span>{report.review_notes}</span>
            </div>
          )}
        </div>

        {report.can_review ? (
          <form onSubmit={submitReview} className="grid gap-4 border-t border-border/60 pt-5">
            <div className="grid gap-4 md:grid-cols-2">
              <label className="block">
                <span className="mb-1 block text-sm font-medium">Status</span>
                <select
                  value={form.data.status}
                  onChange={(event) => form.setData('status', event.target.value)}
                  className="h-11 w-full glass-card rounded-3xl px-3 text-sm"
                >
                  {statusOptions.map((option) => (
                    <option key={option.value} value={option.value}>
                      {option.label}
                    </option>
                  ))}
                </select>
                {form.errors.status && <p className="mt-1 text-sm text-danger">{form.errors.status}</p>}
              </label>

              <label className="block">
                <span className="mb-1 block text-sm font-medium">Resolution</span>
                <select
                  value={form.data.resolution}
                  onChange={(event) => form.setData('resolution', event.target.value)}
                  className="h-11 w-full glass-card rounded-3xl px-3 text-sm"
                >
                  {resolutionOptions.map((option) => (
                    <option key={option.value} value={option.value}>
                      {option.label}
                    </option>
                  ))}
                </select>
                {form.errors.resolution && <p className="mt-1 text-sm text-danger">{form.errors.resolution}</p>}
              </label>
            </div>

            <label className="block">
              <span className="mb-1 block text-sm font-medium">Review notes</span>
              <textarea
                value={form.data.review_notes}
                onChange={(event) => form.setData('review_notes', event.target.value)}
                rows={4}
                maxLength={5000}
                className="w-full glass-card rounded-3xl px-3 py-2 text-sm"
                placeholder="Explain the decision, what evidence was checked, and any follow-up needed."
              />
              {form.errors.review_notes && <p className="mt-1 text-sm text-danger">{form.errors.review_notes}</p>}
            </label>

            <div className="flex flex-wrap items-center gap-3">
              <Button type="submit" disabled={form.processing}>
                <FileText className="size-4" aria-hidden="true" />
                Save review
              </Button>
              <p className="text-xs text-muted">
                Reviewer actions are audit-logged with your user account and timestamp.
              </p>
            </div>
          </form>
        ) : (
          <p className="border-t border-border/60 pt-5 text-sm text-muted">
            Sign in with a verifier or administrator account to record a review decision.
          </p>
        )}
      </div>

      <ConfirmDialog
        open={confirmDeleteOpen}
        title={`Delete ${report.reference}?`}
        description="This permanently deletes the discrepancy report and its evidence links. This cannot be undone."
        confirmLabel="Delete report"
        onCancel={() => setConfirmDeleteOpen(false)}
        onConfirm={performDelete}
      />
    </PublicLayout>
  );
}
