import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import Icon from '../../components/Icon';
import PackQtyInput from '../../components/PackQtyInput';
import AppLayout from '../../layouts/AppLayout';
import { parseNumber, rupiah } from '../../lib/format';
import { purchaseOrderMessage, whatsappUrl } from '../../lib/whatsapp';
import type { SharedProps } from '../../types';

type PurchaseDetail = {
    id: number;
    code: string;
    status: 'ordered' | 'partially_received' | 'received' | 'cancelled';
    status_label: string;
    ordered_at: string;
    due_date: string | null;
    not_after: string | null;
    is_past_not_after: boolean;
    note: string | null;
    total: number;
    returned_total: number;
    payable: number;
    paid_amount: number;
    outstanding: number;
    overpaid: number;
    is_overdue: boolean;
    supplier: { id: number; name: string; phone: string | null };
    created_by: string;
    received_by: string | null;
    received_at: string | null;
    items: {
        id: number;
        product_name: string;
        qty: number;
        received_qty: number;
        returned_qty: number;
        outstanding_qty: number;
        returnable_qty: number;
        unit_name: string | null;
        unit_qty: number;
        qty_label: string;
        unit_cost: number;
        cost: number;
        subtotal: number;
        expires_at: string | null;
    }[];
    receipts: {
        id: number;
        code: string;
        received_at: string;
        user: string;
        note: string | null;
        items: { product_name: string; qty: number; expires_at: string | null }[];
    }[];
    returns: {
        id: number;
        code: string;
        returned_at: string;
        user: string;
        reason_label: string;
        note: string | null;
        total: number;
        items: { product_name: string; qty: number; subtotal: number }[];
    }[];
    payments: { paid_at: string; method_label: string; amount: number; cashier: string; note: string | null }[];
};

/** What returning this many more pieces takes off the bill, rounded the way the server does. */
function valueOf(item: PurchaseDetail['items'][number], qty: number): number {
    if (item.qty === 0) return 0;
    const worth = (pieces: number) => Math.floor((item.subtotal * pieces) / item.qty + 0.5);
    return worth(item.returned_qty + qty) - worth(item.returned_qty);
}

const statusClass: Record<PurchaseDetail['status'], string> = {
    ordered: 'border-amber-200 bg-amber-50 text-amber-700',
    partially_received: 'border-sky-200 bg-sky-50 text-sky-700',
    received: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    cancelled: 'border-slate-200 bg-slate-100 text-slate-500',
};

