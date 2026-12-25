import React, { useState, useEffect, useRef, useCallback } from 'react';
import { X, Move, PanelRight, Square, RotateCcw } from 'lucide-react';

const MAX_WIDTH_PX = {
    'max-w-md': 448,
    'max-w-lg': 512,
    'max-w-xl': 576,
    'max-w-2xl': 672,
    'max-w-3xl': 768,
};

function getFloatingWidth(maxWidthClass) {
    if (typeof window === 'undefined') return 600;
    const desired = MAX_WIDTH_PX[maxWidthClass] || 600;
    return Math.max(320, Math.min(desired, window.innerWidth - 32));
}

function getDefaultFloatingPos(maxWidthClass) {
    if (typeof window === 'undefined') return { x: 40, y: 64 };
    const width = getFloatingWidth(maxWidthClass);
    return {
        x: Math.max(16, window.innerWidth - width - 32),
        y: Math.max(16, Math.min(64, window.innerHeight - 240)),
    };
}

function clampFloatingPos(x, y, width) {
    if (typeof window === 'undefined') return { x, y };
    const maxX = Math.max(8, window.innerWidth - Math.min(width, 260));
    const minX = -Math.max(0, width - 260);
    const maxY = Math.max(8, window.innerHeight - 64);
    return {
        x: Math.max(minX, Math.min(x, maxX)),
        y: Math.max(8, Math.min(y, maxY)),
    };
}

