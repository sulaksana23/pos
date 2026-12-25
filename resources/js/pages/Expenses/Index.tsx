import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

import type { Option } from '../../components/ExpenseForm';
import Icon from '../../components/Icon';
import Pagination from '../../components/Pagination';
import AppLayout from '../../layouts/AppLayout';
import { number, rupiah } from '../../lib/format';
import type { Paginator } from '../../types';

type ExpenseRow = {
    id: number;
    date: string;
    category: string;
    category_label: string;
    description: string;
    amount: number;
    payment_method: string;
    payment_method_label: string;
    note: string | null;
    cashier: string;
};

type Summary = { count: number; total: number; cash: number; non_cash: number };

export default function Index({
    expenses,
    summary,
    from,
    to,
    q,
    category,
    method,
    categories,
    methods,
}: {
    expenses: Paginator<ExpenseRow>;
    summary: Summary;
    from: string | null;
    to: string | null;
    q: string | null;
    category: string | null;
    method: string | null;
    categories: Option[];
    methods: Option[];
}) {
    const [query, setQuery] = useState(q ?? '');
    const [fromDate, setFromDate] = useState(from ?? '');
    const [toDate, setToDate] = useState(to ?? '');
    const [selectedCategory, setSelectedCategory] = useState(category ?? '');
    const [selectedMethod, setSelectedMethod] = useState(method ?? '');
    const hasFilters = Boolean(q || from || to || category || method);

    function apply(event: React.FormEvent) {
        event.preventDefault();

        router.get(
            '/expenses',
            Object.fromEntries(
                Object.entries({
                    q: query,
                    from: fromDate,
                    to: toDate,
                    category: selectedCategory,
                    method: selectedMethod,
                }).filter(([, value]) => value !== ''),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    function reset() {
        setQuery('');
        setFromDate('');
        setToDate('');
        setSelectedCategory('');
        setSelectedMethod('');
        router.get('/expenses', {}, { preserveState: true, preserveScroll: true, replace: true });
    }

    function remove(expense: ExpenseRow) {
        if (window.confirm(`Hapus beban ${expense.description}?`)) {
            router.delete(`/expenses/${expense.id}`, { preserveScroll: true });
        }
    }

    const inputClass =
        'h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-slate-800 outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15';
    const labelClass = 'mb-1 block text-[11px] font-medium text-slate-600';

    return (
        <AppLayout title="Beban Operasional">
            <Head title="Beban Operasional" />

            <div className="flex flex-wrap items-center justify-between gap-2.5">
                <div>
                    <h2 className="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900">
                        <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                            <Icon name="banknotes" className="h-4 w-4" />
                        </span>
                        Beban Operasional
                    </h2>
                    <p className="mt-0.5 text-xs text-slate-500">
                        Catat pengeluaran toko agar laba bersih dan arus kas akurat.
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-1.5 text-[11px] font-medium text-slate-500">
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1">
                        <span className="h-1.5 w-1.5 rounded-full bg-cyan-500" />
                        {number(summary.count)} beban
                    </span>
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-rose-200 bg-rose-50 px-2 py-1 text-rose-700">
                        Total {rupiah(summary.total)}
                    </span>
                    <span className="hidden items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1 sm:inline-flex">
                        Tunai {rupiah(summary.cash)} · non-tunai {rupiah(summary.non_cash)}
                    </span>
                    <Link
                        href="/expenses/create"
                        className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white transition hover:bg-cyan-700"
                    >
                        <Icon name="plus" className="h-3.5 w-3.5" /> Catat Beban
                    </Link>
                </div>
            </div>

            <form onSubmit={apply} className="mt-3 rounded-xl border border-slate-200 bg-white p-3">
                <div className="flex flex-wrap items-end gap-2">
                    <div className="min-w-[160px] flex-1">
                        <label htmlFor="q" className={labelClass}>
                            Cari deskripsi
                        </label>
                        <input
                            id="q"
                            type="text"
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            placeholder="mis. listrik"
                            className={inputClass}
                        />
                    </div>
                    <div>
                        <label htmlFor="from" className={labelClass}>
                            Dari
                        </label>
                        <input
                            id="from"
                            type="date"
                            value={fromDate}
                            onChange={(event) => setFromDate(event.target.value)}
                            className={`${inputClass} tabular-nums`}
                        />
                    </div>
                    <div>
                        <label htmlFor="to" className={labelClass}>
                            Sampai
                        </label>
                        <input
                            id="to"
                            type="date"
                            value={toDate}
                            onChange={(event) => setToDate(event.target.value)}
                            className={`${inputClass} tabular-nums`}
                        />
                    </div>
                    <div>
                        <label htmlFor="category" className={labelClass}>
                            Kategori
                        </label>
                        <select
                            id="category"
                            value={selectedCategory}
                            onChange={(event) => setSelectedCategory(event.target.value)}
                            className={`${inputClass} w-36`}
                        >
                            <option value="">Semua</option>
                            {categories.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div>
                        <label htmlFor="method" className={labelClass}>
                            Metode
                        </label>
                        <select
                            id="method"
                            value={selectedMethod}
                            onChange={(event) => setSelectedMethod(event.target.value)}
                            className={`${inputClass} w-28`}
                        >
                            <option value="">Semua</option>
                            {methods.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <button
                        type="submit"
                        className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white transition hover:bg-cyan-700"
                    >
                        <Icon name="filter" className="h-3.5 w-3.5" /> Filter
                    </button>
                    {hasFilters && (
                        <button
                            type="button"
                            onClick={reset}
                            className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                        >
                            <Icon name="refresh" className="h-3.5 w-3.5" /> Reset
                        </button>
                    )}
                </div>
            </form>

            <div className="mt-2.5 overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-xs">
                        <thead className="border-b border-slate-100 bg-slate-50/50">
                            <tr>
                                <th className="px-3 py-2 text-[11px] font-semibold text-slate-500">Tanggal</th>
                                <th className="px-3 py-2 text-[11px] font-semibold text-slate-500">Kategori</th>
                                <th className="px-3 py-2 text-[11px] font-semibold text-slate-500">Metode</th>
                                <th className="px-3 py-2 text-[11px] font-semibold text-slate-500">Deskripsi</th>
                                <th className="px-3 py-2 text-[11px] font-semibold text-slate-500">Petugas</th>
                                <th className="px-3 py-2 text-right text-[11px] font-semibold text-slate-500">Jumlah</th>
                                <th className="px-3 py-2 text-right text-[11px] font-semibold text-slate-500">Aksi</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 text-slate-600">
                            {expenses.data.map((expense) => (
                                <tr key={expense.id} className="transition hover:bg-slate-50/70">
                                    <td className="px-3 py-2 whitespace-nowrap tabular-nums">
                                        {expense.date.split('-').reverse().join('/')}
                                    </td>
                                    <td className="px-3 py-2">
                                        <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600">
                                            {expense.category_label}
                                        </span>
                                    </td>
                                    <td className="px-3 py-2">
                                        <span
                                            className={`inline-flex items-center gap-1 text-[11px] font-medium ${
                                                expense.payment_method === 'cash' ? 'text-slate-700' : 'text-slate-500'
                                            }`}
                                        >
                                            <Icon name="wallet" className="h-3.5 w-3.5 text-slate-400" />
                                            {expense.payment_method_label}
                                        </span>
                                    </td>
                                    <td className="px-3 py-2">
                                        <p className="font-medium text-slate-800">{expense.description}</p>
                                        {expense.note && (
                                            <p className="mt-0.5 text-[10px] text-slate-400">{expense.note}</p>
                                        )}
                                    </td>
                                    <td className="px-3 py-2 text-slate-500">{expense.cashier || '—'}</td>
                                    <td className="px-3 py-2 text-right font-semibold text-slate-800 tabular-nums">
                                        {rupiah(expense.amount)}
                                    </td>
                                    <td className="px-3 py-2 text-right whitespace-nowrap">
                                        <Link
                                            href={`/expenses/${expense.id}/edit`}
                                            className="inline-flex items-center gap-1 text-[11px] font-semibold text-cyan-700 hover:text-cyan-800"
                                        >
                                            <Icon name="pencil" className="h-3 w-3" /> Edit
                                        </Link>
                                        <button
                                            type="button"
                                            onClick={() => remove(expense)}
                                            className="ml-3 inline-flex items-center gap-1 text-[11px] font-semibold text-rose-600 hover:text-rose-700"
                                        >
                                            <Icon name="trash" className="h-3 w-3" /> Hapus
                                        </button>
                                    </td>
                                </tr>
                            ))}
                            {expenses.data.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="px-4 py-10 text-center text-xs text-slate-400">
                                        <Icon
                                            name="banknotes"
                                            className="mx-auto mb-2 block h-6 w-6 text-slate-300"
                                        />
                                        Belum ada beban operasional. Klik &quot;Catat Beban&quot; untuk menambah.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            <Pagination links={expenses.links} />
        </AppLayout>
    );
}
