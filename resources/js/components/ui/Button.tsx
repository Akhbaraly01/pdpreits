import { forwardRef, type ButtonHTMLAttributes } from 'react';
import { cn } from '@/lib/cn';

type Variant = 'primary' | 'secondary' | 'ghost' | 'danger' | 'destructive' | string;
type Size = 'sm' | 'md' | 'lg';

const variants: Record<string, string> = {
    primary:
        'bg-primary text-primary-foreground shadow-sm hover:opacity-90 active:translate-y-px',
    secondary:
        'border border-border/70 bg-card/70 text-foreground backdrop-blur-md hover:bg-card active:translate-y-px',
    ghost: 'text-foreground hover:bg-foreground/5',
    danger: 'bg-danger text-white shadow-sm hover:opacity-90 active:translate-y-px',
    destructive: 'bg-danger text-white shadow-sm hover:opacity-90 active:translate-y-px',
};

const sizes: Record<Size, string> = {
    sm: 'h-10 px-3.5 text-sm',
    md: 'h-11 px-5 text-sm',
    lg: 'h-12 px-6 text-base',
};

type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & {
    variant?: Variant;
    size?: Size;
};

export function buttonStyles(variant: Variant = 'primary', size: Size = 'md', className?: string): string {
    return cn(
        'btn-3d inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-full font-semibold disabled:pointer-events-none disabled:opacity-50',
        variants[variant as string] || variants.primary,
        sizes[size],
        className,
    );
}

export const Button = forwardRef<HTMLButtonElement, ButtonProps>(function Button(
    { className, variant = 'primary', size = 'md', type = 'button', ...props },
    ref,
) {
    return (
        <button
            ref={ref}
            type={type}
            className={buttonStyles(variant, size, className)}
            {...props}
        />
    );
});
