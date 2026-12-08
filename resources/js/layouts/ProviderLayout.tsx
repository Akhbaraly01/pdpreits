import { type ReactNode } from 'react';
import ConsoleLayout from '@/layouts/ConsoleLayout';

interface ProviderLayoutProps {
    children: ReactNode;
    title?: string;
}

/**
 * Provider/worker console shell.
 */
export default function ProviderLayout({ children, title }: ProviderLayoutProps) {
    return (
        <ConsoleLayout kind="provider" title={title}>
            {children}
        </ConsoleLayout>
    );
}
