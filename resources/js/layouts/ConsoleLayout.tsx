import { type ReactNode, useEffect, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { adminNavigation } from '@/config/consoleNavigation';
import { ThemeToggle } from '@/components/site/ThemeToggle';
import { PrpMark } from '@/components/site/Logo';
import type { SharedProps, WorkspaceProps } from '@/types';
import { FlashMessages } from '@/components/site/FlashMessages';
import { WorkspaceSwitcher } from '@/components/workspace/WorkspaceSwitcher';
import { NotificationBell } from '@/components/notifications/NotificationBell';
import {
    Menu,
    X,
    ChevronDown,
    User,
    Settings,
    LogOut,
    MapPin,
    Home,
    ShieldCheck,
} from 'lucide-react';

interface ConsoleLayoutProps {
    children: ReactNode;
    title?: string;
    kind?: 'admin' | 'provider';
}

interface ConsoleAuth {
    id?: number;
    name?: string;
    email?: string;
    full_name?: string;
    initials?: string;
    phone?: string | null;
    roles?: string[];
    permissions?: string[];
    role?: string | null;
    role_label?: string | null;
    scope?: { label: string; is_national: boolean; level: string | null };
    user?: { id?: number; name?: string; email?: string };
}

/**
 * Shared console shell for election administration workspaces.
 *
 * Responsive sidebar, grouped navigation filtered by the user's effective
 * permissions and workspace.adminHrefs, geographic scope chip, profile
 * dropdown, workspace switcher, notification bell, and light/dark theme.
 * Access control is enforced server-side; nav visibility is UX only.
 */
export default function ConsoleLayout({
    children,
    title,
    kind = 'admin',
}: ConsoleLayoutProps) {
    const page = usePage<SharedProps>();
    const auth = page.props.auth?.user ?? page.props.auth;
    const workspace = page.props.workspace as WorkspaceProps | null | undefined;
    const user = auth as ConsoleAuth | null;
    const currentPath = page.url.split('?')[0];
    const isAdminPath = kind === 'admin';
    const hrefs = isAdminPath ? (workspace?.adminHrefs ?? null) : null;
    const permissions = isAdminPath ? (user?.permissions ?? null) : null;

    const [sidebarOpen, setSidebarOpen] = useState(false);
    const [profileOpen, setProfileOpen] = useState(false);

    useEffect(() => {
        if (!profileOpen) return;
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') setProfileOpen(false);
        };
        document.addEventListener('keydown', onKey);
        return () => document.removeEventListener('keydown', onKey);
    }, [profileOpen]);

    // UX-only visibility: role hrefs AND optional per-entry permission.
    const visibleNav = adminNavigation.filter((item) => {
        if (hrefs !== null && !hrefs.includes(item.href)) return false;
        if (!item.permission || permissions === null) return true;
        return permissions.includes('*') || permissions.includes(item.permission);
    });
    const canViewCurrentPage =
        !isAdminPath || canViewAdminPath(currentPath, hrefs);

    const groups: string[] = [];
    for (const item of visibleNav) {
        if (!groups.includes(item.group)) groups.push(item.group);
    }

    const brandHref = kind === 'admin' ? '/admin/dashboard' : '/provider';
    const homeHref = '/';

    const navList = (
        <nav className="flex-1 space-y-6 overflow-y-auto px-3 pb-4">
            {groups.map((group) => (
                <div key={group}>
                    <p className="px-3 pb-1 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                        {group}
                    </p>
                    <div className="space-y-1">
                        {visibleNav
                            .filter((item) => item.group === group)
                            .map((item) => {
                                const active = matchesNavPath(item.href, currentPath);
                                return (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        onClick={() => setSidebarOpen(false)}
                                        aria-current={active ? 'page' : undefined}
                                        className={`group relative flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium transition ${
                                            active
                                                ? 'bg-primary/10 text-primary'
                                                : 'text-muted-foreground hover:bg-muted/70 hover:text-foreground'
                                        }`}
                                    >
                                        {active && (
                                            <span className="absolute inset-y-1.5 left-0 w-0.5 rounded-full bg-primary" />
                                        )}
                                        <item.icon className="h-5 w-5 shrink-0" />
                                        {item.label}
                                    </Link>
                                );
                            })}
                    </div>
                </div>
            ))}
        </nav>
    );

    const scopeChip = user?.scope && (
        <div className="mx-3 mb-3 flex items-center gap-2 rounded-xl border border-border/60 bg-foreground/[0.03] px-3 py-2">
            <MapPin className="h-3.5 w-3.5 shrink-0 text-primary" />
            <div className="min-w-0">
                <p className="truncate text-[11px] font-semibold text-foreground">
                    {user.scope.label}
                </p>
                <p className="truncate text-[10px] text-muted">{user.role_label}</p>
            </div>
        </div>
    );

    const brandBlock = (
        <Link href={brandHref} className="flex min-w-0 items-center gap-2.5">
            <PrpMark className="h-9 w-9 rounded-full ring-1 ring-black/5 dark:ring-white/10" />
            <div className="min-w-0 leading-tight">
                <span className="block truncate text-sm font-bold tracking-tight text-foreground">
                    PRPIEIS
                </span>
                <span className="block truncate text-[10px] uppercase tracking-wider text-muted">
                    Election Management
                </span>
            </div>
        </Link>
    );

    return (
        <div className="min-h-dvh bg-background text-foreground">
            {/* Mobile sidebar */}
            {sidebarOpen && (
                <div className="fixed inset-0 z-50 lg:hidden">
                    <div
                        className="fixed inset-0 bg-black/45 backdrop-blur-[2px]"
                        onClick={() => setSidebarOpen(false)}
                    />
                    <div className="glass-strong fixed inset-y-0 left-0 z-50 w-72 shadow-xl">
                        <div className="flex h-full flex-col">
                            <div className="flex items-center justify-between p-4">
                                {brandBlock}
                                <button
                                    type="button"
                                    aria-label="Close menu"
                                    onClick={() => setSidebarOpen(false)}
                                    className="rounded-full p-2 text-muted hover:bg-foreground/5"
                                >
                                    <X className="h-5 w-5" />
                                </button>
                            </div>
                            {scopeChip}
                            {navList}
                            <div className="border-t border-border/60 p-4">
                                <Link
                                    href={homeHref}
                                    className="flex items-center gap-2 text-sm font-medium text-primary hover:underline"
                                >
                                    <Home className="h-4 w-4" />
                                    Back to public site
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {/* Desktop sidebar */}
            <div className="hidden lg:fixed lg:inset-y-0 lg:flex lg:w-72 lg:flex-col">
                <div className="flex min-h-0 flex-1 flex-col border-r border-border/60 bg-card/80 backdrop-blur-xl">
                    <div className="flex flex-1 flex-col overflow-y-auto pt-5 pb-4">
                        <div className="flex flex-shrink-0 items-center px-4">{brandBlock}</div>
                        <div className="mt-6">{scopeChip}</div>
                        <div className="flex-1">{navList}</div>
                    </div>
                    <div className="flex flex-shrink-0 border-t border-border/60 p-4">
                        <Link
                            href={homeHref}
                            className="flex items-center gap-2 text-sm font-medium text-primary hover:underline"
                        >
                            <Home className="h-4 w-4" />
                            Back to public site
                        </Link>
                    </div>
                </div>
            </div>

            {/* Main */}
            <div className="lg:pl-72">
                <div className="glass-nav sticky top-0 z-30 flex h-16 shrink-0 items-center gap-x-4 px-4 sm:gap-x-6 sm:px-6 lg:px-8">
                    <button
                        type="button"
                        className="-m-2.5 rounded-full p-2.5 text-foreground lg:hidden"
                        onClick={() => setSidebarOpen(true)}
                        aria-label="Open menu"
                    >
                        <Menu className="h-6 w-6" />
                    </button>

                    <div className="hidden min-w-0 flex-1 items-center gap-2 lg:flex">
                        <p className="truncate text-sm font-semibold text-foreground">
                            {title ?? 'Console'}
                        </p>
                        {user?.scope && !user.scope.is_national && (
                            <span className="inline-flex items-center gap-1 rounded-full bg-primary/10 px-2 py-0.5 text-[11px] font-semibold text-primary">
                                <MapPin className="h-3 w-3" />
                                {user.scope.label}
                            </span>
                        )}
                    </div>

                    <div className="flex flex-1 items-center justify-end gap-x-3 lg:flex-none">
                        <ThemeToggle />
                        <WorkspaceSwitcher />
                        <NotificationBell />
                        <div className="relative">
                            <button
                                type="button"
                                className="-m-1.5 flex items-center gap-2 p-1.5"
                                onClick={() => setProfileOpen(!profileOpen)}
                                aria-label="Open profile menu"
                                aria-expanded={profileOpen}
                                aria-haspopup="menu"
                            >
                                <span className="inline-flex h-8 w-8 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground">
                                    {user?.initials ?? 'U'}
                                </span>
                                <span className="hidden text-left leading-tight sm:block">
                                    <span className="block max-w-[140px] truncate text-sm font-semibold text-foreground">
                                        {user?.name}
                                    </span>
                                    <span className="block text-[10px] uppercase tracking-wider text-muted">
                                        {user?.role_label}
                                    </span>
                                </span>
                                <ChevronDown className="h-4 w-4 text-muted" />
                            </button>
                            {profileOpen && (
                                <button
                                    type="button"
                                    aria-label="Close profile menu"
                                    onClick={() => setProfileOpen(false)}
                                    className="fixed inset-0 z-[5] cursor-default bg-transparent"
                                />
                            )}
                            {profileOpen && (
                                <div className="absolute right-0 z-20 mt-2 w-56 origin-top-right rounded-xl border border-border/60 bg-card py-1 shadow-lg">
                                    <div className="border-b border-border/60 px-4 py-2.5">
                                        <p className="truncate text-sm font-semibold">{user?.full_name}</p>
                                        <p className="truncate text-xs text-muted">{user?.email}</p>
                                        {user?.phone && (
                                            <p className="mt-0.5 truncate text-xs text-muted">{user.phone}</p>
                                        )}
                                    </div>
                                    <Link
                                        href="/profile"
                                        className="flex items-center gap-2 px-4 py-2 text-sm text-foreground hover:bg-foreground/5"
                                        onClick={() => setProfileOpen(false)}
                                    >
                                        <User className="h-4 w-4" />
                                        Profile
                                    </Link>
                                    <Link
                                        href="/admin/settings"
                                        className="flex items-center gap-2 px-4 py-2 text-sm text-foreground hover:bg-foreground/5"
                                        onClick={() => setProfileOpen(false)}
                                    >
                                        <Settings className="h-4 w-4" />
                                        Settings
                                    </Link>
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setProfileOpen(false);
                                            router.post('/logout');
                                        }}
                                        className="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-danger hover:bg-danger/5"
                                    >
                                        <LogOut className="h-4 w-4" />
                                        Sign out
                                    </button>
                                </div>
                            )}
                        </div>
                    </div>
                </div>

                <main className="py-6">
                    <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                        {title && (
                            <div className="mb-6">
                                <h1 className="text-2xl font-semibold text-foreground">{title}</h1>
                            </div>
                        )}
                        {!canViewCurrentPage ? (
                            <div className="card rounded-lg bg-card p-12 text-center">
                                <ShieldCheck className="mx-auto h-12 w-12 text-muted-foreground" />
                                <h3 className="mt-4 text-lg font-medium text-foreground">Access denied</h3>
                                <p className="mt-2 text-sm text-muted-foreground">
                                    Your role does not have access to this admin page.
                                </p>
                                <Link
                                    href="/admin/dashboard"
                                    className="mt-6 inline-flex items-center rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:opacity-90"
                                >
                                    Back to Admin Dashboard
                                </Link>
                            </div>
                        ) : (
                            children
                        )}
                    </div>
                </main>
            </div>

            <FlashMessages />
        </div>
    );
}

/**
 * UX-only check for the console's "Access denied" fallback.
 */
function canViewAdminPath(currentPath: string, hrefs: string[] | null): boolean {
    // Shared account pages rendered inside the console shell are not
    // /admin/* routes, so they never appear in workspace.adminHrefs.
    if (currentPath === '/profile') return true;
    if (hrefs === null) return true;
    return hrefs.some((href) => matchesNavPath(href, currentPath));
}

/**
 * True when currentPath is the nav href itself or a detail page beneath it.
 */
function matchesNavPath(href: string, currentPath: string): boolean {
    if (href === currentPath) return true;
    const base = href.endsWith('/') ? href.slice(0, -1) : href;
    return currentPath.startsWith(`${base}/`);
}
