import { Link, router, usePage } from '@inertiajs/react';
import type { SharedProps } from '@/types';

export function Footer() {
    const { appName, auth, supportEmail } = usePage<SharedProps>().props;
    const user = auth.user;

    return (
        <footer className="border-t border-border/60">
            <div className="container-page flex flex-col gap-6 py-10 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p className="text-sm font-semibold">{appName}</p>
                    <p className="mt-1 max-w-md text-sm text-muted">
                        Independent election intelligence for Nigeria. Source-linked reporting, open methodology.
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm">
                    <Link href="/" className="text-muted transition hover:text-foreground">
                        Home
                    </Link>
                    <Link href="/elections" className="text-muted transition hover:text-foreground">
                        Elections
                    </Link>
                    <Link href="/volunteer" className="text-muted transition hover:text-foreground">
                        Volunteer
                    </Link>
                    <Link href="/faq" className="text-muted transition hover:text-foreground">
                        FAQ
                    </Link>
                    <Link href="/contact" className="text-muted transition hover:text-foreground">
                        Contact
                    </Link>
                    <Link href="/coverage" className="text-muted transition hover:text-foreground">
                        Coverage
                    </Link>
                    <Link href="/privacy" className="text-muted transition hover:text-foreground">
                        Privacy
                    </Link>
                    <Link href="/terms" className="text-muted transition hover:text-foreground">
                        Terms
                    </Link>
                    {user ? (
                        user.can_access_situation_room ? (
                            <Link href="/situation-room" className="text-muted transition hover:text-foreground">
                                Situation room
                            </Link>
                        ) : (
                            <button
                                type="button"
                                onClick={() => router.post('/logout')}
                                className="text-muted transition hover:text-foreground"
                            >
                                Sign out
                            </button>
                        )
                    ) : (
                        <Link href="/login" className="text-muted transition hover:text-foreground">
                            Sign in
                        </Link>
                    )}
                    <a href={`mailto:${supportEmail}`} className="text-muted transition hover:text-foreground">
                        Contact
                    </a>
                </div>
            </div>
            <div className="container-page border-t border-border/60 py-4 text-xs text-muted">
                © {new Date().getFullYear()} {appName}. Official results remain the sole responsibility of INEC.
            </div>
        </footer>
    );
}
