import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

import Fab from '../../components/Fab';
import Icon from '../../components/Icon';
import Pagination from '../../components/Pagination';
import AppLayout from '../../layouts/AppLayout';
import { number } from '../../lib/format';
import type { Paginator } from '../../types';

type AdjustmentRow = {
    id: number;
    created_at: string;
    product_name: string;
    product_sku: string;
    qty_before: number;
    qty_change: number;
    qty_after: number;
    reason: string;
    reason_label: string;
    note: string | null;
    user: string;
};

type Summary = { count: number; in: number; out: number };

export default function Index({
    adjustments,
    summary,
    q,
}: {
    adjustments: Paginator<AdjustmentRow>;
    summary: Summary;
    q: string | null;
}) {
    const [query, setQuery] = useState(q ?? '');

    function apply(event: React.FormEvent) {
        event.preventDefault();
        router.get('/stock-adjustments', query ? { q: query } : {}, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    return (
        <AppLayout title="Penyesuaian Stok" fab={<Fab href="/stock-adjustments/create" label="Sesuaikan stok" />}>
            <Head title="Penyesuaian Stok" />

            <div className="flex flex-wrap items-center justify-between gap-2.5">
                <div>
                    <h2 className="page-title max-md:hidden">
                        <span className="page-icon">
                            <Icon name="refresh" className="size-4" />
                        </span>
                        Penyesuaian Stok
                    </h2>
                    <p className="page-subtitle">Riwayat koreksi stok manual dan impor massal.</p>
                </div>

                <div className="flex flex-wrap items-center gap-1.5 text-[11px] font-medium text-slate-500">
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1">
                        {number(summary.count)} catatan
                    </span>
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2 py-1 text-emerald-700">
                        Masuk +{number(summary.in)}
                    </span>
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-rose-200 bg-rose-50 px-2 py-1 text-rose-700">
                        Keluar -{number(summary.out)}
                    </span>
                    <a
                        href="/stock-adjustments/export"
                        className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                    >
                        <Icon name="download" className="size-3.5" /> Ekspor CSV
                    </a>
                    <Link
                        href="/stock-adjustments/create"
                        className="hidden lg:inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white transition hover:bg-cyan-700"
                    >
                        <Icon name="plus" className="size-3.5" /> Sesuaikan Stok
                    </Link>
                </div>
            </div>

            <form onSubmit={apply} className="mt-3 flex flex-wrap items-end gap-2 card p-3">
                <div className="min-w-[200px] flex-1">
                    <label htmlFor="q" className="field-label">
                        Cari nama atau SKU produk
                    </label>
                    <input
                        id="q"
                        type="text"
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        className="field"
                    />
                </div>
                <button
                    type="submit"
                    className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                >
                    <Icon name="search" className="size-3.5" /> Cari
                </button>
            </form>

            <div className="mt-3 overflow-hidden card">
                <table className="stack-table w-full text-xs">
                    <thead className="bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                        <tr>
                            <th className="px-3 py-2 text-left">Waktu</th>
                            <th className="px-3 py-2 text-left">Produk</th>
                            <th className="px-3 py-2 text-right">Sebelum</th>
                            <th className="px-3 py-2 text-right">Perubahan</th>
                            <th className="px-3 py-2 text-right">Sesudah</th>
                            <th className="px-3 py-2 text-left">Alasan</th>
                            <th className="px-3 py-2 text-left">Oleh</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {adjustments.data.length === 0 && (
                            <tr>
                                <td colSpan={7} className="px-3 py-6 text-center text-slate-400">
                                    Belum ada penyesuaian stok.
                                </td>
                            </tr>
                        )}
                        {adjustments.data.map((row) => (
                            <tr key={row.id}>
                                <td data-label="Waktu" className="px-3 py-2 tabular-nums text-slate-500">
                                    {row.created_at}
                                </td>
                                <td className="stack-title px-3 py-2">
                                    <p className="font-medium text-slate-800">{row.product_name}</p>
                                    <p className="text-[11px] text-slate-400">{row.product_sku}</p>
                                </td>
                                <td data-label="Sebelum" className="px-3 py-2 text-right tabular-nums text-slate-500">
                                    {number(row.qty_before)}
                                </td>
                                <td
                                    data-label="Perubahan"
                                    className={`px-3 py-2 text-right font-semibold tabular-nums ${
                                        row.qty_change > 0 ? 'text-emerald-600' : 'text-rose-600'
                                    }`}
                                >
                                    {row.qty_change > 0 ? '+' : ''}
                                    {number(row.qty_change)}
                                </td>
                                <td
                                    data-label="Sesudah"
                                    className="px-3 py-2 text-right font-medium tabular-nums text-slate-800"
                                >
                                    {number(row.qty_after)}
                                </td>
                                <td data-label="Alasan" className="px-3 py-2 text-slate-600">
                                    {row.reason_label}
                                    {row.note && <p className="text-[11px] text-slate-400">{row.note}</p>}
                                </td>
                                <td data-label="Oleh" className="px-3 py-2 text-slate-600">
                                    {row.user}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <Pagination links={adjustments.links} />
        </AppLayout>
    );
}
