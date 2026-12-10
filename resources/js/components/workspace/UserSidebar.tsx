import { useEffect, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import {
    ClipboardList,
    Eye,
    FileCheck,
    FileText,
    Home,
    LogOut,
    Map,
    MapPin,
    Menu,
    Radio,
    ShieldCheck,
    Upload,
    Vote,
    X,
} from 'lucide-react';
import { adminNavigation, matchesNavPath } from '@/config/consoleNavigation';
import type { SharedProps } from '@/types';

/**
 * Top-left workspace sidebar, available on every page for signed-in users.
 *
 * Shows only what the user's granted permissions and assigned geography
 * allow: PU agents see their own polling-unit tasks, ward agents also see
 * ward collation and reviews for their ward, LGA agents their LGA, state
 * agents their whole state, and national admins the full console. Server
 * middleware remains the authority; this navigation is UX only.
 */
export function UserSidebar() {
    const page = usePage<SharedProps>();
    const user = page.props.auth.user;
    const workspace = page.props.workspace;
    const [open, setOpen] = useState(false);
    const currentPath = page.url.split('?')[0];

    useEffect(() => {
        if (!open) return;
        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') setOpen(false);
        };
        document.addEventListener('keydown', onKey);
        return () => {
            document.body.style.overflow = previousOverflow;
            document.removeEventListener('keydown', onKey);
        };
    }, [open]);

    useEffect(() => {
        setOpen(false);
    }, [page.url]);

    if (!user) {
        return null;
    }

    const permissions = user.permissions ?? [];
    const can = (permission: string) => user.is_super_admin || permissions.includes(permission) || permissions.includes('*');
    const level = user.scope?.level ?? null;

    const submitLabel =
        level === 'ward'
            ? 'Submit PU result (my ward)'
            : level === 'lga'
              ? 'Submit PU result (my LGA)'
              : level === 'state'
                ? 'Submit PU result (my state)'
                : 'Submit my PU result';

    const reviewLabel =
        level === 'ward'
            ? 'Review PU reports (my ward)'
            : level === 'lga'
              ? 'Review PU reports (my LGA)'
              : level === 'state'
                ? 'Review PU reports (my state)'
                : level === 'polling_unit'
                  ? 'Review reports (my PU)'
                  : 'Review submissions';

    const myTasks = [
        can('submissions.submissions.create') && { label: submitLabel, href: '/submission/create', icon: Radio },
        { label: 'My submissions', href: '/submission', icon: ClipboardList },
        can('evidence.evidence.upload') && { label: 'Upload EC8A evidence', href: '/evidence/upload', icon: Upload },
        can('polling_unit_results.polling_unit_results.upload_ec8a') && { label: 'EC8A polling-unit form', href: '/admin/ec8a', icon: FileCheck },
        can('ward_summary.ward_summary.upload_ec8b') && { label: 'EC8B ward summary', href: '/admin/ec8b', icon: Map },
        can('lga_summary.lga_summary.upload_ec8c') && { label: 'EC8C LGA summary', href: '/admin/ec8c', icon: MapPin },
        can('state_summary.state_summary.upload_ec8d') && { label: 'EC8D state summary', href: '/admin/ec8d', icon: Map },
        can('submissions.submissions.verify') && { label: reviewLabel, href: '/admin/submissions', icon: Eye },
        user.can_access_situation_room && { label: 'Situation room', href: '/situation-room', icon: ShieldCheck },
        can('discrepancies.discrepancies.view') && { label: 'Discrepancies (INEC vs agent reports)', href: '/discrepancies', icon: FileText },
    ].filter(Boolean) as { label: string; href: string; icon: typeof Radio }[];

    const hrefs = workspace?.adminHrefs ?? null;
    const adminItems = adminNavigation.filter((item) => {
        if (hrefs !== null && !hrefs.includes(item.href)) return false;
        if (!item.permission) return true;
        return can(item.permission);
    });

    const linkClass = (href: string) =>
        `flex items-center gap-3 rounded-2xl px-3 py-2.5 text-sm font-medium transition active:scale-[0.98] ${
            matchesNavPath(href, currentPath)
                ? 'bg-primary/12 text-primary shadow-[inset_0_1px_0_rgb(255_255_255/0.35)]'
                : 'text-foreground hover:bg-white/40 hover:shadow-[inset_0_1px_0_rgb(255_255_255/0.3)] dark:hover:bg-white/10'
        }`;

    return (
        <>
            <button
                type="button"
                onClick={() => setOpen(true)}
                aria-label="Open my workspace sidebar"
                aria-expanded={open}
                className="btn-3d inline-flex h-10 shrink-0 items-center gap-2 rounded-full border border-border/70 bg-card/70 px-3 text-sm font-semibold text-foreground backdrop-blur-md transition hover:bg-card"
            >
                <Menu className="size-4" aria-hidden="true" />
                <span className="hidden sm:inline">My workspace</span>
            </button>

            {open && (
                <div className="fixed inset-0 z-[70]">
                    <div className="fixed inset-0 bg-black/45 backdrop-blur-[2px]" onClick={() => setOpen(false)} />
                    <div className="glass-strong fixed inset-y-0 left-0 z-[71] flex w-80 max-w-[88vw] flex-col overflow-y-auto rounded-r-[2rem] p-4 shadow-2xl">
                        <div className="flex items-start justify-between gap-3">
                            <div className="min-w-0">
                                <p className="text-base font-bold text-foreground">My workspace</p>
                                <p className="mt-0.5 truncate text-xs text-muted">
                                    {user.name} · {user.role_label}
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setOpen(false)}
                                aria-label="Close sidebar"
                                className="btn-3d grid size-9 shrink-0 place-items-center rounded-full border border-border/70 bg-card/70 backdrop-blur-md"
                            >
                                <X className="size-4" aria-hidden="true" />
                            </button>
                        </div>

                        {user.scope && (
                            <div className="mt-4 flex items-center gap-2 rounded-2xl border border-border/60 bg-background/50 px-3 py-2.5 backdrop-blur-md">
                                <MapPin className="size-4 shrink-0 text-primary" aria-hidden="true" />
                                <div className="min-w-0">
                                    <p className="truncate text-sm font-semibold text-foreground">{user.scope.label}</p>
                                    <p className="truncate text-xs text-muted">You only see and act inside this area.</p>
                                </div>
                            </div>
                        )}

                        <nav className="mt-5 flex-1 space-y-6" aria-label="My workspace">
                            {myTasks.length > 0 && (
                                <div>
                                    <p className="px-3 pb-1 text-xs font-semibold uppercase tracking-wider text-muted">My tasks</p>
                                    <div className="space-y-1">
                                        {myTasks.map((item) => (
                                            <Link key={item.href} href={item.href} className={linkClass(item.href)}>
                                                <item.icon className="size-4 shrink-0" aria-hidden="true" />
                                                <span className="truncate">{item.label}</span>
                                            </Link>
                                        ))}
                                    </div>
                                </div>
                            )}

                            {adminItems.length > 0 && (
                                <div>
                                    <p className="px-3 pb-1 text-xs font-semibold uppercase tracking-wider text-muted">Administration</p>
                                    <div className="space-y-1">
                                        {adminItems.map((item) => (
                                            <Link key={item.href} href={item.href} className={linkClass(item.href)}>
                                                <item.icon className="size-4 shrink-0" aria-hidden="true" />
                                                <span className="truncate">{item.label}</span>
                                            </Link>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </nav>

                        <div className="mt-6 space-y-1 border-t border-border/60 pt-4">
                            <Link href="/" className={linkClass('/')}>
                                <Home className="size-4 shrink-0" aria-hidden="true" />
                                <span>Public site</span>
                                <Vote className="ml-auto size-4 text-muted" aria-hidden="true" />
                            </Link>
                            <button
                                type="button"
                                onClick={() => router.post('/logout')}
                                className="flex w-full items-center gap-3 rounded-2xl px-3 py-2.5 text-left text-sm font-medium text-danger transition hover:bg-danger/10 active:scale-[0.98]"
                            >
                                <LogOut className="size-4 shrink-0" aria-hidden="true" />
                                Sign out
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </>
    );
}