export default function DraggableModalShell({
    isOpen,
    onClose,
    title,
    subtitle = null,
    icon = null,
    maxWidthClass = 'max-w-2xl',
    dockWidthClass = 'w-[460px] max-w-[92vw]',
    defaultMode = 'floating',
    storageKey = 'cs_chat_modal_layout_mode',
    bodyClassName = 'p-5 space-y-3.5 overflow-y-auto flex-1 min-h-0',
    footer = null,
    children,
}) {
    const [layoutMode, setLayoutMode] = useState(() => {
        try {
            const saved = localStorage.getItem(storageKey);
            if (saved === 'floating' || saved === 'dock-right' || saved === 'center') {
                return saved;
            }
        } catch {
            // Abaikan error localStorage
        }
        return defaultMode;
    });

    const [isMobile, setIsMobile] = useState(() =>
        typeof window !== 'undefined' ? window.innerWidth < 768 : false
    );

    const [pos, setPos] = useState(() => getDefaultFloatingPos(maxWidthClass));
    const [hasDragged, setHasDragged] = useState(false);
    const [isDragging, setIsDragging] = useState(false);

    const cardRef = useRef(null);
    const dragOffsetRef = useRef({ x: 0, y: 0 });
    const posRef = useRef(pos);
    posRef.current = pos;

    useEffect(() => {
        const handleResize = () => {
            const mobile = window.innerWidth < 768;
            setIsMobile(mobile);
            if (!mobile) {
                const width = getFloatingWidth(maxWidthClass);
                setPos((prev) => clampFloatingPos(prev.x, prev.y, width));
            }
        };
        handleResize();
        window.addEventListener('resize', handleResize);
        return () => window.removeEventListener('resize', handleResize);
    }, [maxWidthClass]);

    useEffect(() => {
        if (!isOpen) return;
        const handleKeyDown = (e) => {
            if (e.key === 'Escape') {
                onClose?.();
            }
        };
        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [isOpen, onClose]);

    useEffect(() => {
        if (isOpen && !hasDragged) {
            setPos(getDefaultFloatingPos(maxWidthClass));
        }
    }, [isOpen, maxWidthClass, hasDragged]);

    const handleChangeMode = useCallback(
        (nextMode) => {
            setLayoutMode(nextMode);
            try {
                localStorage.setItem(storageKey, nextMode);
            } catch {
                // Abaikan error localStorage
            }
            if (nextMode === 'floating' && !hasDragged) {
                setPos(getDefaultFloatingPos(maxWidthClass));
            }
        },
        [storageKey, hasDragged, maxWidthClass]
    );

    const handleResetPos = useCallback(() => {
        setPos(getDefaultFloatingPos(maxWidthClass));
        setHasDragged(false);
    }, [maxWidthClass]);

    const effectiveMode = isMobile ? 'center' : layoutMode;

    const handlePointerDown = (e) => {
        if (effectiveMode !== 'floating') return;
        if (e.button !== 0 && e.pointerType === 'mouse') return;
        if (e.target.closest('button, input, a, select, textarea')) return;

        dragOffsetRef.current = {
            x: e.clientX - posRef.current.x,
            y: e.clientY - posRef.current.y,
        };
        setIsDragging(true);

        const handlePointerMove = (moveEvt) => {
            const width = cardRef.current?.offsetWidth || getFloatingWidth(maxWidthClass);
            const nextX = moveEvt.clientX - dragOffsetRef.current.x;
            const nextY = moveEvt.clientY - dragOffsetRef.current.y;
            setPos(clampFloatingPos(nextX, nextY, width));
            setHasDragged(true);
        };

        const handlePointerUp = () => {
            setIsDragging(false);
            window.removeEventListener('pointermove', handlePointerMove);
            window.removeEventListener('pointerup', handlePointerUp);
            window.removeEventListener('pointercancel', handlePointerUp);
        };

        window.addEventListener('pointermove', handlePointerMove);
        window.addEventListener('pointerup', handlePointerUp);
        window.addEventListener('pointercancel', handlePointerUp);
    };

    if (!isOpen) return null;

    const floatingWidth = getFloatingWidth(maxWidthClass);

    const header = (
        <div
            onPointerDown={handlePointerDown}
            onDoubleClick={() => {
                if (effectiveMode === 'floating') handleResetPos();
            }}
            className={`px-4 py-3 sm:px-5 sm:py-3.5 border-b border-slate-100 bg-white flex items-center justify-between gap-2 shrink-0 select-none ${
                effectiveMode === 'floating'
                    ? isDragging
                        ? 'cursor-grabbing bg-slate-50/80'
                        : 'cursor-grab hover:bg-slate-50/60'
                    : ''
            }`}
            title={
                effectiveMode === 'floating'
                    ? 'Tahan & geser header untuk memindahkan card (klik 2x untuk reset posisi)'
                    : undefined
            }
        >
            <div className="flex items-center gap-2.5 min-w-0">
                {icon && <div className="shrink-0">{icon}</div>}
                <div className="min-w-0">
                    <div className="text-sm font-extrabold text-slate-900 truncate flex items-center gap-1.5">
                        {title}
                    </div>
                    {subtitle && (
                        <p className="text-[11px] text-slate-400 truncate mt-0.5">{subtitle}</p>
                    )}
                </div>
            </div>

            <div className="flex items-center gap-1.5 shrink-0">
                {/* Layout Mode Toggle (Desktop only) */}
                <div className="hidden md:inline-flex items-center p-0.5 rounded-lg bg-slate-100 border border-slate-200/80">
                    <button
                        type="button"
                        onClick={() => handleChangeMode('floating')}
                        className={`p-1.5 rounded-md transition-colors cursor-pointer ${
                            layoutMode === 'floating'
                                ? 'bg-white text-indigo-700 shadow-2xs'
                                : 'text-slate-500 hover:text-slate-800'
                        }`}
                        title="Geser Bebas (chat tetap bisa di-scroll)"
                    >
                        <Move className="w-3.5 h-3.5" />
                    </button>
                    <button
                        type="button"
                        onClick={() => handleChangeMode('dock-right')}
                        className={`p-1.5 rounded-md transition-colors cursor-pointer ${
                            layoutMode === 'dock-right'
                                ? 'bg-white text-indigo-700 shadow-2xs'
                                : 'text-slate-500 hover:text-slate-800'
                        }`}
                        title="Tempel Kanan (berdampingan dengan chat)"
                    >
                        <PanelRight className="w-3.5 h-3.5" />
                    </button>
                    <button
                        type="button"
                        onClick={() => handleChangeMode('center')}
                        className={`p-1.5 rounded-md transition-colors cursor-pointer ${
                            layoutMode === 'center'
                                ? 'bg-white text-indigo-700 shadow-2xs'
                                : 'text-slate-500 hover:text-slate-800'
                        }`}
                        title="Tengah (mode fokus)"
                    >
                        <Square className="w-3.5 h-3.5" />
                    </button>
                </div>

                {effectiveMode === 'floating' && hasDragged && (
                    <button
                        type="button"
                        onClick={handleResetPos}
                        className="hidden md:flex w-7 h-7 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-500 items-center justify-center transition-colors cursor-pointer"
                        title="Reset posisi card"
                    >
                        <RotateCcw className="w-3.5 h-3.5" />
                    </button>
                )}

                <button
                    type="button"
                    onClick={onClose}
                    className="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center transition-colors cursor-pointer"
                    title="Tutup (Esc)"
                >
                    <X className="w-4 h-4" />
                </button>
            </div>
        </div>
    );

    if (effectiveMode === 'dock-right') {
        return (
            <div className="fixed inset-0 z-50 pointer-events-none">
                <div
                    ref={cardRef}
                    className={`pointer-events-auto fixed top-3 right-3 bottom-3 ${dockWidthClass} bg-white rounded-2xl shadow-2xl border border-slate-200 ring-1 ring-slate-900/10 flex flex-col overflow-hidden`}
                >
                    {header}
                    <div className={bodyClassName}>{children}</div>
                    {footer && <div className="shrink-0">{footer}</div>}
                </div>
            </div>
        );
    }

    if (effectiveMode === 'floating') {
        return (
            <div className="fixed inset-0 z-50 pointer-events-none">
                <div
                    ref={cardRef}
                    style={{ left: `${pos.x}px`, top: `${pos.y}px`, width: `${floatingWidth}px` }}
                    className={`pointer-events-auto fixed bg-white rounded-2xl shadow-2xl border border-slate-200 ring-1 ring-slate-900/10 flex flex-col max-h-[86vh] overflow-hidden ${
                        isDragging ? 'shadow-indigo-900/20' : ''
                    }`}
                >
                    {header}
                    <div className={bodyClassName}>{children}</div>
                    {footer && <div className="shrink-0">{footer}</div>}
                </div>
            </div>
        );
    }

    // Mode 'center' (default mobile & mode fokus desktop)
    return (
        <div className="fixed inset-0 z-50 overflow-hidden flex items-center justify-center p-3 sm:p-4 animate-in fade-in duration-200">
            <div
                className="fixed inset-0 bg-slate-900/50 backdrop-blur-2xs transition-opacity"
                onClick={onClose}
            />
            <div
                ref={cardRef}
                className={`relative w-full ${maxWidthClass} bg-white rounded-2xl shadow-2xl border border-slate-200 z-10 flex flex-col max-h-[90vh] overflow-hidden animate-in zoom-in-95 duration-200`}
            >
                {header}
                <div className={bodyClassName}>{children}</div>
                {footer && <div className="shrink-0">{footer}</div>}
            </div>
        </div>
    );
}
