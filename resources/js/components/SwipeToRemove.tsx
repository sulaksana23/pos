import { type ReactNode, useEffect, useRef } from 'react';

import { onDrag } from '../lib/drag';
import Icon from './Icon';

/** A row that is removed by sliding it to the left. Fields inside keep their own touch handling. */
export default function SwipeToRemove({ onRemove, children }: { onRemove: () => void; children: ReactNode }) {
    const row = useRef<HTMLDivElement>(null);
    const hint = useRef<HTMLSpanElement>(null);
    const latest = useRef(onRemove);
    latest.current = onRemove;

    useEffect(() => {
        const element = row.current;
        if (!element) return;
        let timer = 0;

        const stop = onDrag(element, {
            direction: 'left',
            canStart: (target) => !target.closest('input, select, textarea'),
            onMove: (distance) => {
                window.clearTimeout(timer);
                if (hint.current) hint.current.style.visibility = 'visible';
                element.style.transition = 'none';
                element.style.transform = `translateX(${-distance}px)`;
            },
            onEnd: (distance, speed) => {
                const removed = distance > element.offsetWidth * 0.4 || (distance > 60 && speed > 0.6);
                element.style.transition = 'transform 180ms ease-out';
                element.style.transform = removed ? 'translateX(-100%)' : '';
                timer = window.setTimeout(() => {
                    if (removed) latest.current();
                    else if (hint.current) hint.current.style.visibility = '';
                }, 180);
            },
        });

        return () => {
            stop();
            window.clearTimeout(timer);
        };
    }, []);

    return (
        <div className="relative overflow-hidden rounded-xl lg:rounded-lg">
            <span
                ref={hint}
                aria-hidden="true"
                className="invisible absolute inset-0 flex items-center justify-end gap-1.5 bg-rose-600 pr-4 text-xs font-semibold text-white"
            >
                <Icon name="trash" className="size-4" /> Hapus
            </span>
            <div ref={row} className="relative touch-pan-y">
                {children}
            </div>
        </div>
    );
}
