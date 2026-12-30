import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

import Fab from '../components/Fab';
import Icon, { type IconName } from '../components/Icon';
import AppLayout from '../layouts/AppLayout';
import { number, rupiah } from '../lib/format';
import type { SharedProps } from '../types';

type Stat = {
    label: string;
    value: string;
    change: string;
    up: boolean;
    icon: string;
};

type WeeklyDay = { day: string; weekday: string; date: string; total: number; is_today: boolean };

const PERIODS = [7, 14, 30] as const;
const LIVE_PROPS = [
    'stats',
    'weekly',
    'weeklyTotal',
    'topProducts',
    'latestTransactions',
    'lowStockProducts',
    'incoming',
];

type TopProduct = { product_name: string; qty_sum: number; revenue: number };

type LatestTransaction = {
    id: number;
    receipt_no: string;
    created_at: string;
    total: number;
    items_count: number;
    status: 'completed' | 'voided';
    payment_method_label: string;
};

type LowStockProduct = {
    id: number;
    name: string;
    sku: string;
    stock: number;
    stock_alert: number;
};

const statIcons: Record<string, IconName> = {
    wallet: 'wallet',
    receipt: 'receipt',
    box: 'box',
    alert: 'alert-triangle',
};

const iconTints: Record<string, string> = {
    wallet: 'bg-cyan-50 text-cyan-600 ring-cyan-100',
    receipt: 'bg-emerald-50 text-emerald-600 ring-emerald-100',
    box: 'bg-sky-50 text-sky-600 ring-sky-100',
    alert: 'bg-amber-50 text-amber-600 ring-amber-100',
};

