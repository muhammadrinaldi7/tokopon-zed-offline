import React, { useState, useRef, useEffect, useMemo } from 'react';
import { ChevronDown, Search, Check, X } from 'lucide-react';

export default function MultiSelectDropdown({
    label,
    placeholder = 'Cari...',
    options = [],
    selected = [],
    onChange,
    icon: Icon = null,
}) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const containerRef = useRef(null);

    useEffect(() => {
        if (!open) return;

        const handleClickOutside = (event) => {
            if (containerRef.current && !containerRef.current.contains(event.target)) {
                setOpen(false);
            }
        };

        const handleKeyDown = (event) => {
            if (event.key === 'Escape') {
                setOpen(false);
            }
        };

        document.addEventListener('mousedown', handleClickOutside);
        document.addEventListener('keydown', handleKeyDown);
        return () => {
            document.removeEventListener('mousedown', handleClickOutside);
            document.removeEventListener('keydown', handleKeyDown);
        };
    }, [open]);

    const filteredOptions = useMemo(() => {
        const q = query.trim().toLowerCase();
        if (!q) return options;
        return options.filter((opt) => String(opt).toLowerCase().includes(q));
    }, [options, query]);

    const toggleOption = (val) => {
        const exists = selected.includes(val);
        const next = exists
            ? selected.filter((item) => item !== val)
            : [...selected, val];
        onChange(next);
    };

    const handleReset = (e) => {
        e.stopPropagation();
        onChange([]);
    };

    const hasSelection = selected.length > 0;
    const buttonLabel = !hasSelection
        ? label
        : selected.length === 1
            ? selected[0]
            : `${label} (${selected.length})`;

    return (
        <div className="relative" ref={containerRef}>
            <button
                type="button"
                onClick={() => setOpen((prev) => !prev)}
                className={`inline-flex items-center gap-2 text-xs font-semibold rounded-xl px-3 py-2 border transition-all min-w-[155px] max-w-[240px] justify-between cursor-pointer ${
                    hasSelection
                        ? 'bg-purple-50 border-purple-300 text-purple-700'
                        : 'bg-slate-50 border-slate-200 text-slate-700 hover:border-slate-300'
                }`}
            >
                <span className="inline-flex items-center gap-1.5 truncate">
                    {Icon && <Icon className="w-3.5 h-3.5 shrink-0 opacity-75" />}
                    <span className="truncate">{buttonLabel}</span>
                </span>
                <span className="inline-flex items-center gap-1 shrink-0">
                    {hasSelection && (
                        <span
                            role="button"
                            tabIndex={0}
                            onClick={handleReset}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter' || e.key === ' ') handleReset(e);
                            }}
                            className="p-0.5 rounded-full hover:bg-purple-200/70 text-purple-600"
                            title="Reset filter"
                        >
                            <X className="w-3 h-3" />
                        </span>
                    )}
                    <ChevronDown className={`w-3.5 h-3.5 transition-transform ${open ? 'rotate-180' : ''}`} />
                </span>
            </button>

            {open && (
                <div className="absolute right-0 sm:left-0 sm:right-auto mt-1.5 w-64 bg-white border border-slate-200 rounded-2xl shadow-xl z-30 p-2.5 space-y-2">
                    <div className="flex items-center gap-2 px-2.5 py-1.5 bg-slate-50 border border-slate-200 rounded-xl">
                        <Search className="w-3.5 h-3.5 text-slate-400 shrink-0" />
                        <input
                            type="text"
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            placeholder={placeholder}
                            className="w-full bg-transparent text-xs focus:outline-none text-slate-700"
                            autoFocus
                        />
                        {query && (
                            <button
                                type="button"
                                onClick={() => setQuery('')}
                                className="text-slate-400 hover:text-slate-600"
                            >
                                <X className="w-3 h-3" />
                            </button>
                        )}
                    </div>

                    <div className="flex items-center justify-between px-1 text-[11px]">
                        <span className="text-slate-500 font-medium">
                            {selected.length > 0 ? `${selected.length} dipilih` : `${options.length} opsi`}
                        </span>
                        {selected.length > 0 && (
                            <button
                                type="button"
                                onClick={() => onChange([])}
                                className="text-purple-600 hover:text-purple-800 font-bold cursor-pointer"
                            >
                                Reset
                            </button>
                        )}
                    </div>

                    <div className="max-h-56 overflow-y-auto divide-y divide-slate-50 pr-0.5">
                        {filteredOptions.length === 0 ? (
                            <div className="py-4 text-center text-xs text-slate-400">
                                Tidak ada pilihan cocok
                            </div>
                        ) : (
                            filteredOptions.map((opt) => {
                                const isChecked = selected.includes(opt);
                                return (
                                    <button
                                        key={opt}
                                        type="button"
                                        onClick={() => toggleOption(opt)}
                                        className={`w-full flex items-center gap-2.5 px-2 py-2 rounded-lg text-left text-xs transition-colors cursor-pointer ${
                                            isChecked
                                                ? 'bg-purple-50 text-purple-800 font-bold'
                                                : 'text-slate-700 hover:bg-slate-50'
                                        }`}
                                    >
                                        <span
                                            className={`w-4 h-4 rounded border flex items-center justify-center shrink-0 transition-colors ${
                                                isChecked
                                                    ? 'bg-purple-600 border-purple-600 text-white'
                                                    : 'bg-white border-slate-300'
                                            }`}
                                        >
                                            {isChecked && <Check className="w-3 h-3 stroke-[3]" />}
                                        </span>
                                        <span className="truncate">{opt}</span>
                                    </button>
                                );
                            })
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
