import { useState } from 'react';

import { deleteJson, errorMessage, patchJson, postJson } from '../lib/http';
import { rupiah } from '../lib/format';
import BottomSheet from './BottomSheet';
import Icon from './Icon';

export type OpenBillItem = {
    id: number;
    product_id: number;
    name: string;
    price: number;
    qty: number;
    discount: number;
    note: string | null;
    modifier_ids: number[];
    modifiers: string | null;
    unit_id: number | null;
    unit_qty: number;
};
export type OpenBill = {
    id: number;
    code: string;
    order_type: string;
    table_number: string | null;
    customer_name: string | null;
    customer: { id: number; name: string; phone: string | null; points: number; debt: number } | null;
    /** QRIS money the customer paid from the table, still waiting for the sale to be finished. */
    qris_paid: { id: number; amount: number } | null;
    note: string | null;
    label: string;
    source: string;
    total: number;
    items_count: number;
    updated_at: string;
    items: OpenBillItem[];
};

export default function OpenBillsPanel({
    bills,
    activeBillId,
    onClose,
    onLoad,
    onChanged,
}: {
    bills: OpenBill[];
    activeBillId: number | null;
    onClose: () => void;
    onLoad: (bill: OpenBill) => void;
    onChanged: () => void;
}) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [expandedId, setExpandedId] = useState<number | null>(null);
    const [mergeSource, setMergeSource] = useState<Record<number, string>>({});
    const [splitQty, setSplitQty] = useState<Record<number, number>>({});

    async function run(action: () => Promise<{ ok: boolean; data: unknown; status: number }>) {
        if (busy) return;
        setBusy(true);
        setError('');
        const result = await action();
        setBusy(false);

        if (!result.ok) {
            setError(errorMessage(result.data, 'Operasi gagal. Coba lagi.'));
            return;
        }

        onChanged();
    }

    async function deleteBill(bill: OpenBill) {
        const warning = bill.qris_paid
            ? ` Pelanggan sudah membayar ${rupiah(bill.qris_paid.amount)} lewat QRIS; uangnya harus kamu kembalikan.`
            : '';
        if (!window.confirm(`Hapus pesanan terbuka ${bill.code}?${warning}`)) return;
        await run(() => deleteJson(`/open-bills/${bill.id}`));
    }

    async function moveBill(bill: OpenBill) {
        const target = window.prompt('Pindah ke meja nomor:', bill.table_number ?? '');
        if (target === null || target.trim() === '') return;
        await run(() => patchJson(`/open-bills/${bill.id}/move`, { table_number: target.trim() }));
    }

    async function mergeBill(bill: OpenBill) {
        const sourceId = mergeSource[bill.id];
        if (!sourceId) return;
        await run(() => postJson(`/open-bills/${bill.id}/merge`, { source_bill_id: Number(sourceId) }));
    }

    async function splitItem(bill: OpenBill, item: OpenBillItem) {
        const qty = splitQty[item.id] ?? 1;
        if (qty < 1) return;
        await run(() =>
            postJson(`/open-bills/${bill.id}/split`, {
                items: [{ open_bill_item_id: item.id, qty }],
            }),
        );
    }

    return (
        <BottomSheet label="Pesanan terbuka" onClose={onClose} className="lg:max-w-md">
            {(close) => (
                <>
                    <div className="flex items-center justify-between border-b border-slate-200 bg-white px-4 py-3">
                        <div>
                            <h3 className="text-sm font-semibold text-slate-900">Pesanan Terbuka</h3>
                            <p className="text-[11px] text-slate-500">{bills.length} pesanan belum dibayar</p>
                        </div>
                        <button
                            type="button"
                            onClick={close}
                            className="flex size-8 items-center justify-center rounded-md text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                        >
                            ×
                        </button>
                    </div>

                    {error && (
                        <p className="mx-3 mt-2 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] font-medium text-rose-700">
                            {error}
                        </p>
                    )}

                    <div className="min-h-0 flex-1 space-y-2.5 overflow-y-auto bg-slate-50 p-3">
                        {bills.length === 0 && (
                            <p className="rounded-xl border border-dashed border-slate-200 bg-white p-6 text-center text-xs text-slate-500">
                                Belum ada pesanan terbuka. Isi keranjang lalu tekan Simpan Pesanan.
                            </p>
                        )}

                        {bills.map((bill) => {
                            const others = bills.filter((other) => other.id !== bill.id);
                            const expanded = expandedId === bill.id;

                            return (
                                <div
                                    key={bill.id}
                                    className={`rounded-xl border bg-white p-3 ${
                                        activeBillId === bill.id
                                            ? 'border-cyan-300 ring-1 ring-cyan-200'
                                            : 'border-slate-200'
                                    }`}
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <p className="text-xs font-semibold text-slate-800">
                                                {bill.code} · {bill.label}
                                            </p>
                                            <p className="mt-0.5 text-[11px] text-slate-500 tabular-nums">
                                                {bill.items_count} item · {rupiah(bill.total)} · {bill.updated_at}
                                                {bill.source === 'qr' && (
                                                    <span className="ml-1 rounded-full bg-indigo-50 px-1.5 py-0.5 text-[9px] font-semibold text-indigo-700">
                                                        QR
                                                    </span>
                                                )}
                                                {bill.qris_paid && (
                                                    <span
                                                        title="Uang QRIS sudah masuk; selesaikan pesanannya"
                                                        className="ml-1 rounded-full bg-emerald-50 px-1.5 py-0.5 text-[9px] font-semibold text-emerald-700"
                                                    >
                                                        Dibayar
                                                    </span>
                                                )}
                                            </p>
                                            {bill.note && (
                                                <p className="mt-0.5 text-[10px] text-slate-500">{bill.note}</p>
                                            )}
                                        </div>
                                        {activeBillId === bill.id && (
                                            <span className="rounded-full bg-cyan-50 px-1.5 py-0.5 text-[9px] font-semibold text-cyan-700">
                                                Sedang diedit
                                            </span>
                                        )}
                                    </div>

                                    <div className="mt-2 flex flex-wrap items-center gap-1.5">
                                        <button
                                            type="button"
                                            disabled={busy}
                                            onClick={() => onLoad(bill)}
                                            className="h-7 rounded-md bg-cyan-600 px-2.5 text-[11px] font-semibold text-white hover:bg-cyan-700 disabled:opacity-50"
                                        >
                                            Muat ke keranjang
                                        </button>
                                        <button
                                            type="button"
                                            disabled={busy}
                                            onClick={() => moveBill(bill)}
                                            className="h-7 rounded-md border border-slate-200 px-2.5 text-[11px] font-semibold text-slate-600 hover:border-cyan-300 disabled:opacity-50"
                                        >
                                            Pindah meja
                                        </button>
                                        <button
                                            type="button"
                                            disabled={busy}
                                            onClick={() => setExpandedId(expanded ? null : bill.id)}
                                            className="h-7 rounded-md border border-slate-200 px-2.5 text-[11px] font-semibold text-slate-600 hover:border-cyan-300 disabled:opacity-50"
                                        >
                                            {expanded ? 'Tutup rincian' : 'Rincian & pisah'}
                                        </button>
                                        <button
                                            type="button"
                                            disabled={busy}
                                            onClick={() => deleteBill(bill)}
                                            className="flex size-7 items-center justify-center rounded-md border border-slate-200 text-slate-400 hover:border-rose-300 hover:text-rose-600 disabled:opacity-50"
                                            title="Hapus pesanan"
                                        >
                                            <Icon name="trash" className="size-3" />
                                        </button>
                                    </div>

                                    {others.length > 0 && (
                                        <div className="mt-2 flex items-center gap-1.5">
                                            <select
                                                value={mergeSource[bill.id] ?? ''}
                                                onChange={(event) =>
                                                    setMergeSource({ ...mergeSource, [bill.id]: event.target.value })
                                                }
                                                className="h-7 min-w-0 flex-1 rounded-md border border-slate-200 bg-white px-2 text-[11px] text-slate-700"
                                            >
                                                <option value="">Gabung pesanan lain ke sini…</option>
                                                {others.map((other) => (
                                                    <option key={other.id} value={other.id}>
                                                        {other.code} · {other.label} · {rupiah(other.total)}
                                                    </option>
                                                ))}
                                            </select>
                                            <button
                                                type="button"
                                                disabled={busy || !mergeSource[bill.id]}
                                                onClick={() => mergeBill(bill)}
                                                className="h-7 rounded-md border border-slate-200 px-2.5 text-[11px] font-semibold text-slate-600 hover:border-cyan-300 disabled:opacity-40"
                                            >
                                                Gabung
                                            </button>
                                        </div>
                                    )}

                                    {expanded && (
                                        <ul className="mt-2 space-y-1.5 border-t border-slate-100 pt-2">
                                            {bill.items.map((item) => (
                                                <li key={item.id} className="rounded-md bg-slate-50 px-2 py-1.5">
                                                    <div className="flex items-start justify-between gap-2 text-[11px]">
                                                        <div className="min-w-0">
                                                            <p className="font-medium text-slate-800">
                                                                {item.qty}× {item.name}
                                                            </p>
                                                            {item.modifiers && (
                                                                <p className="text-[10px] text-cyan-700">
                                                                    {item.modifiers}
                                                                </p>
                                                            )}
                                                            {item.note && (
                                                                <p className="text-[10px] text-slate-500">
                                                                    Catatan: {item.note}
                                                                </p>
                                                            )}
                                                            <p className="text-[10px] text-slate-400 tabular-nums">
                                                                {rupiah(item.price * item.qty - item.discount)}
                                                            </p>
                                                        </div>
                                                        {item.qty > 1 && (
                                                            <div className="flex items-center gap-1">
                                                                <input
                                                                    type="number"
                                                                    min={1}
                                                                    max={item.qty}
                                                                    value={splitQty[item.id] ?? 1}
                                                                    onChange={(event) =>
                                                                        setSplitQty({
                                                                            ...splitQty,
                                                                            [item.id]: Number(event.target.value),
                                                                        })
                                                                    }
                                                                    className="h-6 w-12 rounded border border-slate-200 px-1 text-right text-[10px]"
                                                                />
                                                                <button
                                                                    type="button"
                                                                    disabled={busy}
                                                                    onClick={() => splitItem(bill, item)}
                                                                    className="h-6 rounded border border-slate-200 bg-white px-1.5 text-[10px] font-semibold text-slate-600 hover:border-cyan-300 disabled:opacity-50"
                                                                >
                                                                    Pisah
                                                                </button>
                                                            </div>
                                                        )}
                                                    </div>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                </>
            )}
        </BottomSheet>
    );
}