export default function Dashboard({
    stats,
    weekly,
    weeklyTotal,
    topProducts,
    latestTransactions,
    lowStockProducts,
    expiry,
    incoming,
    setup,
    days,
}: {
    days: number;
    incoming: number;
    setup: Setup | null;
    expiry: { expired: number; soon: number; days: number } | null;
    stats: Stat[];
    weekly: WeeklyDay[];
    weeklyTotal: number;
    topProducts: TopProduct[];
    latestTransactions: LatestTransaction[];
    lowStockProducts: LowStockProduct[];
}) {
    const { auth, today } = usePage<SharedProps>().props;
    const user = auth.user;
    const [updatedAt, setUpdatedAt] = useState(() => new Date());
    const [refreshing, setRefreshing] = useState(false);
    const [rankBy, setRankBy] = useState<'qty' | 'revenue'>('qty');
    const reload = { only: LIVE_PROPS, onFinish: () => setUpdatedAt(new Date()) };
    usePoll(30_000, reload, { keepAlive: false });

    function refresh() {
        setRefreshing(true);
        router.reload({
            ...reload,
            onFinish: () => {
                setUpdatedAt(new Date());
                setRefreshing(false);
            },
        });
    }

    function choosePeriod(period: number) {
        router.get('/dashboard', period === 7 ? {} : { days: period }, {
            only: ['days', 'weekly', 'weeklyTotal', 'topProducts'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    const ranked = [...topProducts]
        .sort((a, b) => (rankBy === 'qty' ? b.qty_sum - a.qty_sum : b.revenue - a.revenue))
        .slice(0, 5);
    const statLinks: Record<string, string> = {
        wallet: `/transactions?from=${today}&to=${today}`,
        receipt: `/transactions?from=${today}&to=${today}`,
        box: user?.is_admin ? '/reports' : `/transactions?from=${today}&to=${today}`,
        alert: user?.is_admin ? '/purchases/create' : '/products',
    };
    const firstName = user?.name.split(' ')[0] ?? '';

    const maxWeekly = Math.max(1, ...weekly.map((day) => day.total));
    const maxRank = Math.max(1, ...ranked.map((item) => (rankBy === 'qty' ? item.qty_sum : item.revenue)));
    const dense = weekly.length > 14;
    const chartHeight = 112;

    return (
        <AppLayout title="Dashboard" fab={<Fab href="/kasir" label="Transaksi baru" />}>
            <Head title="Dashboard" />

            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p className="text-[10px] font-semibold tracking-[0.16em] text-cyan-600 uppercase">
                        Ringkasan Toko
                    </p>
                    <h2 className="mt-0.5 text-[17px] font-semibold tracking-tight text-slate-900">
                        Selamat datang, {firstName}
                    </h2>
                    <p className="page-subtitle flex items-center gap-1.5">
                        <span className="relative flex size-2">
                            <span className="absolute inline-flex size-full animate-ping rounded-full bg-emerald-400 opacity-60" />
                            <span className="relative inline-flex size-2 rounded-full bg-emerald-500" />
                        </span>
                        Live · diperbarui{' '}
                        {updatedAt.toLocaleTimeString('id-ID', {
                            hour: '2-digit',
                            minute: '2-digit',
                            second: '2-digit',
                        })}
                        <button
                            type="button"
                            onClick={refresh}
                            title="Muat ulang sekarang"
                            className="ml-0.5 flex size-6 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-100 hover:text-cyan-700"
                        >
                            <Icon name="refresh" className={`size-3.5 ${refreshing ? 'animate-spin' : ''}`} />
                        </button>
                    </p>
                </div>

                <div className="flex items-center gap-1.5">
                    {user?.is_admin ? (
                        <Link
                            href="/products/create"
                            className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                        >
                            <Icon name="plus" className="size-3.5" /> Produk
                        </Link>
                    ) : (
                        <Link
                            href="/products"
                            className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                        >
                            <Icon name="box" className="size-3.5" /> Produk
                        </Link>
                    )}
                    <Link
                        href="/kasir"
                        className="hidden lg:inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white transition hover:bg-cyan-700"
                    >
                        <Icon name="calculator" className="size-3.5" /> Transaksi Baru
                    </Link>
                </div>
            </div>

            {setup && <SetupGuide setup={setup} />}

            {incoming > 0 && (
                <Link
                    href="/stock-transfers"
                    className="mt-3 flex items-center gap-2 rounded-lg border border-cyan-200 bg-cyan-50 px-3 py-2 text-xs font-medium text-cyan-800 transition hover:bg-cyan-100"
                >
                    <Icon name="arrows-right-left" className="size-4 shrink-0" />
                    {incoming} kiriman stok menunggu diterima
                </Link>
            )}

            {expiry && expiry.expired + expiry.soon > 0 && (
                <Link
                    href="/expiry"
                    className="mt-3 flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800 transition hover:bg-amber-100"
                >
                    <Icon name="calendar-days" className="size-4 shrink-0" />
                    {[
                        expiry.expired > 0 && `${expiry.expired} stok sudah kedaluwarsa`,
                        expiry.soon > 0 && `${expiry.soon} stok akan kedaluwarsa dalam ${expiry.days} hari`,
                    ]
                        .filter(Boolean)
                        .join(', ')}
                </Link>
            )}

            <div className="stagger mt-3.5 grid grid-cols-2 gap-2.5 xl:grid-cols-4">
                {stats.map((stat) => (
                    <Link
                        key={stat.label}
                        href={statLinks[stat.icon] ?? '/dashboard'}
                        className="group relative block overflow-hidden card p-3.5 transition duration-200 hover:-translate-y-0.5 hover:border-slate-300 hover:shadow-[0_2px_4px_rgba(15,23,42,0.04),0_18px_36px_-22px_rgba(15,23,42,0.28)]"
                    >
                        <div className="pointer-events-none absolute -top-10 -right-8 size-24 rounded-full bg-slate-50" />
                        <div className="relative flex items-start justify-between gap-2">
                            <p className="text-[11px] font-semibold tracking-wide text-slate-500 uppercase">
                                {stat.label}
                            </p>
                            <span
                                className={`flex size-8 shrink-0 items-center justify-center rounded-xl ring-1 ring-inset ${
                                    iconTints[stat.icon] ?? 'bg-slate-50 text-slate-500 ring-slate-100'
                                }`}
                            >
                                <Icon name={statIcons[stat.icon] ?? 'chart-bar'} className="size-4" />
                            </span>
                        </div>
                        <p className="relative mt-2 text-[20px] leading-none font-semibold tracking-tight text-slate-900 tabular-nums">
                            <CountUp text={stat.value} />
                        </p>
                        <p
                            className={`relative mt-2 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-medium ${
                                stat.up ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'
                            }`}
                        >
                            {stat.change}
                        </p>
                        <Icon
                            name="arrow-right"
                            className="absolute right-3.5 bottom-3.5 size-3.5 -translate-x-1 text-slate-300 opacity-0 transition group-hover:translate-x-0 group-hover:text-cyan-600 group-hover:opacity-100"
                        />
                    </Link>
                ))}
            </div>

            <div className="stagger mt-2.5 grid items-start gap-2.5 lg:grid-cols-3">
                <div className="overflow-hidden card lg:col-span-2">
                    <div className="flex items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
                        <h2 className="flex items-center gap-1.5 text-[13px] font-semibold text-slate-800">
                            <Icon name="chart-bar" className="size-4 shrink-0 text-slate-400" />
                            Penjualan {days} hari terakhir
                        </h2>
                        <div className="flex items-center gap-2">
                            <div className="flex rounded-lg bg-slate-100 p-0.5">
                                {PERIODS.map((period) => (
                                    <button
                                        key={period}
                                        type="button"
                                        aria-pressed={days === period}
                                        onClick={() => choosePeriod(period)}
                                        className={`rounded-md px-2 py-0.5 text-[10px] font-semibold transition ${days === period ? 'bg-white text-cyan-700 shadow-sm' : 'text-slate-500 hover:text-slate-700'}`}
                                    >
                                        {period}H
                                    </button>
                                ))}
                            </div>
                            <span className="rounded-full bg-slate-50 px-2 py-0.5 text-[11px] text-slate-500 max-sm:hidden">
                                Total{' '}
                                <span className="font-semibold text-slate-800 tabular-nums">{rupiah(weeklyTotal)}</span>
                            </span>
                        </div>
                    </div>
                    <div className="p-4">
                        <div className="flex gap-2">
                            <div className="flex h-[136px] w-8 shrink-0 flex-col justify-between pb-5 text-right text-[10px] font-medium text-slate-400 tabular-nums">
                                <span>{number(maxWeekly / 1000)} rb</span>
                                <span>{number(maxWeekly / 2000)} rb</span>
                                <span>0</span>
                            </div>

                            <div className="min-w-0 flex-1">
                                <div className="relative h-[136px]">
                                    <div className="pointer-events-none absolute inset-x-0 top-0 bottom-5 flex flex-col justify-between">
                                        <div className="border-t border-dashed border-slate-200/80" />
                                        <div className="border-t border-dashed border-slate-200/80" />
                                        <div className="border-t border-dashed border-slate-200/80" />
                                    </div>

                                    <div
                                        className={`absolute inset-0 flex items-end ${dense ? 'gap-0.5 sm:gap-1' : 'gap-2 sm:gap-4'}`}
                                    >
                                        {weekly.map((day) => {
                                            const barPx =
                                                day.total > 0
                                                    ? Math.max(6, Math.round((day.total / maxWeekly) * chartHeight))
                                                    : 3;

                                            return (
                                                <Link
                                                    key={`${days}-${day.date}`}
                                                    href={`/transactions?from=${day.date}&to=${day.date}`}
                                                    aria-label={`${day.weekday} ${day.date}: ${rupiah(day.total)}`}
                                                    className="group relative flex h-full flex-1 flex-col items-center justify-end"
                                                >
                                                    <span className="pointer-events-none absolute bottom-full z-10 mb-1 translate-y-1 rounded-lg bg-slate-900 px-2 py-1 text-center text-[10px] leading-tight whitespace-nowrap text-white opacity-0 shadow-lg transition group-hover:translate-y-0 group-hover:opacity-100">
                                                        <span className="block text-slate-300">
                                                            {day.weekday}, {day.date.slice(8)}/{day.date.slice(5, 7)}
                                                        </span>
                                                        <span className="font-semibold tabular-nums">
                                                            {rupiah(day.total)}
                                                        </span>
                                                    </span>
                                                    {!dense && (
                                                        <span
                                                            className={`mb-1.5 text-[10px] font-semibold tabular-nums ${
                                                                day.is_today ? 'text-cyan-700' : 'text-slate-400'
                                                            }`}
                                                        >
                                                            {day.total > 0 ? `${number(day.total / 1000)} rb` : '0'}
                                                        </span>
                                                    )}
                                                    <div
                                                        className={`grow-up w-full max-w-10 origin-bottom rounded-t-md transition-all duration-300 ${
                                                            day.total === 0
                                                                ? 'bg-slate-200/80'
                                                                : day.is_today
                                                                  ? 'bg-gradient-to-t from-cyan-600 to-cyan-400 shadow-[0_4px_12px_-4px_rgba(8,145,178,0.6)]'
                                                                  : 'bg-cyan-200 group-hover:bg-cyan-300'
                                                        }`}
                                                        style={{ height: `${barPx}px` }}
                                                    />
                                                </Link>
                                            );
                                        })}
                                    </div>
                                </div>

                                <div className={`mt-1.5 flex ${dense ? 'gap-0.5 sm:gap-1' : 'gap-2 sm:gap-4'}`}>
                                    {weekly.map((day, index) => (
                                        <span
                                            key={index}
                                            className={`flex-1 text-center font-semibold whitespace-nowrap ${dense ? 'text-[9px]' : 'text-[11px]'} ${
                                                day.is_today ? 'text-cyan-700' : 'text-slate-400'
                                            }`}
                                        >
                                            {dense && index % 5 !== 0 && !day.is_today ? '' : day.day}
                                        </span>
                                    ))}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div className="overflow-hidden card">
                    <div className="flex items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
                        <h2 className="flex items-center gap-1.5 text-[13px] font-semibold text-slate-800">
                            <Icon name="box" className="size-4 shrink-0 text-slate-400" /> Produk terlaris
                        </h2>
                        <div className="flex rounded-lg bg-slate-100 p-0.5">
                            {(
                                [
                                    ['qty', 'Terjual'],
                                    ['revenue', 'Omzet'],
                                ] as const
                            ).map(([value, label]) => (
                                <button
                                    key={value}
                                    type="button"
                                    aria-pressed={rankBy === value}
                                    onClick={() => setRankBy(value)}
                                    className={`rounded-md px-2 py-0.5 text-[10px] font-semibold transition ${rankBy === value ? 'bg-white text-cyan-700 shadow-sm' : 'text-slate-500 hover:text-slate-700'}`}
                                >
                                    {label}
                                </button>
                            ))}
                        </div>
                    </div>
                    <ul className="divide-y divide-slate-100">
                        {ranked.map((item, index) => (
                            <li
                                key={item.product_name}
                                className="flex items-center gap-2.5 px-4 py-2.5 transition hover:bg-slate-50/70"
                            >
                                <span
                                    className={`flex size-6 shrink-0 items-center justify-center rounded-lg text-[10px] font-semibold ${
                                        index === 0
                                            ? 'bg-cyan-600 text-white shadow-[0_4px_10px_-4px_rgba(8,145,178,0.7)]'
                                            : 'bg-slate-100 text-slate-500'
                                    }`}
                                >
                                    {index + 1}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <div className="flex items-center justify-between gap-2">
                                        <p className="truncate text-xs font-medium text-slate-800">
                                            {item.product_name}
                                        </p>
                                        <span className="shrink-0 text-xs font-semibold text-slate-700 tabular-nums">
                                            {rupiah(item.revenue)}
                                        </span>
                                    </div>
                                    <div className="mt-1 flex items-center gap-2">
                                        <div className="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-100">
                                            <div
                                                className="h-1.5 rounded-full bg-gradient-to-r from-cyan-400 to-cyan-600 transition-[width] duration-500 ease-out"
                                                style={{
                                                    width: `${Math.max(6, Math.round(((rankBy === 'qty' ? item.qty_sum : item.revenue) / maxRank) * 100))}%`,
                                                }}
                                            />
                                        </div>
                                        <span className="shrink-0 text-[10px] font-medium text-slate-400 tabular-nums">
                                            {number(item.qty_sum)} terjual
                                        </span>
                                    </div>
                                </div>
                            </li>
                        ))}
                        {ranked.length === 0 && (
                            <li className="px-4 py-8 text-center text-xs text-slate-400">
                                <Icon name="chart-bar" className="mx-auto mb-1.5 block size-5 text-slate-300" />
                                Belum ada penjualan minggu ini.
                            </li>
                        )}
                    </ul>
                </div>
            </div>

            <div className="stagger mt-2.5 grid items-start gap-2.5 lg:grid-cols-3">
                <div className="overflow-hidden card">
                    <div className="flex items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
                        <h2 className="flex items-center gap-1.5 text-[13px] font-semibold text-slate-800">
                            <Icon name="alert-triangle" className="size-4 shrink-0 text-slate-400" /> Stok menipis
                        </h2>
                        <span className="rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-700">
                            {lowStockProducts.length}
                        </span>
                    </div>
                    <ul className="divide-y divide-slate-100">
                        {lowStockProducts.map((product) => (
                            <li key={product.id}>
                                <Link
                                    href={
                                        user?.is_admin
                                            ? `/products/${product.id}/edit`
                                            : `/products?q=${encodeURIComponent(product.sku)}`
                                    }
                                    className="flex items-center gap-2.5 px-4 py-2.5 transition hover:bg-slate-50/70"
                                >
                                    <span className="flex size-6 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-[10px] font-semibold text-amber-700">
                                        {product.name.slice(0, 1).toUpperCase()}
                                    </span>
                                    <div className="min-w-0 flex-1 leading-tight">
                                        <p className="truncate text-xs font-medium text-slate-800">{product.name}</p>
                                        <p className="text-[10px] text-slate-400">{product.sku}</p>
                                    </div>
                                    <span
                                        className={`rounded-full px-2 py-0.5 text-[10px] font-semibold tabular-nums ${
                                            product.stock <= 0
                                                ? 'bg-rose-50 text-rose-700'
                                                : 'bg-amber-50 text-amber-700'
                                        }`}
                                    >
                                        {product.stock <= 0 ? 'habis' : `sisa ${number(product.stock)}`}
                                    </span>
                                </Link>
                            </li>
                        ))}
                        {lowStockProducts.length === 0 && (
                            <li className="px-4 py-8 text-center text-xs text-emerald-600">Semua stok aman ✓</li>
                        )}
                    </ul>
                </div>

                <div className="overflow-hidden card lg:col-span-2">
                    <div className="flex items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
                        <h2 className="flex items-center gap-1.5 text-[13px] font-semibold text-slate-800">
                            <Icon name="receipt" className="size-4 shrink-0 text-slate-400" /> Transaksi terakhir
                        </h2>
                        <Link
                            href="/transactions"
                            className="inline-flex items-center gap-1 text-[11px] font-semibold text-cyan-600 hover:text-cyan-700"
                        >
                            Lihat semua <Icon name="arrow-right" className="size-3" />
                        </Link>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="stack-table w-full text-left text-xs">
                            <thead className="border-b border-slate-100 bg-slate-50/50">
                                <tr>
                                    <th className="th">No. Struk</th>
                                    <th className="th">Waktu</th>
                                    <th className="th">Item</th>
                                    <th className="th">Metode</th>
                                    <th className="th text-right">Total</th>
                                    <th className="th text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 text-slate-600">
                                {latestTransactions.map((transaction) => (
                                    <tr
                                        key={transaction.id}
                                        onClick={() => router.visit(`/transactions/${transaction.id}`)}
                                        className="cursor-pointer transition hover:bg-slate-50/70"
                                    >
                                        <td className="stack-title px-3 py-2 font-mono text-[11px] font-medium text-slate-700">
                                            <Link
                                                href={`/transactions/${transaction.id}`}
                                                className="hover:text-cyan-700"
                                            >
                                                {transaction.receipt_no}
                                            </Link>
                                        </td>
                                        <td data-label="Waktu" className="px-3 py-2 whitespace-nowrap tabular-nums">
                                            {transaction.created_at.slice(-5)}
                                        </td>
                                        <td data-label="Item" className="px-3 py-2">
                                            {transaction.items_count} item
                                        </td>
                                        <td data-label="Metode" className="px-3 py-2 text-slate-500">
                                            {transaction.payment_method_label}
                                        </td>
                                        <td
                                            data-label="Total"
                                            className="px-3 py-2 text-right font-semibold text-slate-800 tabular-nums"
                                        >
                                            {rupiah(transaction.total)}
                                        </td>
                                        <td data-label="Status" className="px-3 py-2 text-center">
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
                                    </tr>
                                ))}
                                {latestTransactions.length === 0 && (
                                    <tr>
                                        <td colSpan={6} className="px-4 py-10 text-center text-xs text-slate-400">
                                            <Icon name="receipt" className="mx-auto mb-2 block size-6 text-slate-300" />
                                            Belum ada transaksi. Mulai dari menu{' '}
                                            <Link
                                                href="/kasir"
                                                className="font-semibold text-cyan-600 hover:text-cyan-700"
                                            >
                                                Kasir
                                            </Link>
                                            .
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}

type Setup = { store: boolean; products: boolean; cashier: boolean };

function SetupGuide({ setup }: { setup: Setup }) {
    const steps = [
        {
            done: setup.store,
            title: 'Isi data toko',
            hint: 'Nama, alamat, dan zona waktu untuk struk dan laporan.',
            links: [{ href: '/settings', label: 'Buka Pengaturan' }],
        },
        {
            done: setup.products,
            title: 'Masukkan produk',
            hint: 'Banyak produk bisa dimasukkan sekaligus dari Excel.',
            links: [
                { href: '/products/import', label: 'Impor dari Excel' },
                { href: '/products/create', label: 'Tambah satu' },
            ],
        },
        {
            done: setup.cashier,
            title: 'Buat akun kasir',
            hint: 'Lewati bila kamu sendiri yang menjaga kasir.',
            links: [{ href: '/users/create', label: 'Tambah kasir' }],
        },
        {
            done: false,
            title: 'Catat penjualan pertama',
            hint: 'Setelah ini, daftar langkah awal hilang.',
            links: setup.products ? [{ href: '/kasir', label: 'Buka Kasir' }] : [],
        },
    ];

    return (
        <section className="mt-3.5 card p-4">
            <h3 className="text-[13px] font-semibold text-slate-800">Langkah awal</h3>
            <ol className="mt-2 divide-y divide-slate-100">
                {steps.map((step, index) => (
                    <li key={step.title} className="flex flex-wrap items-center gap-x-3 gap-y-1.5 py-2.5">
                        <span
                            className={`flex size-6 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold ${
                                step.done ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600'
                            }`}
                        >
                            {step.done ? <Icon name="check" className="size-3.5" /> : index + 1}
                        </span>
                        <div className="min-w-0 flex-1">
                            <p className={`text-xs font-medium ${step.done ? 'text-slate-500' : 'text-slate-800'}`}>
                                {step.title}
                                {step.done && <span className="sr-only"> (selesai)</span>}
                            </p>
                            {!step.done && <p className="text-[11px] text-slate-500">{step.hint}</p>}
                        </div>
                        {!step.done && (
                            <div className="flex w-full gap-3 pl-9 sm:w-auto sm:pl-0">
                                {step.links.map((link) => (
                                    <Link
                                        key={link.href}
                                        href={link.href}
                                        className="text-xs font-semibold text-cyan-700 hover:underline"
                                    >
                                        {link.label}
                                    </Link>
                                ))}
                            </div>
                        )}
                    </li>
                ))}
            </ol>
        </section>
    );
}

/** Counts the number inside a formatted value up from zero, e.g. "Rp 297.000" or "1 produk". */
function CountUp({ text }: { text: string }) {
    const match = text.match(/\d[\d.]*/);
    const target = match ? Number(match[0].replaceAll('.', '')) : 0;
    const [shown, setShown] = useState(target);
    const from = useRef(0);

    useEffect(() => {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            setShown(target);
            from.current = target;
            return;
        }

        const start = performance.now();
        const begin = from.current;
        let frame = 0;
        const step = (now: number) => {
            const progress = Math.min(1, (now - start) / 700);
            const eased = 1 - (1 - progress) ** 3;
            setShown(Math.round(begin + (target - begin) * eased));
            if (progress < 1) frame = requestAnimationFrame(step);
            else from.current = target;
        };
        frame = requestAnimationFrame(step);

        return () => cancelAnimationFrame(frame);
    }, [target]);

    if (!match) return <>{text}</>;

    return (
        <>
            {text.slice(0, match.index)}
            {shown.toLocaleString('id-ID')}
            {text.slice((match.index ?? 0) + match[0].length)}
        </>
    );
}
