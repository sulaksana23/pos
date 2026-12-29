import { type RefObject, useCallback, useEffect, useRef } from 'react';

import { atTop, onDrag } from './drag';

const CLOSE_MS = 220;

/** Sheets sit at the bottom below this width and are ordinary dialogs above it. */
export function isPhoneLayout(): boolean {
    return window.matchMedia('(max-width: 1023px)').matches;
}

/** Lets a bottom sheet be dragged down to close. Returns a close that slides it away first. */
export function useSwipeDown(sheet: RefObject<HTMLElement | null>, onClose: () => void): () => void {
    const latest = useRef(onClose);
    latest.current = onClose;
    const timer = useRef(0);

    const close = useCallback(() => {
        const element = sheet.current;
        if (!element || !isPhoneLayout()) {
            latest.current();
            return;
        }
        window.clearTimeout(timer.current);
        element.style.transition = `transform ${CLOSE_MS}ms ease-in`;
        element.style.transform = 'translateY(100%)';
        timer.current = window.setTimeout(() => {
            latest.current();
            // A sheet that stays mounted goes back to its own classes once those say it is closed.
            requestAnimationFrame(() => {
                element.style.transition = '';
                element.style.transform = '';
            });
        }, CLOSE_MS);
    }, [sheet]);

    useEffect(() => {
        const element = sheet.current;
        if (!element) return;

        const stop = onDrag(element, {
            direction: 'down',
            canStart: (target) => isPhoneLayout() && atTop(target, element),
            onMove: (distance) => {
                element.style.animation = 'none';
                element.style.transition = 'none';
                element.style.transform = `translateY(${distance}px)`;
            },
            onEnd: (distance, speed) => {
                if (distance > element.offsetHeight * 0.3 || (distance > 40 && speed > 0.5)) {
                    close();
                    return;
                }
                element.style.transition = 'transform 200ms ease-out';
                element.style.transform = '';
            },
        });

        return () => {
            stop();
            window.clearTimeout(timer.current);
        };
    }, [sheet, close]);

    return close;
}
