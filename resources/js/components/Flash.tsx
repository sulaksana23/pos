import { usePage } from '@inertiajs/react';
import { useState } from 'react';

type Banner = { tone: 'success' | 'error'; message: string };

export default function Flash() {
    const page = usePage();
    const [dismissed, setDismissed] = useState<string[]>([]);

    const banners: Banner[] = [];
    const flash = page.flash as { success?: unknown; error?: unknown };
    const status = (page.props as { status?: unknown }).status;

    if (typeof flash.success === 'string') {
        banners.push({ tone: 'success', message: flash.success });
    }

    if (typeof flash.error === 'string') {
        banners.push({ tone: 'error', message: flash.error });
    }

    if (typeof status === 'string') {
        banners.push({ tone: 'success', message: status });
    }

    const visible = banners.filter((banner) => !dismissed.includes(banner.message));

    if (visible.length === 0) {
        return null;
    }

    return (
        <div className="mb-3 space-y-1.5">
            {visible.map((banner) => (
                <div
                    key={banner.message}
                    role="status"
                    className={`flex animate-slide-down items-center justify-between gap-2 rounded-lg border px-3 py-2 shadow-xs text-xs font-medium ${
                        banner.tone === 'success'
                            ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                            : 'border-rose-200 bg-rose-50 text-rose-700'
                    }`}
                >
                    <span>{banner.message}</span>
                    <button
                        type="button"
                        onClick={() => setDismissed((current) => [...current, banner.message])}
                        className="shrink-0 text-[11px] font-semibold opacity-60 hover:opacity-100"
                    >
                        Tutup
                    </button>
                </div>
            ))}
        </div>
    );
}
