import { X, RotateCcw } from 'lucide-react';

interface PermissionChipProps {
    permission: string;
    highlighted?: boolean;
}

export function PermissionChip({ permission, highlighted = false }: PermissionChipProps) {
    return (
        <span
            className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-medium ${
                highlighted
                    ? 'bg-primary/25 text-primary ring-2 ring-primary ring-offset-1 ring-offset-background'
                    : 'bg-primary/10 text-primary'
            }`}
        >
            {permission}
        </span>
    );
}

interface DeniedPermissionChipProps {
    permission: string;
    disabled?: boolean;
    onRestore: () => void;
}

export function DeniedPermissionChip({ permission, disabled, onRestore }: DeniedPermissionChipProps) {
    return (
        <button
            type="button"
            disabled={disabled}
            onClick={onRestore}
            title="Click to grant this permission again"
            aria-label={`Grant ${permission} again`}
            className="inline-flex items-center gap-1 rounded-full bg-danger/10 px-2 py-0.5 text-[11px] font-medium text-danger line-through transition hover:bg-danger/20 disabled:opacity-50"
        >
            <RotateCcw className="h-3 w-3" />
            {permission}
        </button>
    );
}
