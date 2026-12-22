import { useEffect, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { Bell, CheckCircle2, AlertTriangle, Clock } from 'lucide-react';
import type { NotificationItem, SharedProps } from '@/types';

const storageKey = 'apm-reits-dismissed-notifications';

function loadDismissed(): string[] {
    try {
        const raw = window.localStorage.getItem(storageKey);
        const parsed = raw ? JSON.parse(raw) : [];
        return Array.isArray(parsed) ? parsed.filter((id): id is string => typeof id === 'string') : [];
    } catch {
        return [];
    }
}

function relativeTime(iso: string | null): string {
    if (!iso) return '';
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return '';
    const seconds = Math.max(0, Math.floor((Date.now() - date.getTime()) / 1000));
    if (seconds < 60) return 'Just now';
    const minutes = Math.floor(seconds / 60);
    if (minutes < 60) return `${minutes} min ago`;
    const hours = Math.floor(minutes / 60);
    if (hours < 24) return `${hours} hour${hours === 1 ? '' : 's'} ago`;
    return date.toLocaleDateString(undefined, { dateStyle: 'medium' });
}

export function NotificationBell() {
    const { props } = usePage<SharedProps>();
    const items = props.notifications ?? [];
    const [open, setOpen] = useState(false);
    const [dismissed, setDismissed] = useState<string[]>([]);

    useEffect(() => {
        setDismissed(loadDismissed());
    }, []);

    const visible = items.filter((item) => !dismissed.includes(item.id));
    const unreadCount = visible.length;

    const dismiss = (ids: string[]) => {
        setDismissed((current) => {
            const next = Array.from(new Set([...current, ...ids]));
            try {
                window.localStorage.setItem(storageKey, JSON.stringify(next));
            } catch {
                // Storage unavailable (private mode): dismissal lasts this session only.
            }
            return next;
        });
    };

    return (
        <div className="relative">
            <button
                type="button"
                onClick={() => setOpen(!open)}
                className="btn-3d relative -m-1.5 flex h-9 w-9 items-center justify-center rounded-full border border-border/60 bg-card/70 p-1.5 text-foreground backdrop-blur-md hover:bg-card"
                aria-label="Notifications"
                aria-expanded={open}
            >
                <Bell className="h-5 w-5" />
                {unreadCount > 0 && (
                    <span className="absolute -right-0.5 -top-0.5 inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-danger px-1 text-[10px] font-bold text-white shadow">
                        {unreadCount}
                    </span>
                )}
            </button>

            {open && (
                <div className="glass-strong absolute right-0 z-20 mt-2 w-80 origin-top-right rounded-3xl py-1 shadow-xl">
                    <div className="flex items-center justify-between border-b border-border/60 px-4 py-2">
                        <p className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Notifications</p>
                        {unreadCount > 0 && (
                            <button
                                type="button"
                                onClick={() => dismiss(visible.map((item) => item.id))}
                                className="text-xs font-medium text-primary underline-offset-2 hover:underline"
                            >
                                Mark all as read
                            </button>
                        )}
                    </div>
                    <div className="max-h-96 divide-y divide-border/60 overflow-y-auto">
                        {visible.length === 0 ? (
                            <div className="px-4 py-6 text-center text-sm text-muted-foreground">
                                <CheckCircle2 className="mx-auto mb-2 h-6 w-6 text-success" aria-hidden="true" />
                                You&apos;re all caught up. No pending election work right now.
                            </div>
                        ) : (
                            visible.map((n: NotificationItem) => (
                                <Link
                                    key={n.id}
                                    href={n.href}
                                    onClick={() => dismiss([n.id])}
                                    className="flex items-start gap-3 px-4 py-3 transition hover:bg-muted/50"
                                >
                                    <span className="mt-0.5 shrink-0">
                                        {n.type === 'warning' || n.type === 'error' ? (
                                            <AlertTriangle className={`h-4 w-4 ${n.type === 'error' ? 'text-danger' : 'text-warning'}`} />
                                        ) : n.type === 'success' ? (
                                            <CheckCircle2 className="h-4 w-4 text-success" />
                                        ) : (
                                            <Bell className="h-4 w-4 text-primary" />
                                        )}
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate text-sm font-medium text-foreground">{n.title}</span>
                                        <span className="block truncate text-xs text-muted-foreground">{n.description}</span>
                                        <span className="mt-0.5 block text-[10px] text-muted-foreground">{relativeTime(n.time)}</span>
                                    </span>
                                </Link>
                            ))
                        )}
                    </div>
                    <div className="border-t border-border/60 px-4 py-2">
                        <Link
                            href="/admin/submissions"
                            onClick={() => setOpen(false)}
                            className="flex w-full items-center justify-center gap-2 rounded-xl px-4 py-2 text-sm font-medium text-primary transition hover:bg-primary/10"
                        >
                            <Clock className="h-4 w-4" />
                            Open the review queue
                        </Link>
                    </div>
                </div>
            )}
        </div>
    );
}
