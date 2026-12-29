import { type ReactNode, useEffect, useRef } from 'react';

import { useSwipeDown } from '../lib/useSwipeDown';

/** Marks a sheet as something that can be pulled down. */
export function SheetHandle() {
    return (
        <div aria-hidden="true" className="flex shrink-0 touch-none justify-center pt-2.5 pb-1 lg:hidden">
            <span className="h-1 w-10 rounded-full bg-slate-300" />
        </div>
    );
}

/** A dialog that rises from the bottom edge on phones and tablets, and sits centered on larger screens. */
export default function BottomSheet({
    label,
    onClose,
    className = 'lg:max-w-sm',
    closeOnBackdrop = true,
    children,
}: {
    label: string;
    onClose: () => void;
    className?: string;
    /** Off where a stray tap would lose something, like a receipt or a half-filled form. */
    closeOnBackdrop?: boolean;
    children: ReactNode | ((close: () => void) => ReactNode);
}) {
    const sheet = useRef<HTMLDivElement>(null);
    const close = useSwipeDown(sheet, onClose);

    useEffect(() => {
        const closeOnEscape = (event: KeyboardEvent) => event.key === 'Escape' && close();
        document.addEventListener('keydown', closeOnEscape);

        return () => document.removeEventListener('keydown', closeOnEscape);
    }, [close]);

    return (
        <div
            className="fixed inset-0 z-50 flex items-end justify-center bg-slate-900/40 backdrop-blur-sm lg:items-center lg:p-4"
            onClick={(event) => closeOnBackdrop && event.target === event.currentTarget && close()}
        >
            <div
                ref={sheet}
                role="dialog"
                aria-modal="true"
                aria-label={label}
                className={`sheet flex max-h-[88dvh] w-full max-w-xl flex-col overflow-hidden overscroll-contain rounded-t-3xl bg-white pb-[env(safe-area-inset-bottom)] shadow-xl lg:max-h-[90vh] lg:rounded-xl lg:pb-0 ${className}`}
            >
                <SheetHandle />
                {typeof children === 'function' ? children(close) : children}
            </div>
        </div>
    );
}
