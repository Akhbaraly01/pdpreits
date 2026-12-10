import type { ReactNode } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { LayoutDashboard, LogOut } from 'lucide-react';
import { buttonStyles } from '@/components/ui/Button';
import { FlashMessages } from '@/components/site/FlashMessages';
import { Logo } from '@/components/site/Logo';
import { UserSidebar } from '@/components/workspace/UserSidebar';
import { ThemeToggle } from '@/components/site/ThemeToggle';
import type { SharedProps } from '@/types';

export function AppLayout({ children }: { children: ReactNode }) {
    const { appName, auth } = usePage<SharedProps>().props;

    return (
        <div className="flex min-h-screen flex-col">
            <a
                href="#main-content"
                className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-full focus:bg-primary focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-primary-foreground"
            >
                Skip to content
            </a>

            <header className="sticky top-0 z-40 border-b border-border/60 bg-background/80 backdrop-blur-xl">
                <div className="container-page flex h-16 items-center justify-between gap-3">
                    <div className="flex min-w-0 items-center gap-3">
                        <UserSidebar />
                        <Logo appName={appName} />
                        <span className="hidden items-center gap-2 text-sm text-muted sm:flex">
                            <span aria-hidden="true">/</span>
                            <Link href="/situation-room" className="font-medium text-foreground">
                                <LayoutDashboard className="mr-1.5 inline size-4" aria-hidden="true" />
                                Situation room
                            </Link>
                        </span>
                    </div>

                    <div className="flex items-center gap-2">
                        <ThemeToggle />
                        {auth.user && (
                            <div className="hidden items-center gap-2 sm:flex">
                                <div className="text-right">
                                    <p className="max-w-40 truncate text-sm font-medium" title={auth.user.name}>
                                        {auth.user.name}
                                    </p>
                                    <p className="text-xs text-muted">{auth.user.role_label}</p>
                                </div>
                            </div>
                        )}
                        <button
                            type="button"
                            onClick={() => router.post('/logout')}
                            className={buttonStyles('secondary', 'sm')}
                        >
                            <LogOut className="size-4" aria-hidden="true" />
                            <span className="hidden sm:inline">Sign out</span>
                            <span className="sr-only sm:hidden">Sign out</span>
                        </button>
                    </div>
                </div>
            </header>

            <FlashMessages />

            <main id="main-content" className="container-page flex-1 py-8 sm:py-10">
                {children}
            </main>

            <footer className="border-t border-border/60">
                <div className="container-page py-4 text-xs text-muted">
                    Private operational area. Official results remain the sole responsibility of INEC.
                </div>
            </footer>
        </div>
    );
}
