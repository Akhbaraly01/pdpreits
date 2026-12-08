import { usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2 } from 'lucide-react';
import type { SharedProps } from '@/types';

export function FlashMessages() {
    const { flash } = usePage<SharedProps>().props;

    if (!flash.success && !flash.error) {
        return null;
    }

    return (
        <div className="container-page mt-4 grid gap-2" aria-live="polite">
            {flash.success && (
                <div
                    role="status"
                    className="flex items-start gap-3 rounded-2xl border border-success/25 bg-success/10 px-4 py-3 text-sm text-success"
                >
                    <CheckCircle2 className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    <p>{flash.success}</p>
                </div>
            )}
            {flash.error && (
                <div
                    role="alert"
                    className="flex items-start gap-3 rounded-2xl border border-danger/25 bg-danger/10 px-4 py-3 text-sm text-danger"
                >
                    <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    <p>{flash.error}</p>
                </div>
            )}
        </div>
    );
}
