type DragOptions = {
    direction: 'down' | 'left';
    canStart?: (target: Element) => boolean;
    /** Distance moved so far in the drag's direction, never negative. */
    onMove: (distance: number) => void;
    /** Distance and speed (px per ms) when the finger lifts; both 0 when the touch was cancelled. */
    onEnd: (distance: number, speed: number) => void;
};

/** How far a finger moves before we decide whether it is dragging or scrolling. */
const SLOP = 5;

/** Follows one finger in one direction and leaves every other movement to the browser. */
export function onDrag(element: HTMLElement, { direction, canStart, onMove, onEnd }: DragOptions): () => void {
    let start: { x: number; y: number } | null = null;
    let dragging = false;
    let distance = 0;
    let last = { distance: 0, at: 0 };
    let speed = 0;

    const begin = (event: TouchEvent) => {
        if (dragging) finish(false);
        start = null;
        if (event.touches.length !== 1 || !(event.target instanceof Element)) return;
        if (canStart && !canStart(event.target)) return;
        start = { x: event.touches[0].clientX, y: event.touches[0].clientY };
        distance = 0;
        speed = 0;
        last = { distance: 0, at: event.timeStamp };
    };

    const move = (event: TouchEvent) => {
        if (!start) return;
        const x = event.touches[0].clientX - start.x;
        const y = event.touches[0].clientY - start.y;

        if (!dragging) {
            if (Math.hypot(x, y) < SLOP) return;
            const along = direction === 'down' ? y : -x;
            const across = Math.abs(direction === 'down' ? x : y);
            if (along <= across || !event.cancelable) {
                start = null;
                return;
            }
            dragging = true;
        }

        if (event.cancelable) event.preventDefault();
        distance = Math.max(direction === 'down' ? y : -x, 0);
        const elapsed = event.timeStamp - last.at;
        if (elapsed > 0) speed = (distance - last.distance) / elapsed;
        last = { distance, at: event.timeStamp };
        onMove(distance);
    };

    const finish = (completed: boolean) => {
        start = null;
        if (!dragging) return;
        dragging = false;
        if (completed) onEnd(distance, speed);
        else onEnd(0, 0);
    };
    const end = () => finish(true);
    const cancel = () => finish(false);

    element.addEventListener('touchstart', begin, { passive: true });
    element.addEventListener('touchmove', move, { passive: false });
    element.addEventListener('touchend', end);
    element.addEventListener('touchcancel', cancel);

    return () => {
        element.removeEventListener('touchstart', begin);
        element.removeEventListener('touchmove', move);
        element.removeEventListener('touchend', end);
        element.removeEventListener('touchcancel', cancel);
    };
}

/** Whether everything that scrolls between the touched element and its container is at the top. */
export function atTop(target: Element, container: Element): boolean {
    for (let node: Element | null = target; node; node = node.parentElement) {
        if (node.scrollTop > 0) return false;
        if (node === container) break;
    }

    return true;
}
