import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/** A fast answer shows no skeleton, so pages don't flicker. */
const DELAY = 120;

/** The path being opened from here, once it has taken long enough to need a placeholder. */
export function useOpeningPath(): string | null {
    const [opening, setOpening] = useState<string | null>(null);

    useEffect(() => {
        let timer = 0;
        const stopStart = router.on('start', (event) => {
            const { method, url, prefetch } = event.detail.visit;
            if (method !== 'get' || prefetch || url.pathname === window.location.pathname) return;
            window.clearTimeout(timer);
            timer = window.setTimeout(() => setOpening(url.pathname), DELAY);
        });
        const stopFinish = router.on('finish', () => {
            window.clearTimeout(timer);
            setOpening(null);
        });

        return () => {
            window.clearTimeout(timer);
            stopStart();
            stopFinish();
        };
    }, []);

    return opening;
}

/** Gray shapes in the layout of the page that is loading. */
export default function PageSkeleton({ path }: { path: string }) {
    return (
        <div role="status" aria-label="Memuat halaman" className="lg:hidden">
            {path === '/kasir' ? (
                <>
                    <div className="skeleton h-10 rounded-full" />
                    <div className="mt-3 flex gap-2 overflow-hidden">
                        {[0, 1, 2, 3].map((index) => (
                            <div key={index} className="skeleton h-9 w-20 shrink-0 rounded-full" />
                        ))}
                    </div>
                    <div className="mt-3 grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                        {[0, 1, 2, 3, 4, 5].map((index) => (
                            <div key={index} className="rounded-2xl bg-white p-3">
                                <div className="skeleton aspect-[4/3] rounded-xl" />
                                <div className="skeleton mt-3 h-3.5 w-3/4 rounded-full" />
                                <div className="skeleton mt-2 h-3.5 w-1/2 rounded-full" />
                            </div>
                        ))}
                    </div>
                </>
            ) : (
                <>
                    <div className="skeleton h-5 w-40 rounded-full" />
                    <div className="skeleton mt-2 h-3.5 w-56 rounded-full" />
                    <div className="mt-4 space-y-2.5">
                        {[0, 1, 2, 3, 4, 5].map((index) => (
                            <div key={index} className="flex items-center gap-3 rounded-2xl bg-white p-3.5">
                                <div className="skeleton size-12 shrink-0 rounded-xl" />
                                <div className="flex-1">
                                    <div className="skeleton h-3.5 w-2/3 rounded-full" />
                                    <div className="skeleton mt-2 h-3.5 w-1/3 rounded-full" />
                                </div>
                            </div>
                        ))}
                    </div>
                </>
            )}
        </div>
    );
}
