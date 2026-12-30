import { useEffect, useMemo, useRef, useState, type ChangeEvent, type KeyboardEvent } from 'react';
import { Check, ChevronDown, Search } from 'lucide-react';
import { cn } from '@/lib/utils';

export type SearchableFormSelectOption = { value: string; label: string; disabled?: boolean };

type SearchableFormSelectProps = {
    value: string;
    onChange: (value: string) => void;
    options: SearchableFormSelectOption[];
    placeholder: string;
    searchPlaceholder?: string;
    emptyMessage?: string;
    disabled?: boolean;
    invalid?: boolean;
    onAddCustom?: (query: string) => void;
};

/** Reusable searchable single-select for Academy forms with long option lists. */
export default function SearchableFormSelect({
    value,
    onChange,
    options,
    placeholder,
    searchPlaceholder = 'Search options...',
    emptyMessage = 'No matching options.',
    disabled = false,
    invalid = false,
    onAddCustom,
}: SearchableFormSelectProps) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const containerRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!open) return;

        function dismissOutside(event: Event) {
            if (event.target instanceof Node && !containerRef.current?.contains(event.target)) {
                setOpen(false);
                setQuery('');
            }
        }

        document.addEventListener('pointerdown', dismissOutside, true);
        document.addEventListener('focusin', dismissOutside);
        return () => {
            document.removeEventListener('pointerdown', dismissOutside, true);
            document.removeEventListener('focusin', dismissOutside);
        };
    }, [open]);
    const selectedLabel = useMemo(() => options.find((option) => option.value === value)?.label, [options, value]);
    const filteredOptions = useMemo(() => {
        const normalizedQuery = query.trim().toLocaleLowerCase();
        const compactQuery = normalizedQuery.replace(/[^a-z0-9]/g, '');
        return normalizedQuery ? options.filter((option) => {
            const label = option.label.toLocaleLowerCase();
            const compactLabel = label.replace(/[^a-z0-9]/g, '');

            return label.includes(normalizedQuery) || (compactQuery !== '' && compactLabel.includes(compactQuery));
        }) : options;
    }, [options, query]);

    function handleSearch(event: ChangeEvent<HTMLInputElement>) {
        setQuery(event.target.value);
    }

    function handleSearchKeyDown(event: KeyboardEvent<HTMLInputElement>) {
        // Keep typing and navigation inside the search box rather than triggering an option accidentally.
        if (event.key === 'Escape') {
            event.preventDefault();
            setOpen(false);
            setQuery('');
        }
        event.stopPropagation();
    }

    return <div ref={containerRef} className="relative">
        <button
            type="button"
            role="combobox"
            aria-expanded={open}
            aria-haspopup="listbox"
            aria-invalid={invalid}
            disabled={disabled}
            onClick={() => setOpen((current) => !current)}
            onKeyDown={(event) => {
                if (event.key === 'Escape') setOpen(false);
                if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    setOpen(true);
                }
            }}
            className={cn(
                'flex h-12 w-full items-center justify-between rounded-xl border bg-white px-3.5 text-left text-sm shadow-sm transition hover:border-slate-300 focus-visible:border-[#008295] focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[#008295]/10 disabled:cursor-not-allowed disabled:opacity-50',
                invalid ? 'border-rose-300' : 'border-slate-200',
                selectedLabel ? 'text-[#24364B]' : 'text-slate-400',
            )}
        >
            <span className="truncate">{selectedLabel ?? placeholder}</span>
            <ChevronDown className="ml-2 h-4 w-4 shrink-0 text-slate-400" aria-hidden="true" />
        </button>
        {open && <div className="absolute z-[100] mt-1.5 w-full overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl">
            <div className="flex h-11 items-center gap-2 border-b border-slate-100 px-3">
                <Search className="h-4 w-4 shrink-0 text-slate-400" aria-hidden="true" />
                <input
                    autoFocus
                    type="search"
                    value={query}
                    onChange={handleSearch}
                    onKeyDown={handleSearchKeyDown}
                    placeholder={searchPlaceholder}
                    aria-label={searchPlaceholder}
                    className="h-full min-w-0 flex-1 bg-transparent text-sm text-slate-700 outline-none placeholder:text-slate-400"
                />
            </div>
            <ul role="listbox" className="max-h-60 overflow-y-auto p-1.5">
                {filteredOptions.length === 0 ? <li className="px-3 py-6 text-center text-sm text-slate-500">{emptyMessage}</li> : filteredOptions.map((option) => <li key={option.value}>
                    <button
                        type="button"
                        role="option"
                        aria-selected={value === option.value}
                        disabled={option.disabled}
                        onClick={() => { onChange(option.value); setOpen(false); setQuery(''); }}
                        className="flex min-h-10 w-full items-center rounded-lg px-3 text-left text-sm text-slate-700 hover:bg-[#E5F3F4] focus:bg-[#E5F3F4] focus:outline-none disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <Check className={cn('mr-2 h-4 w-4 shrink-0 text-[#008295]', value === option.value ? 'opacity-100' : 'opacity-0')} aria-hidden="true" />
                        <span className="truncate">{option.label}</span>
                    </button>
                </li>)}
                {onAddCustom && query.trim() !== '' && <li className="border-t border-slate-100 p-1.5">
                    <button
                        type="button"
                        onClick={() => { onAddCustom(query.trim()); setOpen(false); setQuery(''); }}
                        className="min-h-10 w-full rounded-lg px-3 text-left text-sm font-semibold text-[#008295] hover:bg-[#E5F3F4] focus:bg-[#E5F3F4] focus:outline-none"
                    >
                        Add “{query.trim()}” as a new option
                    </button>
                </li>}
            </ul>
        </div>}
    </div>;
}
