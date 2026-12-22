import { useEffect, useMemo, useRef, useState } from 'react';
import { Check, ChevronDown, Search, X } from 'lucide-react';
import { cn } from '@/lib/cn';

export type SearchSelectOption = {
    value: string;
    label: string;
    group?: string | null;
    /** Extra text (e.g. codes) matched by the filter but not shown. */
    keywords?: string;
};

type SearchSelectProps = {
    value: string | null;
    onChange: (value: string | null) => void;
    options: SearchSelectOption[];
    placeholder?: string;
    searchPlaceholder?: string;
    emptyText?: string;
    disabled?: boolean;
    required?: boolean;
    id?: string;
    className?: string;
    allowClear?: boolean;
};

/**
 * Type-to-filter selection menu for long lists (states, LGAs, wards,
 * polling units, elections, officers…). Keyboard accessible combobox:
 * arrows move, Enter picks, Escape closes, and the filter matches every
 * typed word against the label, its group and hidden keywords (codes).
 */
export default function SearchSelect({
    value,
    onChange,
    options,
    placeholder = 'Select…',
    searchPlaceholder = 'Type to search…',
    emptyText = 'Nothing matches your search.',
    disabled = false,
    required = false,
    id,
    className,
    allowClear = true,
}: SearchSelectProps) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [activeIndex, setActiveIndex] = useState(0);
    const rootRef = useRef<HTMLDivElement>(null);
    const searchRef = useRef<HTMLInputElement>(null);
    const listId = `${id ?? 'search-select'}-listbox`;

    const selected = options.find((option) => option.value === value) ?? null;

    const filtered = useMemo(() => {
        const words = query.trim().toLowerCase().split(/\s+/).filter(Boolean);
        if (words.length === 0) return options;

        return options.filter((option) => {
            const haystack = `${option.label} ${option.group ?? ''} ${option.keywords ?? ''}`.toLowerCase();
            return words.every((word) => haystack.includes(word));
        });
    }, [options, query]);

    useEffect(() => {
        if (!open) return;

        const onPointerDown = (event: MouseEvent) => {
            if (!rootRef.current?.contains(event.target as Node)) setOpen(false);
        };

        document.addEventListener('mousedown', onPointerDown);

        return () => document.removeEventListener('mousedown', onPointerDown);
    }, [open]);

    useEffect(() => {
        if (!open) return;

        setQuery('');
        setActiveIndex(Math.max(0, options.findIndex((option) => option.value === value)));
        const frame = requestAnimationFrame(() => searchRef.current?.focus());

        return () => cancelAnimationFrame(frame);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    const choose = (option: SearchSelectOption) => {
        onChange(option.value);
        setOpen(false);
    };

    const onSearchKeyDown = (event: React.KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'Escape') {
            setOpen(false);
        } else if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActiveIndex((index) => Math.min(filtered.length - 1, index + 1));
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActiveIndex((index) => Math.max(0, index - 1));
        } else if (event.key === 'Enter') {
            event.preventDefault();
            const option = filtered[activeIndex];
            if (option) choose(option);
        }
    };

    return (
        <div ref={rootRef} className={cn('relative', className)}>
            <button
                id={id}
                type="button"
                disabled={disabled}
                onClick={() => setOpen((current) => !current)}
                aria-haspopup="listbox"
                aria-expanded={open}
                aria-required={required}
                className="flex h-11 w-full items-center gap-2 rounded-xl border border-border bg-input px-3.5 text-sm text-foreground shadow-sm outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:cursor-not-allowed disabled:opacity-60"
            >
                <span className={cn('min-w-0 flex-1 truncate text-left', selected === null && 'text-muted')}>
                    {selected?.label ?? placeholder}
                </span>
                {allowClear && selected !== null && !disabled && (
                    <span
                        role="button"
                        tabIndex={-1}
                        aria-label="Clear selection"
                        onClick={(event) => {
                            event.stopPropagation();
                            onChange(null);
                        }}
                        className="shrink-0 rounded-full p-0.5 text-muted hover:bg-foreground/10 hover:text-foreground"
                    >
                        <X className="size-3.5" aria-hidden="true" />
                    </span>
                )}
                <ChevronDown className={cn('size-4 shrink-0 text-muted transition-transform', open && 'rotate-180')} aria-hidden="true" />
            </button>

            {open && (
                <div className="absolute z-30 mt-1 w-full min-w-64 rounded-xl border border-border/60 bg-card p-1.5 shadow-xl">
                    <div className="relative">
                        <Search className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted" aria-hidden="true" />
                        <input
                            ref={searchRef}
                            value={query}
                            onChange={(event) => {
                                setQuery(event.target.value);
                                setActiveIndex(0);
                            }}
                            onKeyDown={onSearchKeyDown}
                            placeholder={searchPlaceholder}
                            role="combobox"
                            aria-expanded={open}
                            aria-controls={listId}
                            aria-autocomplete="list"
                            className="mb-1 h-9 w-full rounded-lg border border-border bg-input pl-8 pr-2 text-sm text-foreground outline-none focus:border-primary"
                        />
                    </div>
                    <ul id={listId} role="listbox" className="max-h-64 overflow-y-auto py-0.5">
                        {filtered.length === 0 && (
                            <li className="px-3 py-2 text-sm text-muted">{emptyText}</li>
                        )}
                        {filtered.map((option, index) => (
                            <li
                                key={option.value}
                                role="option"
                                aria-selected={option.value === value}
                                onMouseDown={(event) => {
                                    event.preventDefault();
                                    choose(option);
                                }}
                                onMouseEnter={() => setActiveIndex(index)}
                                className={cn(
                                    'flex cursor-pointer items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm',
                                    index === activeIndex && 'bg-primary/10',
                                    option.value === value && 'font-semibold text-primary',
                                )}
                            >
                                <span className="min-w-0 truncate">
                                    {option.group ? <span className="text-muted">{option.group} · </span> : null}
                                    {option.label}
                                </span>
                                {option.value === value && <Check className="size-4 shrink-0" aria-hidden="true" />}
                            </li>
                        ))}
                    </ul>
                    <p className="px-2 pb-0.5 pt-1 text-[11px] text-muted" aria-live="polite">
                        {filtered.length} of {options.length} shown
                    </p>
                </div>
            )}
        </div>
    );
}
