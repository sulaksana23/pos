import { Head } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { DISPLAY_CHANNEL, type DisplayState } from '../lib/customerDisplay';
import { number, rupiah } from '../lib/format';

export default function CustomerDisplay({ storeName }: { storeName: string }) {
    const [state, setState] = useState<DisplayState | null>(null);

    useEffect(() => {
        if (typeof BroadcastChannel === 'undefined') return;
        const channel = new BroadcastChannel(DISPLAY_CHANNEL);
        channel.onmessage = (event: MessageEvent<DisplayState>) => setState(event.data);
        return () => channel.close();
    }, []);

    const empty = state === null || (state.kind === 'cart' && state.items.length === 0);

    return (
        <div className="flex min-h-screen flex-col bg-slate-900 p-6 text-white sm:p-10">
            <Head title="Layar Pelanggan" />
            <header className="flex items-center justify-between">
                <h1 className="text-2xl font-semibold tracking-tight">{storeName}</h1>
                <span className="text-sm text-slate-400">Terima kasih sudah berbelanja</span>
            </header>

            {empty && (
                <div className="flex flex-1 items-center justify-center text-center">
                    <p className="text-3xl font-medium text-slate-300">Selamat datang!</p>
                </div>
            )}

            {state?.kind === 'cart' && state.items.length > 0 && (
                <div className="mt-8 flex flex-1 flex-col gap-6 lg:flex-row">
                    <ul className="flex-1 divide-y divide-slate-800 overflow-y-auto">
                        {state.items.map((item, index) => (
                            <li key={index} className="flex items-baseline justify-between gap-4 py-3 text-xl">
                                <span>
                                    <span className="text-slate-400 tabular-nums">{number(item.qty)}×</span> {item.name}
                                    {item.promotion && (
                                        <span className="ml-2 rounded bg-emerald-500/20 px-2 py-0.5 text-sm text-emerald-300">
                                            {item.promotion}
                                        </span>
                                    )}
                                </span>
                                <span className="font-medium tabular-nums">{rupiah(item.total)}</span>
                            </li>
                        ))}
                    </ul>
                    <aside className="rounded-2xl bg-slate-800 p-6 lg:w-96 lg:self-start">
                        <dl className="space-y-2 text-lg text-slate-300">
                            <div className="flex justify-between">
                                <dt>Subtotal</dt>
                                <dd className="tabular-nums">{rupiah(state.subtotal)}</dd>
                            </div>
                            {state.discount > 0 && (
                                <div className="flex justify-between text-emerald-300">
                                    <dt>Hemat</dt>
                                    <dd className="tabular-nums">- {rupiah(state.discount)}</dd>
                                </div>
                            )}
                            {state.tax > 0 && (
                                <div className="flex justify-between">
                                    <dt>Pajak</dt>
                                    <dd className="tabular-nums">{rupiah(state.tax)}</dd>
                                </div>
                            )}
                        </dl>
                        <div className="mt-4 border-t border-slate-700 pt-4">
                            <p className="text-sm text-slate-400">Total</p>
                            <p className="text-5xl font-bold tabular-nums">{rupiah(state.total)}</p>
                        </div>
                    </aside>
                </div>
            )}

            {state?.kind === 'paid' && (
                <div className="flex flex-1 flex-col items-center justify-center gap-3 text-center">
                    <p className="text-lg text-slate-400">{state.receiptNo}</p>
                    <p className="text-3xl font-semibold">Pembayaran berhasil</p>
                    <p className="text-xl text-slate-300">Total {rupiah(state.total)}</p>
                    {state.change > 0 && (
                        <p className="text-5xl font-bold text-emerald-300 tabular-nums">
                            Kembali {rupiah(state.change)}
                        </p>
                    )}
                </div>
            )}
        </div>
    );
}
