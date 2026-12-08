import type { ReactNode } from 'react';
import { FlashMessages } from '@/components/site/FlashMessages';
import { Footer } from '@/components/site/Footer';
import { Header } from '@/components/site/Header';

export function PublicLayout({ children }: { children: ReactNode }) {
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
            <FlashMessages />
            <main id="main-content" className="relative flex-1">
                {children}
            </main>
            <Footer />
        </div>
    );
}
