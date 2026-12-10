import type { ReactNode } from 'react';
import { usePage } from '@inertiajs/react';
import { FlashMessages } from '@/components/site/FlashMessages';
import { Footer } from '@/components/site/Footer';
import { Header } from '@/components/site/Header';
import type { SharedProps } from '@/types';

export function PublicLayout({ children }: { children: ReactNode }) {
    const { demoMode } = usePage<SharedProps>().props;

    return (
        <div className="relative flex min-h-screen flex-col">
            <div
                aria-hidden="true"
                className="grid-noise pointer-events-none absolute inset-x-0 top-0 h-[32rem] opacity-60"
            />
            <a
                href="#main-content"
                className="sr-only z-50 rounded-full bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground focus:not-sr-only focus:absolute focus:left-4 focus:top-4"
            >
                Skip to content
            </a>
            <Header />
            {demoMode && (
                <div className="relative border-b border-amber-300 bg-amber-50 px-4 py-2 text-center text-xs font-medium text-amber-900 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-200">
                    Demo environment — figures and submissions shown are synthetic test data, not official election results.
                </div>
            )}
            <FlashMessages />
            <main id="main-content" className="relative flex-1">
                {children}
            </main>
            <Footer />
        </div>
    );
}
