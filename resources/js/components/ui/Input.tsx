import { forwardRef, type InputHTMLAttributes } from 'react';
import { cn } from '@/lib/cn';

export const inputStyles =
    'h-11 w-full rounded-xl border border-border/70 bg-input/80 px-3.5 text-sm text-foreground shadow-[inset_0_1px_0_rgb(255_255_255/0.35),0_2px_10px_-6px_rgb(0_0_0/0.3)] backdrop-blur-md outline-none transition placeholder:text-muted focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:cursor-not-allowed disabled:opacity-60 dark:shadow-[inset_0_1px_0_rgb(255_255_255/0.12),0_2px_10px_-6px_rgb(0_0_0/0.6)]';

export const Input = forwardRef<HTMLInputElement, InputHTMLAttributes<HTMLInputElement>>(
    function Input({ className, ...props }, ref) {
        return <input ref={ref} className={cn(inputStyles, className)} {...props} />;
    },
);
