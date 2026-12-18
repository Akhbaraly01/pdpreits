import { Link, router, usePage } from '@inertiajs/react';
import { LogOut } from 'lucide-react';
import { buttonStyles } from '@/components/ui/Button';
import { Logo } from '@/components/site/Logo';
import { UserSidebar } from '@/components/workspace/UserSidebar';
import { MobileMenu } from '@/components/site/MobileMenu';
import { ThemeToggle } from '@/components/site/ThemeToggle';
import type { SharedProps } from '@/types';

export function Header() {
    const { appName, auth } = usePage<SharedProps>().props;
    const user = auth.user;

    return (
        <header className="glass-nav sticky top-0 z-40">
            <div className="container-page flex h-16 items-center justify-between gap-4">
                <div className="flex min-w-0 items-center gap-2.5">
                    <UserSidebar />
                    <Logo appName={appName} />
                </div>

                <nav className="hidden items-center gap-1 lg:flex" aria-label="Primary">
                    <Link
                        href="/"
                        className="whitespace-nowrap rounded-full px-3 py-2 text-sm font-medium text-muted transition duration-200 hover:bg-white/40 hover:text-foreground hover:shadow-[0_1px_0_rgb(255_255_255/0.35)_inset,0_8px_20px_-10px_rgb(0_0_0/0.35)] active:scale-95 dark:hover:bg-white/10"
                    >
                        Home
                    </Link>
                    <Link
                        href="/elections"
                        className="whitespace-nowrap rounded-full px-3 py-2 text-sm font-medium text-muted transition duration-200 hover:bg-white/40 hover:text-foreground hover:shadow-[0_1px_0_rgb(255_255_255/0.35)_inset,0_8px_20px_-10px_rgb(0_0_0/0.35)] active:scale-95 dark:hover:bg-white/10"
                    >
                        Elections
                    </Link>
                    <Link
                        href="/states/EK"
                        className="whitespace-nowrap rounded-full px-3 py-2 text-sm font-medium text-muted transition duration-200 hover:bg-white/40 hover:text-foreground hover:shadow-[0_1px_0_rgb(255_255_255/0.35)_inset,0_8px_20px_-10px_rgb(0_0_0/0.35)] active:scale-95 dark:hover:bg-white/10"
                    >
                        States
                    </Link>
                    <Link
                        href="/discrepancies"
                        className="whitespace-nowrap rounded-full px-3 py-2 text-sm font-medium text-muted transition duration-200 hover:bg-white/40 hover:text-foreground hover:shadow-[0_1px_0_rgb(255_255_255/0.35)_inset,0_8px_20px_-10px_rgb(0_0_0/0.35)] active:scale-95 dark:hover:bg-white/10"
                    >
                        Discrepancies
                    </Link>
                    <Link
                        href="/volunteer"
                        className="whitespace-nowrap rounded-full px-3 py-2 text-sm font-medium text-muted transition duration-200 hover:bg-white/40 hover:text-foreground hover:shadow-[0_1px_0_rgb(255_255_255/0.35)_inset,0_8px_20px_-10px_rgb(0_0_0/0.35)] active:scale-95 dark:hover:bg-white/10"
                    >
                        Volunteer
                    </Link>
                    <Link
                        href="/faq"
                        className="whitespace-nowrap rounded-full px-3 py-2 text-sm font-medium text-muted transition duration-200 hover:bg-white/40 hover:text-foreground hover:shadow-[0_1px_0_rgb(255_255_255/0.35)_inset,0_8px_20px_-10px_rgb(0_0_0/0.35)] active:scale-95 dark:hover:bg-white/10"
                    >
                        FAQ
                    </Link>
                    <Link
                        href="/contact"
                        className="whitespace-nowrap rounded-full px-3 py-2 text-sm font-medium text-muted transition duration-200 hover:bg-white/40 hover:text-foreground hover:shadow-[0_1px_0_rgb(255_255_255/0.35)_inset,0_8px_20px_-10px_rgb(0_0_0/0.35)] active:scale-95 dark:hover:bg-white/10"
                    >
                        Contact
                    </Link>
                    {user?.can_access_situation_room && (
                        <>
                            <Link
                                href="/situation-room"
                                className="whitespace-nowrap rounded-full px-3 py-2 text-sm font-medium text-muted transition duration-200 hover:bg-white/40 hover:text-foreground hover:shadow-[0_1px_0_rgb(255_255_255/0.35)_inset,0_8px_20px_-10px_rgb(0_0_0/0.35)] active:scale-95 dark:hover:bg-white/10"
                            >
                                Situation room
                            </Link>
                            <Link
                                href="/admin/dashboard"
                                className="whitespace-nowrap rounded-full px-3 py-2 text-sm font-medium text-muted transition duration-200 hover:bg-white/40 hover:text-foreground hover:shadow-[0_1px_0_rgb(255_255_255/0.35)_inset,0_8px_20px_-10px_rgb(0_0_0/0.35)] active:scale-95 dark:hover:bg-white/10"
                            >
                                Admin
                            </Link>
                        </>
                    )}
                </nav>

                <div className="hidden items-center gap-2 lg:flex">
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
