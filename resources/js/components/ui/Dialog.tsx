import { Button } from '@/components/ui/Button';

type DialogProps = {
    open: boolean;
    title: string;
    onClose: () => void;
    children: React.ReactNode;
    busy?: boolean;
};

export function Dialog({ open, title, onClose, children, busy = false }: DialogProps) {
    if (!open) return null;

    return (
        <div className="fixed inset-0 z-[60] flex items-center justify-center bg-black/40 p-4 backdrop-blur-sm" onClick={onClose}>
            <div
                role="alertdialog"
                aria-modal="true"
                aria-label={title}
                className="glass-strong w-full max-w-md rounded-3xl p-6 shadow-xl"
                onClick={(e) => e.stopPropagation()}
            >
                <h3 className="text-lg font-semibold text-foreground">{title}</h3>
                <div className="mt-4 space-y-4">{children}</div>
                <div className="mt-6 flex justify-end gap-2">
                    <Button type="button" variant="secondary" size="sm" onClick={onClose} disabled={busy}>
                        Cancel
                    </Button>
                </div>
            </div>
        </div>
    );
}
