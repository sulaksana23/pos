import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

import { atTop, onDrag } from '../lib/drag';
import Icon from './Icon';

const TRIGGER = 64;

/** Goes first inside a scrolling element: pulling that element down at its top reloads the page's data. */
export default function PullToRefresh() {
    const spacer = useRef<HTMLDivElement>(null);
    const busy = useRef(false);
    const [refreshing, setRefreshing] = useState(false);

    useEffect(() => {
        const element = spacer.current;
        const scroller = element?.parentElement;
        if (!element || !scroller) return;

        const settle = (height: number) => {
            element.style.transition = 'height 200ms ease-out';
            element.style.height = `${height}px`;
            element.style.setProperty('--pull', height > 0 ? '1' : '0');
        };

        return onDrag(scroller, {
            direction: 'down',
            canStart: (target) => !busy.current && !target.closest('.fixed') && atTop(target, scroller),
            onMove: (distance) => {
                // Moves slower than the finger, so it feels like stretching.
                const height = Math.min(distance * 0.5, 96);
                element.style.transition = 'none';
                element.style.height = `${height}px`;
                element.style.setProperty('--pull', String(Math.min(height / TRIGGER, 1)));
            },
            onEnd: () => {
                if (element.offsetHeight < TRIGGER) {
                    settle(0);
                    return;
                }
                busy.current = true;
                setRefreshing(true);
                settle(48);
                router.reload({
                    onFinish: () => {
                        busy.current = false;
                        setRefreshing(false);
                        settle(0);
                    },
                });
            },
        });
    }, []);

    return (
        <div
            ref={spacer}
            role="status"
            aria-label={refreshing ? 'Memuat ulang' : undefined}
            className="flex h-0 shrink-0 items-center justify-center overflow-hidden print:hidden"
        >
            <span
                className="flex size-9 items-center justify-center rounded-full bg-white text-cyan-600 shadow-md ring-1 ring-slate-200/70"
                style={{ opacity: 'var(--pull, 0)', transform: 'rotate(calc(var(--pull, 0) * 180deg))' }}
            >
                <Icon name="refresh" className={`size-4 ${refreshing ? 'animate-spin' : ''}`} />
            </span>
        </div>
    );
}
