import { X, RotateCcw } from 'lucide-react';

interface PermissionChipProps {
    permission: string;
}

export function PermissionChip({ permission }: PermissionChipProps) {
    return (
        <span className="inline-flex items-center gap-1 rounded-full bg-primary/10 px-2.5 py-0.5 text-[11px] font-medium text-primary">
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
            className="inline-flex items-center gap-1 rounded-full bg-danger/10 px-2 py-0.5 text-[11px] font-medium text-danger line-through transition hover:bg-danger/20 disabled:opacity-50"
        >
            <RotateCcw className="h-3 w-3" />
            {permission}
        </button>
    );
}
