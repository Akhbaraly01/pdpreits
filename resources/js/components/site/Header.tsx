import { Link, router, usePage } from '@inertiajs/react';
import { LogOut } from 'lucide-react';
import { buttonStyles } from '@/components/ui/Button';
import { Logo } from '@/components/site/Logo';
import { MobileMenu } from '@/components/site/MobileMenu';
import { ThemeToggle } from '@/components/site/ThemeToggle';
import type { SharedProps } from '@/types';

export function Header() {
    const { appName, auth } = usePage<SharedProps>().props;
    const user = auth.user;

    return (
        <header className="sticky top-0 z-40 border-b border-border/60 bg-background/75 backdrop-blur-xl">
            <div className="container-page flex h-16 items-center justify-between gap-4">
                <Logo appName={appName} />

                <nav className="hidden items-center gap-1 md:flex" aria-label="Primary">
                    <Link
                        href="/"
                        className="rounded-full px-3 py-2 text-sm font-medium text-muted transition hover:bg-foreground/5 hover:text-foreground"
                    >
                        Home
                    </Link>
                    <Link
                        href="/elections"
                        className="rounded-full px-3 py-2 text-sm font-medium text-muted transition hover:bg-foreground/5 hover:text-foreground"
                    >
                        Elections
                    </Link>
                    <Link
                        href="/states/EK"
                        className="rounded-full px-3 py-2 text-sm font-medium text-muted transition hover:bg-foreground/5 hover:text-foreground"
                    >
                        States
                    </Link>
                    <Link
                        href="/discrepancies"
                        className="rounded-full px-3 py-2 text-sm font-medium text-muted transition hover:bg-foreground/5 hover:text-foreground"
                    >
                        Discrepancies
                    </Link>
                    {user?.can_access_situation_room && (
                        <>
                            <Link
                                href="/situation-room"
                                className="rounded-full px-3 py-2 text-sm font-medium text-muted transition hover:bg-foreground/5 hover:text-foreground"
                            >
                                Situation room
                            </Link>
                            <Link
                                href="/admin/dashboard"
                                className="rounded-full px-3 py-2 text-sm font-medium text-muted transition hover:bg-foreground/5 hover:text-foreground"
                            >
                                Admin
                            </Link>
                        </>
                    )}
                </nav>

                <div className="hidden items-center gap-2 md:flex">
                    <ThemeToggle />
                    {user ? (
                        <div className="flex items-center gap-2">
                            <span className="max-w-40 truncate text-sm font-medium text-muted" title={user.name}>
                                {user.name}
                            </span>
                            <button
                                type="button"
                                onClick={() => router.post('/logout')}
                                className={buttonStyles('secondary', 'sm')}
                            >
                                <LogOut className="size-4" aria-hidden="true" />
                                Sign out
                            </button>
                        </div>
                    ) : (
                        <Link href="/login" className={buttonStyles('primary', 'sm')}>
                            Sign in
                        </Link>
                    )}
                </div>

                <MobileMenu user={user} />
            </div>
        </header>
    );
}
