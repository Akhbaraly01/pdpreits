import { useEffect, useState } from 'react';
import { ExternalLink, FileText, Trash2 } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { api, errorMessage } from '@/lib/api';

type Ec8Type = 'EC8A' | 'EC8B' | 'EC8C' | 'EC8D' | 'EC8E';

type Row = {
    id: number;
    ec8_type: string;
    election: string | null;
    scope_name: string | null;
    level: string | null;
    original_name: string;
    sha256: string;
    size_bytes: number;
    created_at: string | null;
    uploader: string | null;
    proof_url: string | null;
};

function sizeLabel(bytes: number): string {
    if (bytes >= 1024 * 1024) return `${(bytes / 1024 / 1024).toFixed(2)} MB`;
    if (bytes >= 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${bytes} B`;
}

/**
 * Recent EC8 uploads in the signed-in officer's scope, with a link to the
 * stored proof file. This closes the loop between an upload and its evidence.
 */
export function Ec8RecentUploads({ type }: { type: Ec8Type }) {
    const [rows, setRows] = useState<Row[]>([]);
    const [canManage, setCanManage] = useState(false);
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(true);
    const [reloadKey, setReloadKey] = useState(0);
    const [deletingId, setDeletingId] = useState<number | null>(null);

    useEffect(() => {
        let cancelled = false;
        setLoading(true);
        setError('');
        void (async () => {
            try {
                const response = await api.get<{ data: Row[]; can_manage: boolean }>(
                    `/admin/ec8/forms?type=${type}`,
                );
                if (!cancelled) {
                    setRows(response.data);
                    setCanManage(response.can_manage);
                }
            } catch (e) {
                if (!cancelled) setError(errorMessage(e, 'Failed to load recent uploads'));
            } finally {
                if (!cancelled) setLoading(false);
            }
        })();
        return () => {
            cancelled = true;
        };
    }, [type, reloadKey]);

    const handleDelete = async (row: Row) => {
        const label = row.scope_name ?? row.original_name;
        if (
            !window.confirm(
                `Remove ${type} form "${label}"? The assigned agent will be able to re-upload it.`,
            )
        ) {
            return;
        }

        setDeletingId(row.id);
        try {
            await api.del(`/admin/ec8/forms/${row.id}`, {});
            setReloadKey((key) => key + 1);
        } catch (e) {
            setError(errorMessage(e, 'Failed to remove upload'));
        } finally {
            setDeletingId(null);
        }
    };

    return (
        <div className="mt-6 glass-card rounded-3xl p-6 shadow-sm ring-1 ring-transparent">
            <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                <FileText className="h-4 w-4" aria-hidden="true" /> Recent {type} uploads
                <Badge tone="neutral" size="sm">
                    {rows.length}
                </Badge>
            </h2>

            {error && <p className="mt-3 text-sm text-danger">{error}</p>}
            {loading && <p className="mt-3 text-sm text-muted-foreground">Loading uploads…</p>}

            {!loading && !error && rows.length === 0 && (
                <p className="mt-3 text-sm text-muted-foreground">No {type} forms uploaded in your scope yet.</p>
            )}

            <ul className="mt-3 divide-y divide-border/50">
                {rows.map((row) => (
                    <li key={row.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                        <div className="min-w-0">
                            <p className="truncate text-sm font-medium text-foreground">
                                {row.scope_name ?? row.original_name}
                            </p>
                            <p className="truncate text-xs text-muted-foreground">
                                {[row.election, row.level, row.uploader].filter(Boolean).join(' · ')} ·{' '}
                                {sizeLabel(row.size_bytes)} · {row.created_at ? new Date(row.created_at).toLocaleString() : ''}
                            </p>
                            <p className="truncate font-mono text-[10px] text-muted-foreground">sha256 {row.sha256}</p>
                        </div>
                        <div className="flex items-center gap-2">
                            {row.proof_url ? (
                                <a
                                    href={row.proof_url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1 rounded-full border border-border px-2.5 py-1 text-xs font-semibold text-foreground transition hover:bg-foreground/5"
                                >
                                    <ExternalLink className="h-3 w-3" aria-hidden="true" /> View proof
                                </a>
                            ) : (
                                <Badge tone="warning" size="sm">
                                    Stored privately
                                </Badge>
                            )}
                            {canManage && (
                                <button
                                    type="button"
                                    onClick={() => void handleDelete(row)}
                                    disabled={deletingId === row.id}
                                    className="inline-flex items-center gap-1 rounded-full border border-danger/40 px-2.5 py-1 text-xs font-semibold text-danger transition hover:bg-danger/10 disabled:opacity-50"
                                >
                                    <Trash2 className="h-3 w-3" aria-hidden="true" />
                                    {deletingId === row.id ? 'Removing…' : 'Remove'}
                                </button>
                            )}
                        </div>
                    </li>
                ))}
            </ul>
        </div>
    );
}
