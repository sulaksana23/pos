import { useRef } from 'react';

import { rupiah } from '../../lib/format';
import type { Receipt } from '../../lib/kasir';
import { receiptMessage, whatsappUrl } from '../../lib/whatsapp';
import BottomSheet from '../BottomSheet';
import Icon from '../Icon';

/** The receipt shown after a sale, with the ways to hand it to the customer. */
export default function ReceiptSheet({
    receipt,
    storeName,
    onClose,
}: {
    receipt: Receipt;
    storeName: string;
    onClose: () => void;
}) {
    const receiptRef = useRef<HTMLDivElement>(null);

    function printOfflineReceipt() {
        const page = window.open('', '_blank', 'width=360,height=640');
        if (!page || !receiptRef.current) return;
        page.document.title = receipt.receipt_no;
        page.document.body.innerHTML =
            '<style>body{font:12px monospace;max-width:72mm;margin:0 auto}svg{display:none}.flex{display:flex;justify-content:space-between}table{width:100%}td:last-child{text-align:right}</style>';
        page.document.body.append(page.document.importNode(receiptRef.current, true));
        page.print();
    }

    return (
        <BottomSheet label="Transaksi berhasil" onClose={onClose} className="lg:max-w-[340px]" closeOnBackdrop={false}>
            {(close) => (
                <div className="overflow-y-auto">
                    <div ref={receiptRef} className="p-4">
                        <div className="text-center">
                            <span className="mx-auto flex size-9 items-center justify-center rounded-full bg-emerald-50 text-emerald-600">
                                <Icon name="check" className="size-4" />
                            </span>
                            <h2 className="mt-2 text-[13px] font-semibold tracking-tight text-slate-900">
                                Transaksi Berhasil
                            </h2>
                            <p className="mt-0.5 text-[11px] text-slate-400">Struk pembayaran</p>
                            {receipt.offline && (
                                <p className="mt-1 rounded-md bg-amber-50 px-2 py-1 text-[10px] text-amber-800">
                                    Tersimpan di perangkat ini. Nomor resminya keluar setelah terkirim ke server.
                                </p>
                            )}
                        </div>
                        <div className="mt-3 flex justify-between font-mono text-[10px] text-slate-400">
                            <span>No: {receipt.receipt_no}</span>
                            <span>{receipt.date}</span>
                        </div>
                        <div className="mt-1 font-mono text-[10px] text-slate-500">{receipt.order_label}</div>
                        {receipt.order_note && (
                            <div className="mt-0.5 font-mono text-[10px] text-slate-400">
                                Catatan: {receipt.order_note}
                            </div>
                        )}
                        <hr className="my-2 border-dashed border-slate-200" />
                        <table className="w-full text-[11px]">
                            <tbody className="text-slate-600">
                                {receipt.items.map((item, index) => (
                                    <tr key={index} className="align-top">
                                        <td className="py-1">
                                            <span className="font-medium text-slate-800">{item.name}</span>
                                            <br />
                                            <small className="text-slate-400 tabular-nums">
                                                {rupiah(item.price)} x {item.qty}
                                            </small>
                                            {item.modifiers && (
                                                <div>
                                                    <small className="text-cyan-700">+ {item.modifiers}</small>
                                                </div>
                                            )}
                                            {item.note && (
                                                <div>
                                                    <small className="text-slate-400">Catatan: {item.note}</small>
                                                </div>
                                            )}
                                            {item.discount > 0 && (
                                                <div>
                                                    <small className="text-rose-500 tabular-nums">
                                                        Diskon - {rupiah(item.discount)}
                                                    </small>
                                                </div>
                                            )}
                                        </td>
                                        <td className="py-1 text-right whitespace-nowrap tabular-nums">
                                            {rupiah(item.net_subtotal)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <hr className="my-2 border-dashed border-slate-200" />
                        <div className="space-y-1 text-[11px] font-medium text-slate-600">
                            <div className="flex justify-between">
                                <span>Subtotal</span>
                                <span className="tabular-nums">{rupiah(receipt.subtotal)}</span>
                            </div>
                            {receipt.discount > 0 && (
                                <div className="flex justify-between text-rose-600">
                                    <span>Total diskon</span>
                                    <span className="tabular-nums">- {rupiah(receipt.discount)}</span>
                                </div>
                            )}
                            {receipt.voucher_discount > 0 && (
                                <div className="flex justify-between text-[10px] text-violet-700">
                                    <span>termasuk voucher {receipt.voucher_code}</span>
                                    <span className="tabular-nums">{rupiah(receipt.voucher_discount)}</span>
                                </div>
                            )}
                            {receipt.points_discount > 0 && (
                                <div className="flex justify-between text-[10px] text-cyan-700">
                                    <span>termasuk tukar {receipt.points_redeemed} poin</span>
                                    <span className="tabular-nums">{rupiah(receipt.points_discount)}</span>
                                </div>
                            )}
                            {(receipt.adjustment ?? 0) > 0 && (
                                <div className="flex justify-between text-[10px] text-slate-500">
                                    <span>termasuk pembulatan</span>
                                    <span className="tabular-nums">{rupiah(receipt.adjustment ?? 0)}</span>
                                </div>
                            )}
                            {receipt.tax > 0 && (
                                <div className="flex justify-between">
                                    <span>PPN {receipt.tax_rate}%</span>
                                    <span className="tabular-nums">{rupiah(receipt.tax)}</span>
                                </div>
                            )}
                            <div className="flex justify-between border-t border-dashed border-slate-200 pt-1">
                                <span>Total</span>
                                <span className="tabular-nums">{rupiah(receipt.total)}</span>
                            </div>
                            {receipt.payments.length > 1 ? (
                                receipt.payments.map((payment, index) => (
                                    <div key={index} className="flex justify-between">
                                        <span>{payment.method_label}</span>
                                        <span className="tabular-nums">{rupiah(payment.amount)}</span>
                                    </div>
                                ))
                            ) : (
                                <div className="flex justify-between">
                                    <span>{receipt.payment_method_label}</span>
                                    <span className="tabular-nums">{rupiah(receipt.cash)}</span>
                                </div>
                            )}
                            {receipt.change > 0 && (
                                <div className="flex justify-between text-xs font-semibold text-emerald-700">
                                    <span>Kembalian</span>
                                    <span className="tabular-nums">{rupiah(receipt.change)}</span>
                                </div>
                            )}
                            {receipt.customer && (
                                <div className="mt-1 rounded-md bg-cyan-50 px-2 py-1 text-[10px] text-cyan-800">
                                    <span>
                                        {receipt.customer.name}
                                        {receipt.points_earned > 0 && ` · +${receipt.points_earned} poin`}
                                    </span>
                                    <span className="block">Saldo poin: {receipt.customer.points}</span>
                                    {receipt.customer.debt > 0 && (
                                        <span className="block font-semibold">
                                            Sisa kasbon: {rupiah(receipt.customer.debt)}
                                        </span>
                                    )}
                                </div>
                            )}
                        </div>
                    </div>
                    {!receipt.offline && (
                        <a
                            href={whatsappUrl(
                                receipt.customer?.phone ?? null,
                                receiptMessage({
                                    storeName,
                                    receiptNo: receipt.receipt_no,
                                    date: receipt.date,
                                    items: receipt.items.map((item) => ({
                                        name: item.name,
                                        qty: item.qty,
                                        total: item.subtotal,
                                    })),
                                    discount: receipt.discount,
                                    tax: receipt.tax,
                                    total: receipt.total,
                                    payments: receipt.payments.map((payment) => ({
                                        label: payment.method_label,
                                        amount: payment.amount,
                                    })),
                                    change: receipt.change,
                                }),
                            )}
                            target="_blank"
                            rel="noopener"
                            className="mx-4 mb-2 flex h-9 items-center justify-center rounded-lg border border-emerald-200 bg-emerald-50 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-100"
                        >
                            Kirim struk lewat WhatsApp
                        </a>
                    )}
                    {!receipt.offline && receipt.id !== undefined && (
                        <a
                            href={`/transactions/${receipt.id}/labels`}
                            target="_blank"
                            rel="noopener"
                            className="mx-4 mb-2 flex h-9 items-center justify-center gap-1.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                        >
                            <Icon name="tag" className="size-3.5" /> Cetak label gelas
                        </a>
                    )}
                    <div className="flex gap-2 p-4 pt-0">
                        {receipt.offline ? (
                            <button
                                type="button"
                                onClick={printOfflineReceipt}
                                className="inline-flex h-9 flex-1 items-center justify-center gap-1.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                            >
                                <Icon name="printer" className="size-3.5" /> Cetak Struk
                            </button>
                        ) : (
                            <a
                                href={receipt.receipt_url}
                                target="_blank"
                                rel="noopener"
                                className="inline-flex h-9 flex-1 items-center justify-center gap-1.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                            >
                                <Icon name="printer" className="size-3.5" /> Cetak Struk
                            </a>
                        )}
                        <button
                            type="button"
                            onClick={close}
                            className="inline-flex h-9 flex-1 items-center justify-center rounded-lg bg-cyan-600 text-xs font-semibold text-white transition hover:bg-cyan-700"
                        >
                            Transaksi Baru
                        </button>
                    </div>
                </div>
            )}
        </BottomSheet>
    );
}
