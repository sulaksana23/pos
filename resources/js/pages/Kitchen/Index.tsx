import { Head, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import Icon from '../../components/Icon';
import { echo, echoConnected } from '../../echo';
import AppLayout from '../../layouts/AppLayout';
import { patchJson } from '../../lib/http';

type KitchenItem = {
    id: number;
    product_name: string;
    product_category: string | null;
    qty: number;
    note: string | null;
    modifiers: string | null;
};
type KitchenTicket = {
    id: number;
    ticket_no: string;
    status: 'pending' | 'cooking' | 'ready' | 'completed';
    status_label: string;
    label: string;
    paid: boolean;
    created_at: string;
    age_minutes: number;
    note: string | null;
    items: KitchenItem[];
};
type Columns = { pending: KitchenTicket[]; cooking: KitchenTicket[]; ready: KitchenTicket[] };
type Stats = { pending: number; cooking: number; ready: number; completed_today: number };

const columnMeta: {
    key: keyof Columns;
    title: string;
    hint: string;
    dot: string;
    next?: { status: string; label: string };
    back?: { status: string; label: string };
}[] = [
    {
        key: 'pending',
        title: 'Antri',
        hint: 'Belum mulai dimasak',
        dot: 'bg-amber-500',
        next: { status: 'cooking', label: 'Mulai Masak' },
    },
    {
        key: 'cooking',
        title: 'Dimasak',
        hint: 'Sedang dikerjakan',
        dot: 'bg-cyan-500',
        next: { status: 'ready', label: 'Siap Diambil' },
        back: { status: 'pending', label: 'Kembalikan' },
    },
    {
        key: 'ready',
        title: 'Siap',
        hint: 'Menunggu diambil',
        dot: 'bg-emerald-500',
        next: { status: 'completed', label: 'Selesai' },
        back: { status: 'cooking', label: 'Kembalikan' },
    },
];

export default function Index({ columns, stats, signature }: { columns: Columns; stats: Stats; signature: string }) {
    const [busyId, setBusyId] = useState<number | null>(null);
    const [error, setError] = useState('');

    useEffect(() => {
        let lastPolledAt = 0;

        async function poll() {
            if (document.hidden) return;

            lastPolledAt = Date.now();

            const result = await getFeed();
            if (result && result.signature !== signature) {
                router.reload({ only: ['columns', 'stats', 'signature'] });
            }
        }

        // Fallback polling: every 8 seconds, or every 30 while the WebSocket is connected.
        const timer = window.setInterval(() => {
            const interval = echoConnected() ? 30000 : 8000;

            if (Date.now() - lastPolledAt >= interval - 500) {
                void poll();
            }
        }, 8000);

        const channel = echo?.private('kitchen');
        channel?.listen('.kitchen.changed', () => {
            void poll();
        });

        return () => {
            window.clearInterval(timer);
            if (channel) echo?.leave('kitchen');
        };
    }, [signature]);

    async function getFeed(): Promise<{ signature: string } | null> {
        try {
            const response = await fetch('/kitchen/feed', { headers: { Accept: 'application/json' } });
            if (!response.ok) return null;
            return (await response.json()) as { signature: string };
        } catch {
            return null;
        }
    }

    async function move(ticket: KitchenTicket, status: string) {
        setBusyId(ticket.id);
        setError('');
        const result = await patchJson(`/kitchen/${ticket.id}/status`, { status });
        setBusyId(null);
        if (!result.ok) {
            const data = result.data as { message?: string; errors?: Record<string, string[]> };
            const first = data.errors ? Object.values(data.errors).flat()[0] : data.message;
            setError(first ?? 'Status tiket tidak bisa diubah.');
            return;
        }
        router.reload({ only: ['columns', 'stats', 'signature'] });
    }

    const chips = [
        { label: `${stats.pending} antri`, tone: 'border-amber-200 bg-amber-50 text-amber-700' },
        { label: `${stats.cooking} dimasak`, tone: 'border-cyan-200 bg-cyan-50 text-cyan-700' },
        { label: `${stats.ready} siap`, tone: 'border-emerald-200 bg-emerald-50 text-emerald-700' },
        { label: `${stats.completed_today} selesai hari ini`, tone: 'border-slate-200 bg-white text-slate-500' },
    ];

    return (
        <AppLayout title="Dapur">
            <Head title="Dapur" />

            <div className="flex flex-wrap items-center justify-between gap-2.5">
                <div>
                    <h2 className="page-title max-md:hidden">
                        <span className="page-icon">
                            <Icon name="fire" className="size-4" />
                        </span>
                        Dapur
                    </h2>
                    <p className="page-subtitle">
                        Tiket pesanan masuk yang perlu disiapkan. Halaman ini memuat ulang otomatis saat ada tiket baru.
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-1.5 text-[11px] font-medium">
                    {chips.map((chip) => (
                        <span key={chip.label} className={`rounded-full border px-2 py-1 ${chip.tone}`}>
                            {chip.label}
                        </span>
                    ))}
                    <button
                        type="button"
                        onClick={() => router.reload()}
                        className="inline-flex h-7 items-center gap-1 rounded-full border border-slate-200 bg-white px-2 text-slate-500 hover:border-cyan-300"
                    >
                        <Icon name="refresh" className="size-3" /> Muat ulang
                    </button>
                </div>
            </div>

            {error && (
                <p className="mt-2.5 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] font-medium text-rose-700">
                    {error}
                </p>
            )}

            <div className="mt-3 grid items-start gap-2.5 lg:grid-cols-3">
                {columnMeta.map((meta) => {
                    const tickets = columns[meta.key];

                    return (
                        <div key={meta.key} className="overflow-hidden card">
                            <div className="flex items-center justify-between border-b border-slate-100 px-3 py-2">
                                <h3 className="flex items-center gap-1.5 text-xs font-semibold text-slate-800">
                                    <span className={`size-2 rounded-full ${meta.dot}`} />
                                    {meta.title}
                                    <span className="rounded-full bg-slate-100 px-1.5 text-[10px] font-semibold text-slate-500">
                                        {tickets.length}
                                    </span>
                                </h3>
                                <span className="text-[10px] text-slate-400">{meta.hint}</span>
                            </div>

                            <div className="space-y-2 p-2.5">
                                {tickets.length === 0 && (
                                    <p className="rounded-lg border border-dashed border-slate-200 px-3 py-6 text-center text-[11px] text-slate-400">
                                        Tidak ada tiket.
                                    </p>
                                )}

                                {tickets.map((ticket) => (
                                    <div key={ticket.id} className="card p-2.5">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="text-xs font-semibold text-slate-800">
                                                    <span className="font-mono text-[11px] text-slate-500">
                                                        {ticket.ticket_no}
                                                    </span>{' '}
                                                    · {ticket.label}
                                                </p>
                                                <p className="mt-0.5 text-[10px] text-slate-400">
                                                    {ticket.created_at} · {ticket.age_minutes} menit lalu
                                                    <span
                                                        className={`ml-1 rounded-full px-1.5 py-0.5 text-[9px] font-semibold ${
                                                            ticket.paid
                                                                ? 'bg-emerald-50 text-emerald-700'
                                                                : 'bg-amber-50 text-amber-700'
                                                        }`}
                                                    >
                                                        {ticket.paid ? 'Lunas' : 'Belum bayar'}
                                                    </span>
                                                </p>
                                            </div>
                                            <a
                                                href={`/kitchen/${ticket.id}/print`}
                                                target="_blank"
                                                rel="noopener"
                                                title="Cetak tiket dapur"
                                                className="flex size-7 shrink-0 items-center justify-center rounded-md border border-slate-200 text-slate-500 hover:border-cyan-300 hover:text-cyan-700"
                                            >
                                                <Icon name="printer" className="size-3.5" />
                                            </a>
                                            <a
                                                href={`/kitchen/${ticket.id}/labels`}
                                                target="_blank"
                                                rel="noopener"
                                                title="Cetak label gelas"
                                                className="flex size-7 shrink-0 items-center justify-center rounded-md border border-slate-200 text-slate-500 hover:border-cyan-300 hover:text-cyan-700"
                                            >
                                                <Icon name="tag" className="size-3.5" />
                                            </a>
                                        </div>

                                        {ticket.note && (
                                            <p className="mt-1.5 rounded-md bg-amber-50 px-2 py-1 text-[11px] text-amber-800">
                                                {ticket.note}
                                            </p>
                                        )}

                                        <ul className="mt-2 space-y-1">
                                            {ticket.items.map((item) => (
                                                <li key={item.id} className="text-[11px] text-slate-700">
                                                    <span className="font-semibold">{item.qty}×</span>{' '}
                                                    {item.product_name}
                                                    {item.modifiers && (
                                                        <span className="block pl-4 text-[10px] text-cyan-700">
                                                            {item.modifiers}
                                                        </span>
                                                    )}
                                                    {item.note && (
                                                        <span className="block pl-4 text-[10px] font-medium text-rose-600">
                                                            Catatan: {item.note}
                                                        </span>
                                                    )}
                                                </li>
                                            ))}
                                        </ul>

                                        <div className="mt-2 flex items-center gap-1.5">
                                            {meta.next && (
                                                <button
                                                    type="button"
                                                    disabled={busyId === ticket.id}
                                                    onClick={() => move(ticket, meta.next!.status)}
                                                    className="inline-flex h-7 flex-1 items-center justify-center rounded-md bg-cyan-600 px-2 text-[11px] font-semibold text-white hover:bg-cyan-700 disabled:opacity-50"
                                                >
                                                    {meta.next.label}
                                                </button>
                                            )}
                                            {meta.back && (
                                                <button
                                                    type="button"
                                                    disabled={busyId === ticket.id}
                                                    onClick={() => move(ticket, meta.back!.status)}
                                                    className="h-7 rounded-md border border-slate-200 px-2 text-[11px] font-semibold text-slate-600 hover:border-slate-300 disabled:opacity-50"
                                                >
                                                    {meta.back.label}
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    );
                })}
            </div>
        </AppLayout>
    );
}
