import { Link } from '@inertiajs/react';
import { cn } from '@/lib/cn';

type LogoProps = {
    appName: string;
    /** Compact wordmark for narrow screens (defaults to appName). */
    shortName?: string;
    className?: string;
    /** Show the wordmark text next to the mark. */
    showName?: boolean;
    size?: 'sm' | 'md' | 'lg';
    href?: string;
};

const sizes = {
    sm: 'size-8',
    md: 'size-10',
    lg: 'size-12',
};

/**
 * APM REITS mark.
 * Vector-only so it stays crisp in both themes and at any size.
 */
export function BrandMark({ className }: { className?: string }) {
    return (
        <svg viewBox="0 0 128 128" className={cn('shrink-0', className)} role="img" aria-hidden="true">
            <defs>
                <linearGradient id="nvRing" x1="0" y1="0" x2="1" y2="1">
                    <stop offset="0%" stopColor="#12A150" />
                    <stop offset="55%" stopColor="#0B7A3B" />
                    <stop offset="100%" stopColor="#075C2C" />
                </linearGradient>
                <linearGradient id="nvFlag" x1="0" y1="0" x2="1" y2="0">
                    <stop offset="0%" stopColor="#0B7A3B" />
                    <stop offset="50%" stopColor="#12A150" />
                    <stop offset="100%" stopColor="#0B7A3B" />
                </linearGradient>
            </defs>
            <circle cx="64" cy="64" r="60" fill="url(#nvRing)" />
            <circle cx="64" cy="64" r="51" fill="#F4FBF6" />
            <circle cx="64" cy="64" r="51" fill="none" stroke="#0B7A3B" strokeOpacity=".22" strokeWidth="1.5" />
            <path
                d="M64 24c9 6 19 8 27 8v27c0 19-11 32-27 41-16-9-27-22-27-41V32c8 0 18-2 27-8Z"
                fill="#0B7A3B"
                opacity=".08"
            />
            <path
                d="M44 92V40c0-2 1.6-3.4 3.4-2.8 12.4 4.2 22 1.6 31-2.6 2-.94 4.2.5 4.2 2.7V68c0 1.3-.7 2.4-1.9 2.9-9.6 4.2-19.8 6.4-32.2 2.2-1.5-.5-2.5.5-2.5 2v17h-2Z"
                fill="url(#nvFlag)"
            />
            <path
                d="M50 62.5l8.2 8.4L81 47"
                fill="none"
                stroke="#FFFFFF"
                strokeWidth="7"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
            <g fill="#F2B705">
                <circle cx="64" cy="97" r="3.2" />
                <circle cx="52" cy="99" r="2.2" />
                <circle cx="76" cy="99" r="2.2" />
            </g>
        </svg>
    );
}

export function Logo({ appName, shortName, className, showName = true, size = 'md', href = '/' }: LogoProps) {
    const compact = shortName ?? appName;

    return (
        <Link
            href={href}
            className={cn(
                'group inline-flex min-w-0 items-center gap-2.5 rounded-full text-foreground focus-visible:outline-none',
                className,
            )}
            aria-label={`${appName} home`}
        >
            <BrandMark
                className={cn(
                    sizes[size],
                    'rounded-full shadow-sm ring-1 ring-black/5 transition-transform group-hover:-rotate-3 dark:ring-white/10',
                )}
            />
            {showName && (
                <span className="min-w-0 truncate text-base font-semibold tracking-tight">
                    {/* Full name on wider screens, compact wordmark on phones so
                        the brand is never cut off mid-word. */}
                    <span className="sm:hidden">{compact}</span>
                    <span className="hidden sm:inline">{appName}</span>
                </span>
            )}
        </Link>
    );
}
