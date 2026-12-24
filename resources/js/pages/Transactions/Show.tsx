import { Head, Link } from '@inertiajs/react';

import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';
import { rupiah } from '../../lib/format';

type Item = {
    id: number;
    product_name: string;
    product_category: string | null;
    price: number;
    qty: number;
    subtotal: number;
    discount: number;
    note: string | null;
    modifiers: string | null;
    net_subtotal: number;
};

type Payment = { method_label: string; amount: number };

type Transaction = {
    id: number;
    receipt_no: string;
    created_at: string;
    cashier: string;
    subtotal: number;
    discount: number;
    tax_rate: number;
    tax: number;
    total: number;
    cash: number;
    change: number;
    payment_method: string;
    payment_method_label: string;
    order_label: string;
    order_note: string | null;
    table_number: string | null;
    customer_name: string | null;
    points_earned: number;
    points_redeemed: number;
    points_discount: number;
    voucher_code: string | null;
    voucher_discount: number;
    receipt_url: string;
    status: 'completed' | 'voided';
    items: Item[];
    payments: Payment[];
};

export default function Show({ transaction }: { transaction: Transaction }) {
    return (
        <AppLayout title={`Transaksi ${transaction.receipt_no}`}>
            <Head title={`Transaksi ${transaction.receipt_no}`} />

            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 className="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900">
                        <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                            <Icon name="receipt" className="h-4 w-4" />
                        </span>
                        <span className="font-mono">{transaction.receipt_no}</span>
                    </h2>
                    <p className="mt-0.5 text-xs text-slate-500">
                        {transaction.created_at} · Kasir {transaction.cashier} · {transaction.order_label}
                    </p>
                    {transaction.order_note && (
                        <p className="mt-0.5 text-[11px] text-slate-400">Catatan: {transaction.order_note}</p>
                    )}
                </div>

                <div className="flex items-center gap-2">
                    <Link
                        href="/transactions"
                        className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                    >
                        <Icon name="arrow-left" className="h-3.5 w-3.5" /> Kembali
                    </Link>
                    <a
                        href={`/transactions/${transaction.id}/receipt`}
                        target="_blank"
                        rel="noopener"
                        className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white transition hover:bg-cyan-700"
                    >
                        <Icon name="printer" className="h-3.5 w-3.5" /> Cetak Struk
                    </a>
                </div>
            </div>

            <div className="grid gap-3 lg:grid-cols-[minmax(0,1fr)_320px]">
                <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
                    <table className="w-full text-left text-xs">
                        <thead className="border-b border-slate-100 bg-slate-50/50">
                            <tr>
                                <th className="px-3 py-2 text-[11px] font-semibold text-slate-500">Produk</th>
                                <th className="px-3 py-2 text-right text-[11px] font-semibold text-slate-500">Harga</th>
                                <th className="px-3 py-2 text-center text-[11px] font-semibold text-slate-500">Qty</th>
                                <th className="px-3 py-2 text-right text-[11px] font-semibold text-slate-500">
                                    Diskon
                                </th>
                                <th className="px-3 py-2 text-right text-[11px] font-semibold text-slate-500">Netto</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 text-slate-600">
                            {transaction.items.map((item) => (
                                <tr key={item.id}>
                                    <td className="px-3 py-2">
                                        <p className="font-medium text-slate-800">{item.product_name}</p>
                                        {item.product_category && (
                                            <p className="text-[10px] text-slate-400">{item.product_category}</p>
                                        )}
                                        {item.modifiers && (
                                            <p className="text-[10px] text-cyan-700">{item.modifiers}</p>
                                        )}
                                        {item.note && (
                                            <p className="text-[10px] text-slate-400">Catatan: {item.note}</p>
                                        )}
                                    </td>
                                    <td className="px-3 py-2 text-right tabular-nums">{rupiah(item.price)}</td>
                                    <td className="px-3 py-2 text-center tabular-nums">{item.qty}</td>
                                    <td className="px-3 py-2 text-right tabular-nums">
                                        {item.discount > 0 ? `- ${rupiah(item.discount)}` : '—'}
                                    </td>
                                    <td className="px-3 py-2 text-right font-semibold text-slate-800 tabular-nums">
                                        {rupiah(item.net_subtotal)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                <div className="space-y-3">
                    <div className="rounded-xl border border-slate-200 bg-white p-3.5">
                        <h3 className="mb-2 text-xs font-semibold text-slate-700">Ringkasan Pembayaran</h3>
                        <div className="space-y-1 text-xs text-slate-600">
                            <div className="flex justify-between">
                                <span>Subtotal</span>
                                <span className="tabular-nums">{rupiah(transaction.subtotal)}</span>
                            </div>
                            {transaction.discount > 0 && (
                                <div className="flex justify-between text-rose-600">
                                    <span>Diskon</span>
                                    <span className="tabular-nums">- {rupiah(transaction.discount)}</span>
                                </div>
                            )}
                            {transaction.voucher_discount > 0 && (
                                <div className="flex justify-between text-violet-700">
                                    <span>Voucher {transaction.voucher_code}</span>
                                    <span className="tabular-nums">- {rupiah(transaction.voucher_discount)}</span>
                                </div>
                            )}
                            {transaction.points_discount > 0 && (
                                <div className="flex justify-between text-cyan-700">
                                    <span>Tukar {transaction.points_redeemed} poin</span>
                                    <span className="tabular-nums">- {rupiah(transaction.points_discount)}</span>
                                </div>
                            )}
                            {transaction.tax > 0 && (
                                <div className="flex justify-between">
                                    <span>PPN {transaction.tax_rate}%</span>
                                    <span className="tabular-nums">{rupiah(transaction.tax)}</span>
                                </div>
                            )}
                            <div className="flex justify-between border-t border-slate-100 pt-1 text-[13px] font-semibold text-slate-900">
                                <span>Total</span>
                                <span className="tabular-nums">{rupiah(transaction.total)}</span>
                            </div>

                            {transaction.payments.length > 1 ? (
                                transaction.payments.map((payment, index) => (
                                    <div key={index} className="flex justify-between">
                                        <span>{payment.method_label}</span>
                                        <span className="tabular-nums">{rupiah(payment.amount)}</span>
                                    </div>
                                ))
                            ) : (
                                <div className="flex justify-between">
                                    <span>{transaction.payment_method_label}</span>
                                    <span className="tabular-nums">{rupiah(transaction.cash)}</span>
                                </div>
                            )}

                            {transaction.change > 0 && (
                                <div className="flex justify-between font-semibold text-emerald-700">
                                    <span>Kembalian</span>
                                    <span className="tabular-nums">{rupiah(transaction.change)}</span>
                                </div>
                            )}
                        </div>
                    </div>

                    <div className="rounded-xl border border-slate-200 bg-white p-3.5 text-xs text-slate-600">
                        <div className="flex justify-between">
                            <span>Metode</span>
                            <span className="font-semibold text-slate-800">{transaction.payment_method_label}</span>
                        </div>
                        <div className="mt-1 flex justify-between">
                            <span>Status</span>
                            {transaction.status === 'voided' ? (
                                <span className="rounded-full bg-rose-50 px-2 py-0.5 text-[10px] font-semibold text-rose-700">
                                    Dibatalkan
                                </span>
                            ) : (
                                <span className="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700">
                                    Lunas
                                </span>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