export default function Show({
    purchase,
    paymentMethods,
    returnReasons,
}: {
    purchase: PurchaseDetail;
    paymentMethods: { value: string; label: string }[];
    returnReasons: { value: string; label: string }[];
}) {
    const { today, storeName } = usePage<SharedProps>().props;
    const refunding = purchase.overpaid > 0;
    const due = refunding ? purchase.overpaid : purchase.outstanding;
    const [amount, setAmount] = useState(due);
    useEffect(() => setAmount(due), [due]);
    const [paidAt, setPaidAt] = useState(today);
    const [method, setMethod] = useState('cash');
    const [note, setNote] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const [expires, setExpires] = useState<Record<number, string>>(
        Object.fromEntries(purchase.items.map((item) => [item.id, item.expires_at ?? ''])),
    );

    const awaitsGoods = purchase.status === 'ordered' || purchase.status === 'partially_received';
    const [panel, setPanel] = useState<'receive' | 'return' | null>(null);
    const [arriving, setArriving] = useState<Record<number, number>>(() =>
        Object.fromEntries(purchase.items.map((item) => [item.id, item.outstanding_qty])),
    );
    useEffect(
        () => setArriving(Object.fromEntries(purchase.items.map((item) => [item.id, item.outstanding_qty]))),
        [purchase.items],
    );
    const [receiptNote, setReceiptNote] = useState('');
    const [sendingBack, setSendingBack] = useState<Record<number, number>>({});
    const [reason, setReason] = useState(returnReasons[0]?.value ?? 'damaged');
    const [returnNote, setReturnNote] = useState('');
    const [panelErrors, setPanelErrors] = useState<Record<string, string>>({});
    const returnable = purchase.items.some((item) => item.returnable_qty > 0);
    const returnValue = purchase.items.reduce((sum, item) => sum + valueOf(item, sendingBack[item.id] ?? 0), 0);

    function receive(event: React.FormEvent) {
        event.preventDefault();
        const dates = Object.fromEntries(Object.entries(expires).map(([id, date]) => [id, date || null]));
        router.post(
            `/purchases/${purchase.id}/receipts`,
            { qty: arriving, expires: dates, note: receiptNote || null },
            {
                preserveScroll: true,
                onError: (bag: Record<string, string>) => setPanelErrors(bag),
                onSuccess: () => {
                    setPanel(null);
                    setPanelErrors({});
                    setReceiptNote('');
                },
            },
        );
    }

    function sendBack(event: React.FormEvent) {
        event.preventDefault();
        router.post(
            `/purchases/${purchase.id}/returns`,
            { qty: sendingBack, reason, note: returnNote || null },
            {
                preserveScroll: true,
                onError: (bag: Record<string, string>) => setPanelErrors(bag),
                onSuccess: () => {
                    setPanel(null);
                    setPanelErrors({});
                    setSendingBack({});
                    setReturnNote('');
                },
            },
        );
    }

    function cancel() {
        const question =
            purchase.status === 'partially_received'
                ? `Tutup sisa PO ${purchase.code}? Barang yang belum datang tidak ditunggu lagi dan tagihan disesuaikan.`
                : purchase.paid_amount > 0
                  ? `Batalkan pembelian ${purchase.code}? ${rupiah(purchase.paid_amount)} yang sudah dibayar perlu ditagih kembali ke supplier.`
                  : `Batalkan pembelian ${purchase.code}?`;

        if (window.confirm(question)) {
            router.post(`/purchases/${purchase.id}/cancel`, {}, { preserveScroll: true });
        }
    }

    function pay(event: React.FormEvent) {
        event.preventDefault();
        setProcessing(true);
        router.post(
            `/purchases/${purchase.id}/${refunding ? 'refunds' : 'payments'}`,
            { amount, paid_at: paidAt, payment_method: method, note: note || null },
            {
                preserveScroll: true,
                onError: (bag: Record<string, string>) => setErrors(bag),
                onSuccess: () => {
                    setErrors({});
                    setNote('');
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <AppLayout title={`Pembelian ${purchase.code}`}>
            <Head title={`Pembelian ${purchase.code}`} />

            <div className="flex flex-wrap items-center justify-between gap-2.5">
                <div className="flex items-center gap-2">
                    <Link
                        href="/purchases"
                        className="flex size-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition hover:text-cyan-600"
                    >
                        <Icon name="arrow-left" className="size-4" />
                    </Link>
                    <div>
                        <h2 className="page-title">
                            {purchase.code}
                            <span
                                className={`rounded-full border px-2 py-0.5 text-[10px] font-semibold ${statusClass[purchase.status]}`}
                            >
                                {purchase.status_label}
                            </span>
                        </h2>
                        <p className="text-[11px] text-slate-500">
                            {purchase.supplier.name} · dipesan {purchase.ordered_at}
                            {purchase.due_date && ` · tempo ${purchase.due_date}`}
                            {purchase.is_overdue && <span className="font-semibold text-rose-600"> (terlambat)</span>}
                            {purchase.not_after && ` · batas terima ${purchase.not_after}`}
                            {purchase.is_past_not_after && (
                                <span className="font-semibold text-rose-600"> (lewat batas)</span>
                            )}
                        </p>
                    </div>
                </div>

                <div className="flex flex-wrap gap-2">
                    <a
                        href={`/purchases/${purchase.id}/print`}
                        target="_blank"
                        rel="noopener"
                        className="btn-secondary"
                    >
                        <Icon name="printer" className="size-3.5" /> Cetak PO
                    </a>
                    {awaitsGoods && (
                        <>
                            <a
                                href={whatsappUrl(
                                    purchase.supplier.phone,
                                    purchaseOrderMessage({
                                        storeName,
                                        code: purchase.code,
                                        orderedAt: purchase.ordered_at,
                                        notAfter: purchase.not_after,
                                        items: purchase.items.map((item) => ({
                                            name: item.product_name,
                                            qty: item.qty_label,
                                            subtotal: item.subtotal,
                                        })),
                                        total: purchase.total,
                                        note: purchase.note,
                                    }),
                                )}
                                target="_blank"
                                rel="noopener"
                                className="btn-secondary"
                            >
                                Kirim WhatsApp
                            </a>
                            <Link href={`/purchases/${purchase.id}/edit`} className="btn-secondary">
                                Ubah
                            </Link>
                        </>
                    )}
                    {awaitsGoods && !purchase.is_past_not_after && (
                        <button
                            type="button"
                            onClick={() => setPanel(panel === 'receive' ? null : 'receive')}
                            className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-emerald-600 px-3 text-xs font-semibold text-white transition hover:bg-emerald-700 active:scale-[0.97]"
                        >
                            <Icon name="inbox" className="size-3.5" /> Terima Barang
                        </button>
                    )}
                    {returnable && (
                        <button
                            type="button"
                            onClick={() => setPanel(panel === 'return' ? null : 'return')}
                            className="btn-secondary"
                        >
                            <Icon name="refresh" className="size-3.5" /> Retur ke Supplier
                        </button>
                    )}
                    {purchase.status === 'partially_received' && (
                        <button
                            type="button"
                            onClick={cancel}
                            className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-amber-200 px-3 text-xs font-semibold text-amber-700 transition hover:bg-amber-50"
                        >
                            Tutup sisa PO
                        </button>
                    )}
                    {purchase.status === 'ordered' && (
                        <button
                            type="button"
                            onClick={cancel}
                            className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-rose-200 px-3 text-xs font-semibold text-rose-600 transition hover:bg-rose-50"
                        >
                            Batalkan
                        </button>
                    )}
                </div>
            </div>

            {panel === 'receive' && (
                <form onSubmit={receive} className="mt-3 animate-slide-down card border-emerald-200 p-3">
                    <h3 className="text-[13px] font-semibold text-slate-800">Penerimaan barang (GRN)</h3>
                    <p className="text-[11px] text-slate-500">
                        Isi jumlah yang benar-benar datang. Sisanya tetap ditunggu sampai diterima atau PO ditutup.
                    </p>
                    <div className="mt-2 overflow-x-auto">
                        <table className="w-full text-xs">
                            <thead>
                                <tr className="text-left">
                                    <th className="th">Produk</th>
                                    <th className="th text-right">Sisa</th>
                                    <th className="th">Datang</th>
                                    <th className="th">Kedaluwarsa</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {purchase.items
                                    .filter((item) => item.outstanding_qty > 0)
                                    .map((item) => (
                                        <tr key={item.id}>
                                            <td className="px-3 py-1.5 font-medium text-slate-800">
                                                {item.product_name}
                                            </td>
                                            <td className="px-3 py-1.5 text-right tabular-nums text-slate-500">
                                                {item.outstanding_qty}
                                            </td>
                                            <td className="px-3 py-1.5">
                                                <PackQtyInput
                                                    label={`Datang ${item.product_name}`}
                                                    value={arriving[item.id] ?? 0}
                                                    max={item.outstanding_qty}
                                                    unitName={item.unit_name}
                                                    unitQty={item.unit_qty}
                                                    onChange={(qty) => setArriving({ ...arriving, [item.id]: qty })}
                                                />
                                            </td>
                                            <td className="px-3 py-1.5">
                                                <input
                                                    type="date"
                                                    value={expires[item.id] ?? ''}
                                                    onChange={(event) =>
                                                        setExpires({ ...expires, [item.id]: event.target.value })
                                                    }
                                                    className="field w-40 tabular-nums"
                                                />
                                            </td>
                                        </tr>
                                    ))}
                            </tbody>
                        </table>
                    </div>
                    <div className="mt-2 flex flex-wrap items-end gap-2">
                        <input
                            type="text"
                            placeholder="Catatan (no. surat jalan, kondisi barang)"
                            value={receiptNote}
                            onChange={(event) => setReceiptNote(event.target.value)}
                            className="field max-w-sm flex-1"
                        />
                        <button type="submit" className="btn-primary">
                            <Icon name="check" className="size-3.5" /> Simpan Penerimaan
                        </button>
                    </div>
                    {panelErrors.items && <p className="field-error">{panelErrors.items}</p>}
                </form>
            )}

            {panel === 'return' && (
                <form onSubmit={sendBack} className="mt-3 animate-slide-down card border-amber-200 p-3">
                    <h3 className="text-[13px] font-semibold text-slate-800">Retur ke supplier (RTV)</h3>
                    <p className="text-[11px] text-slate-500">
                        Stok berkurang dan hutang ke supplier dipotong senilai harga beli barang yang dikembalikan.
                    </p>
                    <div className="mt-2 overflow-x-auto">
                        <table className="w-full text-xs">
                            <thead>
                                <tr className="text-left">
                                    <th className="th">Produk</th>
                                    <th className="th text-right">Bisa diretur</th>
                                    <th className="th">Jumlah retur</th>
                                    <th className="th text-right">Nilai</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {purchase.items
                                    .filter((item) => item.returnable_qty > 0)
                                    .map((item) => (
                                        <tr key={item.id}>
                                            <td className="px-3 py-1.5 font-medium text-slate-800">
                                                {item.product_name}
                                            </td>
                                            <td className="px-3 py-1.5 text-right tabular-nums text-slate-500">
                                                {item.returnable_qty}
                                            </td>
                                            <td className="px-3 py-1.5">
                                                <PackQtyInput
                                                    label={`Retur ${item.product_name}`}
                                                    value={sendingBack[item.id] ?? 0}
                                                    max={item.returnable_qty}
                                                    unitName={item.unit_name}
                                                    unitQty={item.unit_qty}
                                                    onChange={(qty) =>
                                                        setSendingBack({ ...sendingBack, [item.id]: qty })
                                                    }
                                                />
                                            </td>
                                            <td className="px-3 py-1.5 text-right tabular-nums text-slate-600">
                                                {rupiah(valueOf(item, sendingBack[item.id] ?? 0))}
                                            </td>
                                        </tr>
                                    ))}
                            </tbody>
                        </table>
                    </div>
                    <div className="mt-2 flex flex-wrap items-end gap-2">
                        <select
                            value={reason}
                            onChange={(event) => setReason(event.target.value)}
                            className="field w-44"
                        >
                            {returnReasons.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                        <input
                            type="text"
                            placeholder="Catatan"
                            value={returnNote}
                            onChange={(event) => setReturnNote(event.target.value)}
                            className="field max-w-sm flex-1"
                        />
                        <button type="submit" disabled={returnValue === 0} className="btn-primary">
                            Retur {rupiah(returnValue)}
                        </button>
                    </div>
                    {panelErrors.items && <p className="field-error">{panelErrors.items}</p>}
                </form>
            )}

            <div className="mt-3 grid gap-3 lg:grid-cols-[1fr_320px]">
                <div className="space-y-3">
                    <div className="overflow-hidden card">
                        <table className="w-full text-xs">
                            <thead className="bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th className="px-3 py-2 text-left">Produk</th>
                                    <th className="px-3 py-2 text-right">Qty</th>
                                    <th className="px-3 py-2 text-right">Diterima</th>
                                    <th className="px-3 py-2 text-right">Diretur</th>
                                    <th className="px-3 py-2 text-right">Harga beli</th>
                                    <th className="px-3 py-2 text-right">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {purchase.items.map((item) => (
                                    <tr key={item.id}>
                                        <td className="px-3 py-2 font-medium text-slate-800">
                                            {item.product_name}
                                            {item.expires_at && (
                                                <span className="block text-[11px] font-normal text-slate-500">
                                                    Kedaluwarsa {item.expires_at.split('-').reverse().join('/')}
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-3 py-2 text-right tabular-nums text-slate-600">
                                            {item.qty_label}
                                        </td>
                                        <td
                                            className={`px-3 py-2 text-right tabular-nums ${item.received_qty >= item.qty ? 'text-emerald-700' : 'text-amber-700'}`}
                                        >
                                            {item.received_qty}
                                        </td>
                                        <td className="px-3 py-2 text-right tabular-nums text-slate-500">
                                            {item.returned_qty || '-'}
                                        </td>
                                        <td className="px-3 py-2 text-right tabular-nums text-slate-600">
                                            {rupiah(item.unit_cost)}
                                            {item.unit_name && (
                                                <span className="text-slate-400"> /{item.unit_name}</span>
                                            )}
                                        </td>
                                        <td className="px-3 py-2 text-right tabular-nums font-medium text-slate-800">
                                            {rupiah(item.subtotal)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot className="bg-slate-50">
                                <tr>
                                    <td
                                        colSpan={5}
                                        className="px-3 py-2 text-right text-[11px] font-medium uppercase text-slate-500"
                                    >
                                        Total
                                    </td>
                                    <td className="px-3 py-2 text-right text-sm font-semibold tabular-nums text-slate-900">
                                        {rupiah(purchase.total)}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    {purchase.note && (
                        <p className="card p-3 text-xs text-slate-600">
                            <span className="font-medium text-slate-700">Catatan:</span> {purchase.note}
                        </p>
                    )}

                    {purchase.receipts.length > 0 && (
                        <div className="overflow-hidden card">
                            <h3 className="border-b border-slate-100 px-3 py-2 text-[13px] font-semibold text-slate-800">
                                Penerimaan Barang
                            </h3>
                            <ul className="divide-y divide-slate-100 text-xs">
                                {purchase.receipts.map((receipt) => (
                                    <li key={receipt.id} className="px-3 py-2">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span className="font-mono text-[11px] font-semibold text-emerald-700">
                                                {receipt.code}
                                            </span>
                                            <span className="text-[11px] text-slate-500">
                                                {receipt.received_at} · {receipt.user} ·{' '}
                                                <a
                                                    href={`/purchases/${purchase.id}/receipts/${receipt.id}/print`}
                                                    target="_blank"
                                                    rel="noopener"
                                                    className="font-semibold text-cyan-600"
                                                >
                                                    Cetak
                                                </a>
                                            </span>
                                        </div>
                                        <p className="mt-0.5 text-slate-600">
                                            {receipt.items
                                                .map(
                                                    (line) =>
                                                        `${line.product_name} ×${line.qty}${line.expires_at ? ` (ED ${line.expires_at})` : ''}`,
                                                )
                                                .join(', ')}
                                        </p>
                                        {receipt.note && <p className="text-[11px] text-slate-400">{receipt.note}</p>}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}

                    {purchase.returns.length > 0 && (
                        <div className="overflow-hidden card">
                            <h3 className="border-b border-slate-100 px-3 py-2 text-[13px] font-semibold text-slate-800">
                                Retur ke Supplier
                            </h3>
                            <ul className="divide-y divide-slate-100 text-xs">
                                {purchase.returns.map((sent) => (
                                    <li key={sent.id} className="px-3 py-2">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span className="font-mono text-[11px] font-semibold text-amber-700">
                                                {sent.code}
                                            </span>
                                            <span className="font-semibold tabular-nums text-slate-800">
                                                -{rupiah(sent.total)}
                                            </span>
                                        </div>
                                        <p className="mt-0.5 text-slate-600">
                                            {sent.items.map((line) => `${line.product_name} ×${line.qty}`).join(', ')}
                                        </p>
                                        <p className="text-[11px] text-slate-400">
                                            {sent.reason_label} · {sent.returned_at} · {sent.user}
                                            {sent.note ? ` · ${sent.note}` : ''} ·{' '}
                                            <a
                                                href={`/purchases/${purchase.id}/returns/${sent.id}/print`}
                                                target="_blank"
                                                rel="noopener"
                                                className="font-semibold text-cyan-600"
                                            >
                                                Cetak
                                            </a>
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}

                    <div className="overflow-hidden card">
                        <h3 className="border-b border-slate-100 px-3 py-2 text-[13px] font-semibold text-slate-800">
                            Riwayat Pembayaran
                        </h3>
                        {purchase.payments.length === 0 ? (
                            <p className="px-3 py-4 text-center text-xs text-slate-400">Belum ada pembayaran.</p>
                        ) : (
                            <table className="w-full text-xs">
                                <tbody className="divide-y divide-slate-100">
                                    {purchase.payments.map((payment, index) => (
                                        <tr key={index}>
                                            <td className="px-3 py-2 tabular-nums text-slate-600">{payment.paid_at}</td>
                                            <td className="px-3 py-2 text-slate-600">{payment.method_label}</td>
                                            <td className="px-3 py-2 text-slate-500">{payment.cashier}</td>
                                            <td className="px-3 py-2 text-slate-400">
                                                {[payment.amount < 0 ? 'Uang kembali' : null, payment.note]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </td>
                                            <td
                                                className={`px-3 py-2 text-right tabular-nums font-medium ${payment.amount < 0 ? 'text-amber-700' : 'text-emerald-700'}`}
                                            >
                                                {rupiah(payment.amount)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </div>
                </div>

                <div className="space-y-3">
                    <div className="card p-3 text-xs">
                        <h3 className="text-[13px] font-semibold text-slate-800">Ringkasan</h3>
                        <dl className="mt-2 space-y-1.5">
                            <div className="flex justify-between">
                                <dt className="text-slate-500">Total</dt>
                                <dd className="tabular-nums font-medium text-slate-800">{rupiah(purchase.total)}</dd>
                            </div>
                            {purchase.returned_total > 0 && (
                                <div className="flex justify-between">
                                    <dt className="text-slate-500">Retur ke supplier</dt>
                                    <dd className="tabular-nums font-medium text-amber-700">
                                        -{rupiah(purchase.returned_total)}
                                    </dd>
                                </div>
                            )}
                            <div className="flex justify-between">
                                <dt className="text-slate-500">Dibayar</dt>
                                <dd className="tabular-nums font-medium text-emerald-700">
                                    {rupiah(purchase.paid_amount)}
                                </dd>
                            </div>
                            <div className="flex justify-between border-t border-slate-100 pt-1.5">
                                <dt className="font-medium text-slate-700">Sisa hutang</dt>
                                <dd className="tabular-nums font-semibold text-rose-600">
                                    {rupiah(purchase.outstanding)}
                                </dd>
                            </div>
                            {purchase.overpaid > 0 && (
                                <div className="flex justify-between">
                                    <dt className="text-slate-500">Kelebihan bayar (tagih ke supplier)</dt>
                                    <dd className="tabular-nums font-semibold text-emerald-700">
                                        {rupiah(purchase.overpaid)}
                                    </dd>
                                </div>
                            )}
                        </dl>
                        <p className="mt-2 text-[11px] text-slate-400">Dibuat oleh {purchase.created_by}</p>
                        {purchase.received_by && (
                            <p className="text-[11px] text-slate-400">
                                Diterima {purchase.received_by} · {purchase.received_at}
                            </p>
                        )}
                    </div>

                    {due > 0 && (
                        <form onSubmit={pay} className="card p-3">
                            <h3 className="text-[13px] font-semibold text-slate-800">
                                {refunding ? 'Catat Uang Kembali' : 'Catat Pembayaran'}
                            </h3>
                            {refunding && (
                                <p className="text-[11px] text-slate-500">
                                    Supplier mengembalikan kelebihan bayar. Uang tunai masuk lagi ke laci kasir.
                                </p>
                            )}
                            <div className="mt-2 space-y-2">
                                <div>
                                    <label htmlFor="amount" className="field-label">
                                        Jumlah
                                    </label>
                                    <input
                                        id="amount"
                                        type="text"
                                        inputMode="numeric"
                                        value={amount}
                                        onChange={(event) => setAmount(parseNumber(event.target.value))}
                                        className={`field tabular-nums`}
                                        required
                                    />
                                    {errors.amount && <p className="field-error">{errors.amount}</p>}
                                </div>
                                <div>
                                    <label htmlFor="paid_at" className="field-label">
                                        Tanggal
                                    </label>
                                    <input
                                        id="paid_at"
                                        type="date"
                                        value={paidAt}
                                        onChange={(event) => setPaidAt(event.target.value)}
                                        className={`field tabular-nums`}
                                        required
                                    />
                                    {errors.paid_at && <p className="field-error">{errors.paid_at}</p>}
                                </div>
                                <div>
                                    <label htmlFor="payment_method" className="field-label">
                                        Metode
                                    </label>
                                    <select
                                        id="payment_method"
                                        value={method}
                                        onChange={(event) => setMethod(event.target.value)}
                                        className="field"
                                    >
                                        {paymentMethods.map((option) => (
                                            <option key={option.value} value={option.value}>
                                                {option.label}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label htmlFor="payment_note" className="field-label">
                                        Catatan
                                    </label>
                                    <input
                                        id="payment_note"
                                        type="text"
                                        value={note}
                                        onChange={(event) => setNote(event.target.value)}
                                        className="field"
                                    />
                                </div>
                            </div>
                            <button
                                type="submit"
                                disabled={processing}
                                className="mt-3 inline-flex h-9 w-full items-center justify-center gap-1.5 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-60"
                            >
                                <Icon name="wallet" className="size-3.5" />{' '}
                                {refunding ? 'Simpan Uang Kembali' : 'Simpan Pembayaran'}
                            </button>
                        </form>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
