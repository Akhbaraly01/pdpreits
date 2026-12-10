import { useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, X } from 'lucide-react';
import type { SharedProps } from '@/types';

type Toast = {
    id: number;
    kind: 'success' | 'error';
    text: string;
};

let nextToastId = 1;

/**
 * Global responsive toast stack for every return message (saves, submissions,
 * logins, uploads, reviews). Rendered by the public, app and console layouts;
 * auto-dismisses and can be closed manually on any device size.
 */
export function FlashMessages() {
    const { flash } = usePage<SharedProps>().props;
    const [toasts, setToasts] = useState<Toast[]>([]);
    const lastShown = useRef<string>('');

    useEffect(() => {
        const incoming: Omit<Toast, 'id'>[] = [];
        if (flash?.success) incoming.push({ kind: 'success', text: flash.success });
        if (flash?.error) incoming.push({ kind: 'error', text: flash.error });
        if (incoming.length === 0) return;

        const signature = incoming.map((toast) => `${toast.kind}:${toast.text}`).join('|');
        if (signature === lastShown.current) return;
        lastShown.current = signature;

        const created = incoming.map((toast) => ({ ...toast, id: nextToastId++ }));
        setToasts((current) => [...current, ...created]);

        const timer = window.setTimeout(() => {
            setToasts((current) => current.filter((toast) => !created.some((item) => item.id === toast.id)));
        }, 6000);
        return () => window.clearTimeout(timer);
    }, [flash?.success, flash?.error]);

    if (toasts.length === 0) {
        return null;
    }

    return (
        <div className="pointer-events-none fixed inset-x-4 bottom-4 z-[80] grid gap-2 sm:left-auto sm:right-4 sm:w-96" aria-live="polite">
            {toasts.map((toast) => (
                <div
                    key={toast.id}
                    role={toast.kind === 'error' ? 'alert' : 'status'}
                    className={`animate-toast-in glass-strong pointer-events-auto flex items-start gap-3 rounded-3xl px-4 py-3 shadow-2xl ${
                        toast.kind === 'success' ? 'border-success/30' : 'border-danger/30'
                    }`}
                >
                    {toast.kind === 'success' ? (
                        <CheckCircle2 className="mt-0.5 size-5 shrink-0 text-success" aria-hidden="true" />
                    ) : (
                        <AlertTriangle className="mt-0.5 size-5 shrink-0 text-danger" aria-hidden="true" />
                    )}
                    <p className={`min-w-0 flex-1 text-sm font-medium ${toast.kind === 'success' ? 'text-success' : 'text-danger'}`}>
                        {toast.text}
                    </p>
                    <button
                        type="button"
                        aria-label="Dismiss message"
                        onClick={() => setToasts((current) => current.filter((item) => item.id !== toast.id))}
                        className="btn-3d grid size-7 shrink-0 place-items-center rounded-full border border-border/60 bg-card/70 text-muted backdrop-blur-md transition hover:text-foreground"
                    >
                        <X className="size-3.5" aria-hidden="true" />
                    </button>
                </div>
            ))}
        </div>
    );
}
