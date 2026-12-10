import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';

type Size = 'sm' | 'md';

const sizes: Record<Size, string> = {
    sm: 'px-2 py-0.5 text-[11px]',
    md: 'px-2.5 py-1 text-xs',
};

const toneColors: Record<string, string> = {
    neutral: 'bg-foreground/5 text-muted',
    success: 'bg-success/10 text-success',
    warning: 'bg-warning/10 text-warning',
    danger: 'bg-danger/10 text-danger',
    primary: 'bg-primary/10 text-primary',
    blue: 'bg-blue-50 text-blue-600 dark:bg-blue-900/40 dark:text-blue-400',
    indigo: 'bg-indigo-50 text-indigo-600 dark:bg-indigo-900/40 dark:text-indigo-400',
    purple: 'bg-purple-50 text-purple-600 dark:bg-purple-900/40 dark:text-purple-400',
    rose: 'bg-rose-50 text-rose-600 dark:bg-rose-900/40 dark:text-rose-400',
    orange: 'bg-orange-50 text-orange-600 dark:bg-orange-900/40 dark:text-orange-400',
    amber: 'bg-amber-50 text-amber-600 dark:bg-amber-900/40 dark:text-amber-400',
    cyan: 'bg-cyan-50 text-cyan-600 dark:bg-cyan-900/40 dark:text-cyan-400',
};

export function Badge({
    children,
    tone = 'neutral',
    size = 'md',
    className,
}: {
    children: ReactNode;
    tone?: string;
    size?: Size;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full font-semibold ring-1 ring-inset ring-black/5 dark:ring-white/10',
                sizes[size],
                toneColors[tone] || tones.neutral,
                className,
            )}
        >
            {children}
        </span>
    );
}

const tones: Record<string, string> = {
    neutral: 'bg-foreground/5 text-muted',
};
