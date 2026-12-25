import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

import Icon from '../../components/Icon';
import Pagination from '../../components/Pagination';
import AppLayout from '../../layouts/AppLayout';
import { rupiah } from '../../lib/format';
import type { Paginator } from '../../types';

type PurchaseRow = {
    id: number;
    code: string;
    ordered_at: string;
    supplier_name: string;
    status: 'ordered' | 'received' | 'cancelled';
    status_label: string;
    total: number;
    paid_amount: number;
    outstanding: number;
    due_date: string | null;
    is_overdue: boolean;
};

type Summary = { ordered: number; debt: number; overdue: number };

const statusClass: Record<PurchaseRow['status'], string> = {
    ordered: 'border-amber-200 bg-amber-50 text-amber-700',
    received: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    cancelled: 'border-slate-200 bg-slate-100 text-slate-500',
};

export default function Index({
    purchases,
    summary,
    suppliers,
    filters,
}: {
    purchases: Paginator<PurchaseRow>;
    summary: Summary;
    suppliers: { id: number; name: string }[];
    filters: { status: string | null; supplier_id: number | null; unpaid: boolean };
}) {
    const [status, setStatus] = useState(filters.status ?? '');
    const [supplierId, setSupplierId] = useState(filters.supplier_id ? String(filters.supplier_id) : '');
    const [unpaid, setUnpaid] = useState(filters.unpaid);

    const inputClass =
        'h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-slate-800 outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15';

    function apply(event: React.FormEvent) {
        event.preventDefault();

        router.get(
            '/purchases',
            Object.fromEntries(
                Object.entries({
                    status,
                    supplier_id: supplierId,
                    unpaid: unpaid ? '1' : '',
                }).filter(([, value]) => value !== ''),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    return (
        <AppLayout title="Pembelian">
            <Head title="Pembelian" />

            <div className="flex flex-wrap items-center justify-between gap-2.5">
                <div>
                    <h2 className="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900">
                        <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                            <Icon name="box" className="h-4 w-4" />
                        </span>
                        Pembelian
                    </h2>
                    <p className="mt-0.5 text-xs text-slate-500">
                        Pesanan pembelian ke supplier. Stok bertambah saat barang diterima.
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-1.5 text-[11px] font-medium text-slate-500">
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-2 py-1 text-amber-700">
                        {summary.ordered} dipesan
                    </span>
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-rose-200 bg-rose-50 px-2 py-1 text-rose-700">
                        Hutang {rupiah(summary.debt)}
                    </span>
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1">
                        {summary.overdue} jatuh tempo
                    </span>
                    <Link
                        href="/purchases/create"
                        className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white transition hover:bg-cyan-700"
                    >
                        <Icon name="plus" className="h-3.5 w-3.5" /> Buat Pembelian
                    </Link>
                </div>
            </div>

            <form
                onSubmit={apply}
                className="mt-3 flex flex-wrap items-end gap-2 rounded-xl border border-slate-200 bg-white p-3"
            >
                <div>
                    <label htmlFor="status" className="mb-1 block text-[11px] font-medium text-slate-600">
                        Status
                    </label>
                    <select
                        id="status"
                        value={status}
                        onChange={(event) => setStatus(event.target.value)}
                        className={`${inputClass} w-32`}
                    >
                        <option value="">Semua</option>
                        <option value="ordered">Dipesan</option>
                        <option value="received">Diterima</option>
                        <option value="cancelled">Dibatalkan</option>
                    </select>
                </div>
                <div>
                    <label htmlFor="supplier_id" className="mb-1 block text-[11px] font-medium text-slate-600">
                        Supplier
                    </label>
                    <select
                        id="supplier_id"
                        value={supplierId}
                        onChange={(event) => setSupplierId(event.target.value)}
                        className={`${inputClass} w-44`}
                    >
                        <option value="">Semua</option>
                        {suppliers.map((supplier) => (
                            <option key={supplier.id} value={supplier.id}>
                                {supplier.name}
                            </option>
                        ))}
                    </select>
                </div>
                <label className="flex h-9 items-center gap-2 text-xs text-slate-700">
                    <input
                        type="checkbox"
                        checked={unpaid}
                        onChange={(event) => setUnpaid(event.target.checked)}
                        className="h-4 w-4 rounded border-slate-300 text-cyan-600"
                    />
                    Hanya yang belum lunas
                </label>
                <button
                    type="submit"
                    className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                >
                    <Icon name="filter" className="h-3.5 w-3.5" /> Terapkan
                </button>
            </form>

            <div className="mt-3 overflow-hidden rounded-xl border border-slate-200 bg-white">
                <table className="w-full text-xs">
                    <thead className="bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                        <tr>
                            <th className="px-3 py-2 text-left">Kode</th>
                            <th className="px-3 py-2 text-left">Supplier</th>
                            <th className="px-3 py-2 text-left">Tanggal</th>
                            <th className="px-3 py-2 text-left">Status</th>
                            <th className="px-3 py-2 text-right">Total</th>
                            <th className="px-3 py-2 text-right">Sisa</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {purchases.data.length === 0 && (
                            <tr>
                                <td colSpan={6} className="px-3 py-6 text-center text-slate-400">
                                    Belum ada pembelian.
                                </td>
                            </tr>
                        )}
                        {purchases.data.map((purchase) => (
                            <tr key={purchase.id} className="hover:bg-slate-50/70">
                                <td className="px-3 py-2 font-medium text-cyan-700">
                                    <Link href={`/purchases/${purchase.id}`}>{purchase.code}</Link>
                                </td>
                                <td className="px-3 py-2 text-slate-700">{purchase.supplier_name}</td>
                                <td className="px-3 py-2 tabular-nums text-slate-600">
                                    {purchase.ordered_at}
                                    {purchase.due_date && (
                                        <span
                                            className={
                                                purchase.is_overdue
                                                    ? 'block text-[11px] text-rose-600'
                                                    : 'block text-[11px] text-slate-400'
                                            }
                                        >
                                            tempo {purchase.due_date}
                                        </span>
                                    )}
                                </td>
                                <td className="px-3 py-2">
                                    <span
                                        className={`rounded-full border px-2 py-0.5 text-[10px] font-semibold ${statusClass[purchase.status]}`}
                                    >
                                        {purchase.status_label}
                                    </span>
                                </td>
                                <td className="px-3 py-2 text-right tabular-nums text-slate-700">
                                    {rupiah(purchase.total)}
                                </td>
                                <td className="px-3 py-2 text-right tabular-nums font-medium text-rose-600">
                                    {rupiah(purchase.outstanding)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <Pagination links={purchases.links} />
        </AppLayout>
    );
}
