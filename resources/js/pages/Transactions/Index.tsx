import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

import Icon from '../../components/Icon';
import Pagination from '../../components/Pagination';
import AppLayout from '../../layouts/AppLayout';
import { rupiah } from '../../lib/format';
import type { Paginator } from '../../types';

type TransactionRow = {
    id: number;
    receipt_no: string;
    created_at: string;
    cashier: string;
    items_count: number;
    items_qty: number;
    total: number;
    payment_method_label: string;
    order_label: string;
    status: 'completed' | 'voided';
};

type Summary = { count: number; total: number; items: number };
type Filters = { q: string | null; from: string | null; to: string | null };

export default function Index({
    transactions,
    summary,
    filters,
}: {
    transactions: Paginator<TransactionRow>;
    summary: Summary;
    filters: Filters;
}) {
    const [query, setQuery] = useState(filters.q ?? '');
    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to ?? '');
    const hasFilters = Boolean(filters.q || filters.from || filters.to);

    function apply(event: React.FormEvent) {
        event.preventDefault();

        router.get(
            '/transactions',
            Object.fromEntries(Object.entries({ q: query, from, to }).filter(([, value]) => value !== '')),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    function reset() {
        setQuery('');
        setFrom('');
        setTo('');
        router.get('/transactions', {}, { preserveState: true, preserveScroll: true, replace: true });
    }

    return (
        <AppLayout title="Riwayat Transaksi">
            <Head title="Riwayat Transaksi" />

            <div className="flex flex-wrap items-end justify-between gap-2.5">
                <div>
                    <h2 className="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900">
                        <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                            <Icon name="receipt" className="h-4 w-4" />
                        </span>
                        Riwayat Transaksi
                    </h2>
                    <p className="mt-0.5 text-xs text-slate-500">
                        Semua transaksi yang boleh kamu lihat, terbaru di atas.
                    </p>
                </div>

                <div className="flex items-center gap-1.5 text-[11px] font-medium text-slate-500">
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1">
                        <span className="h-1.5 w-1.5 rounded-full bg-cyan-500" />
                        {summary.count} transaksi
                    </span>
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1">
                        <span className="h-1.5 w-1.5 rounded-full bg-slate-300" />
                        {summary.items} item
                    </span>
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2 py-1 text-emerald-700">
                        Omzet {rupiah(summary.total)}
                    </span>
                </div>
            </div>

            <form onSubmit={apply} className="mt-3 rounded-xl border border-slate-200 bg-white p-3">
                <div className="flex flex-wrap items-end gap-2">
                    <div className="min-w-[180px] flex-1">
                        <label htmlFor="q" className="mb-1 block text-[11px] font-medium text-slate-600">
                            Cari nomor struk
                        </label>
                        <input
                            id="q"
                            type="text"
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            placeholder="mis. TRX-20261224"
                            className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-slate-800 outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15"
                        />
                    </div>
                    <div>
                        <label htmlFor="from" className="mb-1 block text-[11px] font-medium text-slate-600">
                            Dari tanggal
                        </label>
                        <input
                            id="from"
                            type="date"
                            value={from}
                            onChange={(event) => setFrom(event.target.value)}
                            className="h-9 rounded-lg border border-slate-200 bg-white px-2 text-xs text-slate-700 tabular-nums outline-none focus:border-cyan-500"
                        />
                    </div>
                    <div>
                        <label htmlFor="to" className="mb-1 block text-[11px] font-medium text-slate-600">
                            Sampai tanggal
                        </label>
                        <input
                            id="to"
                            type="date"
                            value={to}
                            onChange={(event) => setTo(event.target.value)}
                            className="h-9 rounded-lg border border-slate-200 bg-white px-2 text-xs text-slate-700 tabular-nums outline-none focus:border-cyan-500"
                        />
                    </div>
                    <button
                        type="submit"
                        className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white transition hover:bg-cyan-700"
                    >
                        <Icon name="search" className="h-3.5 w-3.5" /> Filter
                    </button>
                    {hasFilters && (
                        <button
                            type="button"
                            onClick={reset}
                            className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                        >
                            Reset
                        </button>
                    )}
                </div>
            </form>

            <div className="mt-2.5 overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-xs">
                        <thead className="border-b border-slate-100 bg-slate-50/50">
                            <tr>
                                <th className="px-3 py-2 text-[11px] font-semibold text-slate-500">No. Struk</th>
                                <th className="px-3 py-2 text-[11px] font-semibold text-slate-500">Waktu</th>
                                <th className="px-3 py-2 text-[11px] font-semibold text-slate-500">Kasir</th>
                                <th className="px-3 py-2 text-center text-[11px] font-semibold text-slate-500">Item</th>
                                <th className="px-3 py-2 text-center text-[11px] font-semibold text-slate-500">
                                    Status
                                </th>
                                <th className="px-3 py-2 text-right text-[11px] font-semibold text-slate-500">Total</th>
                                <th className="px-3 py-2 text-right text-[11px] font-semibold text-slate-500">Aksi</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 text-slate-600">
                            {transactions.data.map((transaction) => (
                                <tr key={transaction.id} className="transition hover:bg-slate-50/70">
                                    <td className="px-3 py-2 font-mono text-[11px] font-medium text-slate-700">
                                        <Link href={`/transactions/${transaction.id}`} className="hover:text-cyan-700">
                                            {transaction.receipt_no}
                                        </Link>
                                        <span className="mt-0.5 block font-sans text-[10px] text-slate-400">
                                            {transaction.order_label}
                                        </span>
                                    </td>
                                    <td className="px-3 py-2 whitespace-nowrap tabular-nums">
                                        {transaction.created_at}
                                    </td>
                                    <td className="px-3 py-2">{transaction.cashier}</td>
                                    <td className="px-3 py-2 text-center tabular-nums">{transaction.items_qty} item</td>
                                    <td className="px-3 py-2 text-center">
                                        {transaction.status === 'voided' ? (
                                            <span className="rounded-full bg-rose-50 px-2 py-0.5 text-[10px] font-semibold text-rose-700">
                                                Dibatalkan
                                            </span>
                                        ) : (
                                            <span className="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700">
                                                Lunas
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-3 py-2 text-right font-semibold text-slate-800 tabular-nums">
                                        {rupiah(transaction.total)}
                                    </td>
                                    <td className="px-3 py-2 text-right whitespace-nowrap">
                                        <div className="inline-flex items-center overflow-hidden rounded-lg border border-slate-200 bg-white">
                                            <Link
                                                href={`/transactions/${transaction.id}`}
                                                className="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold text-cyan-700 transition hover:bg-cyan-50"
                                            >
                                                Detail
                                            </Link>
                                            <span className="h-4 w-px bg-slate-200" />
                                            <a
                                                href={`/transactions/${transaction.id}/receipt`}
                                                target="_blank"
                                                rel="noopener"
                                                className="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold text-slate-600 transition hover:bg-slate-50"
                                            >
                                                Struk
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                            {transactions.data.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="px-4 py-10 text-center text-xs text-slate-400">
                                        {hasFilters ? (
                                            'Tidak ada transaksi yang cocok dengan filter.'
                                        ) : (
                                            <>
                                                Belum ada transaksi. Mulai dari menu{' '}
                                                <Link
                                                    href="/kasir"
                                                    className="font-semibold text-cyan-600 hover:text-cyan-700"
                                                >
                                                    Kasir
                                                </Link>
                                                .
                                            </>
                                        )}
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            <Pagination links={transactions.links} />
        </AppLayout>
    );
}
