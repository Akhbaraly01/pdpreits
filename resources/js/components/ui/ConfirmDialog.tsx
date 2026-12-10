import { Button } from '@/components/ui/Button';
import { AlertTriangle } from 'lucide-react';

type ConfirmDialogProps = {
    open: boolean;
    title: string;
    description: string;
    confirmLabel?: string;
    cancelLabel?: string;
    busy?: boolean;
    onCancel: () => void;
    onConfirm: () => void;
};

export function ConfirmDialog({
    open,
    title,
    description,
    confirmLabel = 'Confirm',
    cancelLabel = 'Cancel',
    busy = false,
    onCancel,
    onConfirm,
}: ConfirmDialogProps) {
    if (!open) return null;

    return (
        <div className="fixed inset-0 z-[60] flex items-center justify-center bg-black/40 p-4 backdrop-blur-sm" onClick={onCancel}>
            <div
                role="alertdialog"
                aria-modal="true"
                aria-label={title}
                className="glass-strong w-full max-w-md rounded-3xl p-6 shadow-xl"
                onClick={(e) => e.stopPropagation()}
            >
                <div className="flex items-start gap-3">
                    <span className="inline-flex size-11 shrink-0 items-center justify-center rounded-2xl bg-danger/10 text-danger">
                        <AlertTriangle className="size-5" aria-hidden="true" />
                    </span>
                    <div className="min-w-0">
                        <h3 className="text-lg font-semibold text-foreground">{title}</h3>
                        <p className="mt-1 text-sm leading-relaxed text-muted">{description}</p>
                    </div>
                </div>
                <div className="mt-6 flex flex-wrap justify-end gap-2">
                    <Button type="button" variant="secondary" size="sm" onClick={onCancel} disabled={busy}>
                        {cancelLabel}
                    </Button>
                    <Button type="button" variant="danger" size="sm" onClick={onConfirm} disabled={busy}>
                        {busy ? 'Working…' : confirmLabel}
                    </Button>
                </div>
            </div>
        </div>
    );
}
