import { Head, Link, router, usePage } from '@inertiajs/react';
import { Badge } from '@/components/ui/Badge';
import { Button, buttonStyles } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { PublicLayout } from '@/layouts/PublicLayout';
import { ArrowRight, Plus, FileText, Search, ClipboardList, FileCheck2, ShieldCheck } from 'lucide-react';

type DiscrepancyReport = {
  id: number;
  reference: string;
  election: string | null;
  polling_unit: string | null;
  ward: { name: string; code: string } | null;
  lga: { name: string; code: string } | null;
  state: { name: string; code: string } | null;
  reported_by: string | null;
  reported_by_name: string | null;
  reported_by_email: string | null;
  description: string | null;
  agent_reported_votes: Record<string, number> | null;
  inec_reported_votes: Record<string, number> | null;
  evidence_files: Array<{
    id: number;
    original_name: string;
    mime_type: string;
    size: number;
    sha256: string;
    captured_at: string | null;
    is_public: boolean;
    uploader: string | null;
  }>;
  status: string;
  status_label: string;
  resolution: string | null;
  resolution_label: string | null;
  reviewed_by: { name: string | null } | null;
  reviewed_at: string | null;
  review_notes: string | null;
  created_at: string;
};

type Props = {
  reports: {
    data: DiscrepancyReport[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
  };
  statuses: { value: string; label: string }[];
  resolutions: { value: string; label: string }[];
  filters: {
    status: string;
    resolution: string;
    search: string;
  };
};

const statusTone: Record<string, 'primary' | 'success' | 'warning' | 'danger'> = {
  pending: 'warning',
  under_review: 'primary',
  confirmed: 'success',
  dismissed: 'danger',
  partially_confirmed: 'warning',
};

const resolutionTone: Record<string, 'primary' | 'success' | 'warning' | 'danger' | 'neutral'> = {
  confirmed: 'success',
  dismissed: 'neutral',
  partially_confirmed: 'warning',
};

const numberFormatter = new Intl.NumberFormat('en-NG');

export default function DiscrepancyIndex({ reports, statuses, resolutions, filters }: Props) {
  const url = usePage().url;
  const urlObj = new URL(url, window.location.origin);

  const handleFilterChange = (key: string, value: string) => {
    if (value) {
      urlObj.searchParams.set(key, value);
    } else {
      urlObj.searchParams.delete(key);
    }
    router.get(urlObj.pathname, Object.fromEntries(urlObj.searchParams.entries()), {
      preserveScroll: true,
    });
  };

  return (
    <PublicLayout>
      <Head title="Discrepancy Reports" />

      <div className="mb-6 flex items-center justify-between">
        <div>
          <p className="text-sm font-medium uppercase tracking-[0.2em] text-muted">
            Discrepancy Reports
          </p>
          <h1 className="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
            Discrepancy Reports
          </h1>
          <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted">
            Report discrepancies between agent-reported and INEC-reported results.
          </p>
        </div>
        <Link href="/discrepancies/create" className={buttonStyles('primary')}>
          <Plus className="size-4" aria-hidden="true" />
          Report Discrepancy
        </Link>
      </div>

      <div className="flex flex-wrap items-end justify-between gap-3 mb-6">
        <div className="flex items-center gap-2">
          <FileText className="size-4 text-muted" />
          <Input
            placeholder="Search reports..."
            value={filters.search || ''}
            onChange={(e) => {
              const params = new URLSearchParams(urlObj.searchParams);
              if (e.target.value) {
                params.set('search', e.target.value);
              } else {
                params.delete('search');
              }
              router.get(urlObj.pathname, Object.fromEntries(params.entries()), {
                preserveScroll: true,
              });
            }}
            className="w-64"
          />
        </div>
        <div className="flex items-center gap-2">
          <select
            value={filters.status}
            onChange={(e) => handleFilterChange('status', e.target.value)}
            className="rounded-xl border border-border bg-card px-3 py-2 text-sm text-foreground outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/25"
          >
            <option value="">All Statuses</option>
            {statuses.map((s) => (
              <option key={s.value} value={s.value}>
                {s.label}
              </option>
            ))}
          </select>
        </div>
        <div className="flex items-center gap-2">
          <select
            value={filters.resolution}
            onChange={(e) => handleFilterChange('resolution', e.target.value)}
            className="rounded-xl border border-border bg-card px-3 py-2 text-sm text-foreground outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/25"
          >
            <option value="">All Resolutions</option>
            {resolutions.map((s) => (
              <option key={s.value} value={s.value}>
                {s.label}
              </option>
            ))}
          </select>
        </div>
      </div>

      {reports.data.length === 0 ? (
        <div className="glass rounded-3xl p-10 text-center">
          <ClipboardList className="mx-auto size-10 text-muted" aria-hidden="true" />
          <h3 className="mt-4 text-base font-semibold">No discrepancy reports found.</h3>
          <p className="mx-auto mt-2 max-w-md text-sm leading-relaxed text-muted">
            Reports will appear here as agents and citizens submit discrepancies.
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
                <th className="px-5 py-3 font-medium text-muted text-right">Agent Votes</th>
                <th className="px-5 py-3 font-medium text-muted text-right">INEC Votes</th>
                <th className="px-5 py-3 font-medium text-muted">Status</th>
                <th className="px-5 py-3 font-medium text-muted">Resolution</th>
                <th className="px-5 py-3 font-medium text-muted">Reported</th>
                <th className="px-5 py-3 font-medium text-muted">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border/50">
              {reports.data.map((r) => (
                <tr key={r.id} className="hover:bg-foreground/[0.025]">
                  <td className="px-5 py-3 font-mono text-xs">{r.reference}</td>
                  <td className="px-5 py-3">{r.election}</td>
                  <td className="px-5 py-3 text-sm text-muted">{r.polling_unit}</td>
                  <td className="px-5 py-3 text-right tabular-nums text-sm text-muted">
                    {r.agent_reported_votes ? Object.values(r.agent_reported_votes).reduce((a: number, b: number) => a + b, 0) : 0}
                  </td>
                  <td className="px-5 py-3 text-right tabular-nums text-sm text-muted">
                    {r.inec_reported_votes ? Object.values(r.inec_reported_votes).reduce((a: number, b: number) => a + b, 0) : 0}
                  </td>
                  <td className="px-5 py-3">
                    <Badge tone={statusTone[r.status] ?? 'neutral'} size="sm">
                      {r.status_label}
                    </Badge>
                  </td>
                  <td className="px-5 py-3">
                    <Badge tone={resolutionTone[r.resolution ?? 'neutral'] ?? 'neutral'} size="sm">
                      {r.resolution_label ?? '—'}
                    </Badge>
                  </td>
                  <td className="px-5 py-3 text-sm text-muted">
                    {new Date(r.created_at).toLocaleString('en-NG')}
                  </td>
                  <td className="px-5 py-3">
                    <Link
                      href={`/discrepancies/${r.reference}`}
                      className="text-sm text-primary hover:underline"
                    >
                      View <ArrowRight className="ml-1 size-3.5" />
                    </Link>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>

          {reports.last_page > 1 && (
            <div className="mt-6 flex items-center justify-between">
              <p className="text-sm text-muted">
                Showing {reports.from} to {reports.to} of {reports.total} reports
              </p>
              <div className="flex gap-2">
                {reports.current_page > 1 && (
                  <Button
                    size="sm"
                    onClick={() => {
                      const params = Object.fromEntries(urlObj.searchParams.entries());
                      params['page'] = String(reports.current_page - 1);
                      router.get(urlObj.pathname, params, { preserveScroll: true });
                    }}
                  >
                    ← Previous
                  </Button>
                )}
                {reports.current_page < reports.last_page && (
                  <Button
                    size="sm"
                    onClick={() => {
                      const params = Object.fromEntries(urlObj.searchParams.entries());
                      params['page'] = String(reports.current_page + 1);
                      router.get(urlObj.pathname, params, { preserveScroll: true });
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
