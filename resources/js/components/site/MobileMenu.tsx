import { useEffect, useRef, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { LogOut, Menu, X } from 'lucide-react';
import { ThemeToggle } from '@/components/site/ThemeToggle';
import type { AuthUser, SharedProps } from '@/types';

export function MobileMenu({ user }: { user: AuthUser | null }) {
    const [open, setOpen] = useState(false);
    const panelRef = useRef<HTMLDivElement>(null);
    const triggerRef = useRef<HTMLButtonElement>(null);
    const { url, props } = usePage<SharedProps>();
    const landing = props.workspace?.landing;

    useEffect(() => {
        setOpen(false);
    }, [url]);

    useEffect(() => {
        if (!open) {
            return;
        }

        const panel = panelRef.current;
        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        const focusable = () =>
            Array.from(
                panel?.querySelectorAll<HTMLElement>(
                    'a[href], button:not([disabled]), input:not([disabled])',
                ) ?? [],
            );

        focusable()[0]?.focus();

        function onKeyDown(event: KeyboardEvent) {
            if (event.key === 'Escape') {
                event.preventDefault();
                setOpen(false);
                triggerRef.current?.focus();
                return;
            }

            if (event.key !== 'Tab') {
                return;
            }

            const items = focusable();

            if (items.length === 0) {
                return;
            }

            const first = items[0];
            const last = items[items.length - 1];

            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }

        document.addEventListener('keydown', onKeyDown);

        return () => {
            document.body.style.overflow = previousOverflow;
            document.removeEventListener('keydown', onKeyDown);
        };
    }, [open]);

    return (
        <div className="lg:hidden">
            <button
                ref={triggerRef}
                type="button"
                onClick={() => setOpen(true)}
                className="btn-3d grid size-10 place-items-center rounded-full border border-border/70 bg-card/70 backdrop-blur-md"
                aria-label="Open menu"
                aria-expanded={open}
                aria-controls="mobile-menu"
            >
                <Menu className="size-5" aria-hidden="true" />
            </button>

            {open && (
                <div className="fixed inset-0 z-50">
                    <button
                        type="button"
                        className="absolute inset-0 bg-background/80 backdrop-blur-sm"
                        aria-label="Close menu"
                        onClick={() => setOpen(false)}
                    />
                    <div
                        id="mobile-menu"
                        ref={panelRef}
                        role="dialog"
                        aria-modal="true"
                        aria-label="Site menu"
                        className="glass-strong absolute inset-x-3 top-3 rounded-3xl p-4"
                    >
                        <div className="flex items-center justify-between">
                            <p className="px-2 text-sm font-semibold uppercase tracking-[0.2em] text-muted">
                                Menu
                            </p>
                            <button
                                type="button"
                                onClick={() => setOpen(false)}
                                className="grid size-10 place-items-center rounded-full border border-border"
                                aria-label="Close menu"
                            >
                                <X className="size-5" aria-hidden="true" />
                            </button>
                        </div>

                        <nav className="mt-3 grid gap-1" aria-label="Mobile">
                            <Link
                                href="/"
                                className="rounded-xl px-3 py-3 text-base font-medium hover:bg-foreground/5"
                            >
                                Home
                            </Link>
                            <Link
                                href="/elections"
                                className="rounded-xl px-3 py-3 text-base font-medium hover:bg-foreground/5"
                            >
                                Elections
                            </Link>
                            <Link
                                href="/states/EK"
                                className="rounded-xl px-3 py-3 text-base font-medium hover:bg-foreground/5"
                            >
                                States
                            </Link>
                            <Link
                                href="/discrepancies"
                                className="rounded-xl px-3 py-3 text-base font-medium hover:bg-foreground/5"
                            >
                                Discrepancies
                            </Link>
                            <Link
                                href="/volunteer"
                                className="rounded-xl px-3 py-3 text-base font-medium hover:bg-foreground/5"
                            >
                                Volunteer
                            </Link>
                            <Link
                                href="/faq"
                                className="rounded-xl px-3 py-3 text-base font-medium hover:bg-foreground/5"
                            >
                                FAQ
                            </Link>
                            <Link
                                href="/contact"
                                className="rounded-xl px-3 py-3 text-base font-medium hover:bg-foreground/5"
                            >
                                Contact
                            </Link>
                            {user?.can_access_situation_room && (
                                <Link
                                    href="/situation-room"
                                    className="rounded-xl px-3 py-3 text-base font-medium hover:bg-foreground/5"
                                >
                                    Situation room
                                </Link>
                            )}
                            {user && landing && landing !== '/' && (
                                <Link
                                    href={landing}
                                    className="rounded-xl px-3 py-3 text-base font-medium hover:bg-foreground/5"
                                >
                                    Console
                                </Link>
                            )}
                        </nav>

                        <div className="mt-4 flex items-center justify-between border-t border-border pt-4">
                            <ThemeToggle />
                            {user ? (
                                <button
                                    type="button"
                                    onClick={() => router.post('/logout')}
                                    className="inline-flex items-center gap-2 rounded-full px-3 py-2 text-sm font-semibold text-muted hover:bg-foreground/5"
                                >
                                    <LogOut className="size-4" aria-hidden="true" />
                                    Sign out
                                </button>
                            ) : (
                                <Link
                                    href="/login"
                                    className="btn-3d rounded-full bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground"
                                >
                                    Sign in
                                </Link>
                            )}
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
