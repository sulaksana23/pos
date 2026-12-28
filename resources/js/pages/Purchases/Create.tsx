import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';
import { rupiah, parseNumber } from '../../lib/format';
import type { SharedProps } from '../../types';

type SupplierOption = { id: number; name: string; payment_terms: number };
type UnitOption = { id: number; name: string; qty: number };
type ProductOption = { id: number; label: string; cost: number; stock: number; units: UnitOption[] };
type EditedPurchase = {
    id: number;
    code: string;
    items_locked: boolean;
    supplier_id: number;
    ordered_at: string;
    due_date: string | null;
    not_after: string | null;
    note: string | null;
    items: { product_id: number; unit_id: number | null; qty: number; cost: number; expires_at: string | null }[];
};
type ItemRow = { product_id: string; unit_id: string; qty: number; cost: number; expires_at: string };
type Suggestion = { product_id: number; qty: number; cost: number };

const emptyItem: ItemRow = { product_id: '', unit_id: '', qty: 1, cost: 0, expires_at: '' };

export default function Create({
    suppliers,
    products,
    suggestions,
    purchase,
}: {
    suppliers: SupplierOption[];
    products: ProductOption[];
    suggestions: Suggestion[];
    purchase: EditedPurchase | null;
}) {
    const locked = purchase?.items_locked ?? false;
    const title = purchase ? `Ubah ${purchase.code}` : 'Buat Pembelian';
    const { today } = usePage<SharedProps>().props;
    const [supplierId, setSupplierId] = useState(purchase ? String(purchase.supplier_id) : '');
    const [orderedAt, setOrderedAt] = useState(purchase?.ordered_at ?? today);
    const [dueDate, setDueDate] = useState(purchase?.due_date ?? '');
    const [notAfter, setNotAfter] = useState(purchase?.not_after ?? '');
    const termsOf = (id: string) => suppliers.find((supplier) => String(supplier.id) === id)?.payment_terms ?? 0;

    /** The supplier's credit terms counted from the order date, or empty for cash suppliers. */
    function dueFrom(id: string, ordered: string): string {
        const terms = termsOf(id);
        if (terms <= 0 || !ordered) return '';
        const date = new Date(`${ordered}T00:00:00Z`);
        date.setUTCDate(date.getUTCDate() + terms);
        return date.toISOString().slice(0, 10);
    }
    const [note, setNote] = useState(purchase?.note ?? '');
    const [receiveNow, setReceiveNow] = useState(false);
    const [items, setItems] = useState<ItemRow[]>(
        purchase
            ? purchase.items.map((item) => ({
                  product_id: String(item.product_id),
                  unit_id: item.unit_id === null ? '' : String(item.unit_id),
                  qty: item.qty,
                  cost: item.cost,
                  expires_at: item.expires_at ?? '',
              }))
            : [emptyItem],
    );
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const total = items.reduce((sum, item) => sum + item.qty * item.cost, 0);

    function updateItem(index: number, patch: Partial<ItemRow>) {
        setItems(items.map((item, current) => (current === index ? { ...item, ...patch } : item)));
    }

    function pickProduct(index: number, value: string) {
        const product = products.find((option) => String(option.id) === value);
        updateItem(index, { product_id: value, unit_id: '', cost: product ? product.cost : 0 });
    }

    function unitsOf(item: ItemRow): UnitOption[] {
        return products.find((option) => String(option.id) === item.product_id)?.units ?? [];
    }

    function sizeOf(item: ItemRow, unitId: string): number {
        return unitsOf(item).find((unit) => String(unit.id) === unitId)?.qty ?? 1;
    }

    /** Keeps the price per piece, so switching to a box multiplies it. */
    function pickUnit(index: number, unitId: string) {
        const item = items[index];
        const perPiece = item.cost / sizeOf(item, item.unit_id);
        updateItem(index, { unit_id: unitId, cost: Math.round(perPiece * sizeOf(item, unitId)) });
    }

    function submit(event: React.FormEvent) {
        event.preventDefault();
        setProcessing(true);
        router[purchase ? 'put' : 'post'](
            purchase ? `/purchases/${purchase.id}` : '/purchases',
            {
                supplier_id: Number(supplierId),
                ordered_at: orderedAt,
                due_date: dueDate || null,
                not_after: notAfter || null,
                note: note || null,
                receive_now: receiveNow,
                items: items.map((item) => ({
                    product_id: Number(item.product_id),
                    unit_id: item.unit_id ? Number(item.unit_id) : null,
                    qty: item.qty,
                    cost: item.cost,
                    expires_at: item.expires_at || null,
                })),
            },
            {
                onError: (bag: Record<string, string>) => setErrors(bag),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <AppLayout title={title}>
            <Head title={title} />

            <div className="flex items-center gap-2">
                <Link
                    href={purchase ? `/purchases/${purchase.id}` : '/purchases'}
                    className="flex size-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition hover:text-cyan-600"
                >
                    <Icon name="arrow-left" className="size-4" />
                </Link>
                <h2 className="text-[15px] font-semibold tracking-tight text-slate-900">{title}</h2>
            </div>
            {locked && (
                <p className="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                    Sebagian barang sudah datang, jadi hanya jatuh tempo, batas terima, dan catatan yang bisa diubah.
                </p>
            )}

            <form onSubmit={submit} className="mt-3 grid gap-3 lg:grid-cols-[1fr_320px]">
                <div className="space-y-3">
                    <div className="card p-3">
                        <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                            <div>
                                <label htmlFor="supplier_id" className="field-label">
                                    Supplier
                                </label>
                                <select
                                    id="supplier_id"
                                    value={supplierId}
                                    onChange={(event) => {
                                        setSupplierId(event.target.value);
                                        setDueDate(dueFrom(event.target.value, orderedAt));
                                    }}
                                    className="field"
                                    disabled={locked}
                                    required
                                >
                                    <option value="">Pilih supplier</option>
                                    {suppliers.map((supplier) => (
                                        <option key={supplier.id} value={supplier.id}>
                                            {supplier.name}
                                            {supplier.payment_terms > 0
                                                ? ` (tempo ${supplier.payment_terms} hari)`
                                                : ''}
                                        </option>
                                    ))}
                                </select>
                                {errors.supplier_id && <p className="field-error">{errors.supplier_id}</p>}
                            </div>
                            <div>
                                <label htmlFor="ordered_at" className="field-label">
                                    Tanggal pesan
                                </label>
                                <input
                                    id="ordered_at"
                                    type="date"
                                    value={orderedAt}
                                    onChange={(event) => {
                                        setOrderedAt(event.target.value);
                                        if (termsOf(supplierId) > 0)
                                            setDueDate(dueFrom(supplierId, event.target.value));
                                    }}
                                    className={`field tabular-nums`}
                                    disabled={locked}
                                    required
                                />
                                {errors.ordered_at && <p className="field-error">{errors.ordered_at}</p>}
                            </div>
                            <div>
                                <label htmlFor="due_date" className="field-label">
                                    Jatuh tempo
                                </label>
                                <input
                                    id="due_date"
                                    type="date"
                                    value={dueDate}
                                    onChange={(event) => setDueDate(event.target.value)}
                                    className={`field tabular-nums`}
                                />
                                {termsOf(supplierId) > 0 && (
                                    <p className="mt-1 text-[11px] text-slate-400">
                                        Otomatis dari tempo supplier ({termsOf(supplierId)} hari), bisa diubah.
                                    </p>
                                )}
                                {errors.due_date && <p className="field-error">{errors.due_date}</p>}
                            </div>
                            <div>
                                <label htmlFor="not_after" className="field-label">
                                    Batas terima (not after)
                                </label>
                                <input
                                    id="not_after"
                                    type="date"
                                    min={orderedAt}
                                    value={notAfter}
                                    onChange={(event) => setNotAfter(event.target.value)}
                                    className="field tabular-nums"
                                />
                                <p className="mt-1 text-[11px] text-slate-400">
                                    Barang yang datang setelah tanggal ini ditolak.
                                </p>
                                {errors.not_after && <p className="field-error">{errors.not_after}</p>}
                            </div>
                        </div>
                        <div className="mt-2">
                            <label htmlFor="note" className="field-label">
                                Catatan
                            </label>
                            <input
                                id="note"
                                type="text"
                                value={note}
                                onChange={(event) => setNote(event.target.value)}
                                className="field"
                            />
                        </div>
                    </div>

                    <fieldset disabled={locked} className="card p-3 disabled:opacity-60">
                        <div className="flex items-center justify-between">
                            <h3 className="text-[13px] font-semibold text-slate-800">Barang</h3>
                            <div className="flex flex-wrap gap-2">
                                {suggestions.length > 0 && (
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setItems(
                                                suggestions.map((suggestion) => ({
                                                    product_id: String(suggestion.product_id),
                                                    unit_id: '',
                                                    qty: suggestion.qty,
                                                    cost: suggestion.cost,
                                                    expires_at: '',
                                                })),
                                            )
                                        }
                                        className="inline-flex h-8 items-center gap-1.5 rounded-lg border border-amber-200 bg-amber-50 px-2.5 text-xs font-medium text-amber-700 transition hover:bg-amber-100"
                                    >
                                        Isi dari stok menipis ({suggestions.length})
                                    </button>
                                )}
                                <button
                                    type="button"
                                    onClick={() => setItems([...items, emptyItem])}
                                    className="inline-flex h-8 items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 text-xs font-medium text-slate-600 transition hover:bg-slate-50"
                                >
                                    <Icon name="plus" className="size-3.5" /> Tambah baris
                                </button>
                            </div>
                        </div>
                        {errors.items && <p className="field-error">{errors.items}</p>}

                        <div className="mt-2 space-y-2">
                            {items.map((item, index) => (
                                <div key={index} className="flex flex-wrap items-end gap-2">
                                    <div className="min-w-[200px] flex-1">
                                        <label htmlFor={`product-${index}`} className="field-label">
                                            Produk
                                        </label>
                                        <select
                                            id={`product-${index}`}
                                            value={item.product_id}
                                            onChange={(event) => pickProduct(index, event.target.value)}
                                            className="field"
                                            required
                                        >
                                            <option value="">Pilih produk</option>
                                            {products.map((product) => (
                                                <option key={product.id} value={product.id}>
                                                    {product.label}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="w-20">
                                        <label htmlFor={`qty-${index}`} className="field-label">
                                            Qty
                                        </label>
                                        <input
                                            id={`qty-${index}`}
                                            type="number"
                                            min={1}
                                            value={item.qty}
                                            onChange={(event) => updateItem(index, { qty: Number(event.target.value) })}
                                            className={`field tabular-nums`}
                                            required
                                        />
                                    </div>
                                    {unitsOf(item).length > 0 && (
                                        <div className="w-28">
                                            <label htmlFor={`unit-${index}`} className="field-label">
                                                Satuan
                                            </label>
                                            <select
                                                id={`unit-${index}`}
                                                value={item.unit_id}
                                                onChange={(event) => pickUnit(index, event.target.value)}
                                                className="field"
                                            >
                                                <option value="">Biji</option>
                                                {unitsOf(item).map((unit) => (
                                                    <option key={unit.id} value={unit.id}>
                                                        {unit.name} ({unit.qty})
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                    )}
                                    <div className="w-32">
                                        <label htmlFor={`cost-${index}`} className="field-label">
                                            {item.unit_id ? 'Harga per satuan' : 'Harga beli'}
                                        </label>
                                        <input
                                            id={`cost-${index}`}
                                            type="text"
                                            inputMode="numeric"
                                            value={item.cost}
                                            onChange={(event) =>
                                                updateItem(index, { cost: parseNumber(event.target.value) })
                                            }
                                            className={`field tabular-nums`}
                                            required
                                        />
                                    </div>
                                    <div className="w-36">
                                        <label htmlFor={`expires-${index}`} className="field-label">
                                            Kedaluwarsa
                                        </label>
                                        <input
                                            id={`expires-${index}`}
                                            type="date"
                                            value={item.expires_at}
                                            onChange={(event) => updateItem(index, { expires_at: event.target.value })}
                                            className={`field tabular-nums`}
                                        />
                                    </div>
                                    <div className="w-24 pb-2 text-right text-xs font-medium tabular-nums text-slate-700">
                                        {rupiah(item.qty * item.cost)}
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => setItems(items.filter((_, current) => current !== index))}
                                        disabled={items.length === 1}
                                        className="mb-0.5 flex size-8 items-center justify-center rounded-md text-slate-400 transition hover:bg-rose-50 hover:text-rose-600 disabled:opacity-40"
                                        title="Hapus baris"
                                    >
                                        <Icon name="trash" className="size-3.5" />
                                    </button>
                                </div>
                            ))}
                        </div>
                    </fieldset>
                </div>

                <div className="h-fit card p-3">
                    <h3 className="text-[13px] font-semibold text-slate-800">Ringkasan</h3>
                    <div className="mt-2 flex items-center justify-between text-xs text-slate-600">
                        <span>Total</span>
                        <span className="text-sm font-semibold tabular-nums text-slate-900">{rupiah(total)}</span>
                    </div>
                    {!purchase && (
                        <>
                            <label className="mt-3 flex items-center gap-2 text-xs text-slate-700">
                                <input
                                    type="checkbox"
                                    checked={receiveNow}
                                    onChange={(event) => setReceiveNow(event.target.checked)}
                                    className="size-4 rounded border-slate-300 text-cyan-600"
                                />
                                Barang langsung diterima
                            </label>
                            <p className="mt-1 text-[11px] text-slate-500">
                                Jika dicentang, stok bertambah dan harga beli produk diperbarui sekarang.
                            </p>
                        </>
                    )}
                    <button
                        type="submit"
                        disabled={processing}
                        className="mt-3 inline-flex h-9 w-full items-center justify-center gap-1.5 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-60"
                    >
                        <Icon name="check" className="size-3.5" /> {purchase ? 'Simpan Perubahan' : 'Simpan Pembelian'}
                    </button>
                </div>
            </form>
        </AppLayout>
    );
}
