import { Head, Link, router } from '@inertiajs/react';
import { useMemo, useState } from 'react';

import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';
import { number, parseNumber, rupiah } from '../../lib/format';

type Count = {
    id: number;
    status: 'counting' | 'submitted' | 'approved' | 'cancelled';
    status_label: string;
    note: string | null;
    created_at: string;
    decided_at: string | null;
};
type Item = {
    id: number;
    product_id: number;
    name: string;
    sku: string;
    unit_name: string | null;
    counted: number;
    expected?: number;
    difference?: number;
    value?: number;
};
type Product = {
    id: number;
    name: string;
    sku: string;
    barcode: string | null;
    unit_name: string | null;
    inactive: boolean;
};

export default function Show({
    count,
    items,
    products,
    canDecide,
}: {
    count: Count;
    items: Item[];
    products: Product[];
    canDecide: boolean;
}) {
    const counting = count.status === 'counting';
    const [query, setQuery] = useState('');
    const [picked, setPicked] = useState<Product | null>(null);
    const [qty, setQty] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const counted = useMemo(() => new Map(items.map((item) => [item.product_id, item])), [items]);

    const matches = useMemo(() => {
        const term = query.trim().toLowerCase();
        if (term === '') return [];
        const exact = products.find(
            (product) => product.barcode === query.trim() || product.sku.toLowerCase() === term,
        );
        if (exact) return [exact];
        return products.filter((product) => product.name.toLowerCase().includes(term)).slice(0, 8);
    }, [query, products]);

    const totalValue = items.reduce((sum, item) => sum + (item.value ?? 0), 0);
    const differing = items.filter((item) => (item.difference ?? 0) !== 0).length;

    function pick(product: Product) {
        setPicked(product);
        setQty(counted.get(product.id)?.counted.toString() ?? '');
        setQuery('');
    }

    function save(event: React.FormEvent) {
        event.preventDefault();
        if (!picked) return;
        setProcessing(true);
        router.post(
            `/stock-counts/${count.id}/items`,
            { product_id: picked.id, counted: parseNumber(qty) },
            {
                preserveScroll: true,
                onError: (bag: Record<string, string>) => setErrors(bag),
                onSuccess: () => {
                    setPicked(null);
                    setQty('');
                    setErrors({});
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    const submit = () =>
        window.confirm('Kirim hasil hitung? Setelah dikirim, angka tidak bisa diubah lagi.') &&
        router.post(`/stock-counts/${count.id}/submission`, {}, { preserveScroll: true });
    const approve = () =>
        window.confirm('Setujui dan sesuaikan stok sesuai hasil hitung?') &&
        router.post(`/stock-counts/${count.id}/approval`, {}, { preserveScroll: true });
    const cancel = () =>
        window.confirm('Batalkan stok opname ini? Stok tidak berubah.') && router.delete(`/stock-counts/${count.id}`);

    return (
        <AppLayout title="Stok Opname">
            <Head title={`Stok Opname #${count.id}`} />

            <div className="flex items-center gap-2">
                <Link
                    href="/stock-counts"
                    aria-label="Kembali"
                    className="flex size-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600"
                >
                    <Icon name="arrow-left" className="size-4" />
                </Link>
                <div>
                    <h2 className="text-sm font-semibold text-slate-900">Stok Opname #{count.id}</h2>
                    <p className="text-[11px] text-slate-500">
                        {count.status_label} · {count.created_at}
                        {count.note ? ` · ${count.note}` : ''}
                    </p>
                </div>
            </div>

            {counting && (
                <div className="mt-3 card p-3">
                    <label htmlFor="find" className="field-label">
                        Pindai barcode atau cari barang
                    </label>
                    <input
                        id="find"
                        autoFocus
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        onKeyDown={(event) => {
                            if (event.key === 'Enter' && matches.length === 1) {
                                event.preventDefault();
                                pick(matches[0]);
                            }
                        }}
                        className="field"
                        placeholder="Nama, SKU, atau barcode"
                    />
                    {matches.length > 0 && (
                        <ul className="mt-1 divide-y divide-slate-100 rounded-lg border border-slate-200 text-xs">
                            {matches.map((product) => (
                                <li key={product.id}>
                                    <button
                                        type="button"
                                        onClick={() => pick(product)}
                                        className="flex w-full justify-between px-2.5 py-2 text-left hover:bg-cyan-50"
                                    >
                                        <span className="font-medium text-slate-800">{product.name}</span>
                                        <span className="text-slate-400">
                                            {counted.has(product.id) ? 'sudah dihitung' : product.sku}
                                        </span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}

                    {picked && (
                        <form
                            onSubmit={save}
                            className="mt-3 flex flex-wrap items-end gap-2 rounded-lg bg-cyan-50/60 p-2.5"
                        >
                            <div className="min-w-40 flex-1">
                                <p className="text-xs font-semibold text-slate-800">{picked.name}</p>
                                <label htmlFor="counted" className="field-label">
                                    Jumlah di rak{picked.unit_name ? ` (${picked.unit_name})` : ''}
                                </label>
                                <input
                                    id="counted"
                                    autoFocus
                                    inputMode="numeric"
                                    required
                                    value={qty}
                                    onChange={(event) => setQty(event.target.value.replace(/\D/g, ''))}
                                    className="field tabular-nums"
                                />
                            </div>
                            <button
                                type="submit"
                                disabled={processing}
                                className="h-9 rounded-lg bg-cyan-600 px-4 text-xs font-semibold text-white hover:bg-cyan-700 disabled:opacity-60"
                            >
                                Simpan
                            </button>
                            <button
                                type="button"
                                onClick={() => setPicked(null)}
                                className="h-9 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-600"
                            >
                                Batal
                            </button>
                        </form>
                    )}
                    {Object.values(errors).map((message) => (
                        <p key={message} className="field-error">
                            {message}
                        </p>
                    ))}
                </div>
            )}

            <div className="mt-3 card overflow-hidden">
                <div className="flex items-center justify-between border-b border-slate-100 px-3 py-2">
                    <h3 className="text-[13px] font-semibold text-slate-800">Hasil hitung ({items.length} barang)</h3>
                    {canDecide && items.length > 0 && (
                        <span className="text-[11px] text-slate-500">
                            {differing} selisih · nilai{' '}
                            <span className={`font-semibold ${totalValue < 0 ? 'text-rose-600' : 'text-emerald-700'}`}>
                                {totalValue < 0 ? `- ${rupiah(-totalValue)}` : rupiah(totalValue)}
                            </span>
                        </span>
                    )}
                </div>
                <table className="w-full text-xs">
                    <thead className="bg-slate-50 text-[11px] text-slate-500">
                        <tr>
                            <th className="px-3 py-1.5 text-left font-medium">Barang</th>
                            <th className="px-3 py-1.5 text-right font-medium">Dihitung</th>
                            {canDecide && <th className="px-3 py-1.5 text-right font-medium">Sistem</th>}
                            {canDecide && <th className="px-3 py-1.5 text-right font-medium">Selisih</th>}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {items.map((item) => (
                            <tr key={item.id}>
                                <td className="px-3 py-1.5">
                                    <span className="font-medium text-slate-800">{item.name}</span>
                                    <span className="block text-[10px] text-slate-400">{item.sku}</span>
                                </td>
                                <td className="px-3 py-1.5 text-right tabular-nums">
                                    {number(item.counted)} {item.unit_name ?? ''}
                                </td>
                                {canDecide && (
                                    <td className="px-3 py-1.5 text-right tabular-nums">
                                        {number(item.expected ?? 0)}
                                    </td>
                                )}
                                {canDecide && (
                                    <td
                                        className={`px-3 py-1.5 text-right font-semibold tabular-nums ${(item.difference ?? 0) < 0 ? 'text-rose-600' : (item.difference ?? 0) > 0 ? 'text-emerald-700' : 'text-slate-400'}`}
                                    >
                                        {(item.difference ?? 0) > 0 ? '+' : ''}
                                        {number(item.difference ?? 0)}
                                        {(item.value ?? 0) !== 0 && (
                                            <span className="block text-[10px] font-medium">
                                                {rupiah(Math.abs(item.value ?? 0))}
                                            </span>
                                        )}
                                    </td>
                                )}
                            </tr>
                        ))}
                        {items.length === 0 && (
                            <tr>
                                <td colSpan={4} className="px-3 py-4 text-slate-400">
                                    Belum ada barang yang dihitung.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>

            <div className="mt-3 flex flex-wrap gap-2">
                {counting && (
                    <button
                        type="button"
                        onClick={submit}
                        className="h-9 rounded-lg bg-cyan-600 px-4 text-xs font-semibold text-white hover:bg-cyan-700"
                    >
                        Kirim hasil hitung
                    </button>
                )}
                {canDecide && count.status === 'submitted' && (
                    <button
                        type="button"
                        onClick={approve}
                        className="h-9 rounded-lg bg-emerald-600 px-4 text-xs font-semibold text-white hover:bg-emerald-700"
                    >
                        Setujui & sesuaikan stok
                    </button>
                )}
                {canDecide && (counting || count.status === 'submitted') && (
                    <button
                        type="button"
                        onClick={cancel}
                        className="h-9 rounded-lg border border-rose-200 bg-white px-4 text-xs font-semibold text-rose-600 hover:bg-rose-50"
                    >
                        Batalkan
                    </button>
                )}
            </div>
        </AppLayout>
    );
}
