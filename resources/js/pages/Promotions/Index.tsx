import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';

type Kind = 'free_items' | 'percent';
type PromotionRow = {
    id: number;
    name: string;
    kind: Kind;
    label: string;
    product_id: number | null;
    product: string | null;
    category: string | null;
    buy_qty: number;
    free_qty: number;
    percent: number;
    starts_on: string | null;
    ends_on: string | null;
    start_time: string | null;
    end_time: string | null;
    is_active: boolean;
};

const blank = {
    name: '',
    kind: 'free_items' as Kind,
    scope: 'product' as 'product' | 'category' | 'all',
    product_id: '',
    category: '',
    buy_qty: '2',
    free_qty: '1',
    percent: '10',
    starts_on: '',
    ends_on: '',
    start_time: '',
    end_time: '',
    is_active: true,
};

export default function Index({
    promotions,
    products,
    categories,
}: {
    promotions: PromotionRow[];
    products: { id: number; label: string }[];
    categories: string[];
}) {
    const [form, setForm] = useState(blank);
    const [editing, setEditing] = useState<number | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const error = (key: string) => errors[key] && <p className="field-error">{errors[key]}</p>;

    function edit(promotion: PromotionRow) {
        setEditing(promotion.id);
        setErrors({});
        setForm({
            name: promotion.name,
            kind: promotion.kind,
            scope: promotion.product_id ? 'product' : promotion.category ? 'category' : 'all',
            product_id: promotion.product_id ? String(promotion.product_id) : '',
            category: promotion.category ?? '',
            buy_qty: String(promotion.buy_qty || 2),
            free_qty: String(promotion.free_qty || 1),
            percent: String(promotion.percent || 10),
            starts_on: promotion.starts_on ?? '',
            ends_on: promotion.ends_on ?? '',
            start_time: promotion.start_time ?? '',
            end_time: promotion.end_time ?? '',
            is_active: promotion.is_active,
        });
    }

    function reset() {
        setEditing(null);
        setErrors({});
        setForm(blank);
    }

    function submit(event: React.FormEvent) {
        event.preventDefault();
        setProcessing(true);

        const payload = {
            name: form.name,
            kind: form.kind,
            product_id: form.scope === 'product' && form.product_id ? Number(form.product_id) : null,
            category: form.scope === 'category' ? form.category : null,
            buy_qty: form.kind === 'free_items' ? Number(form.buy_qty) : null,
            free_qty: form.kind === 'free_items' ? Number(form.free_qty) : null,
            percent: form.kind === 'percent' ? Number(form.percent) : null,
            starts_on: form.starts_on || null,
            ends_on: form.ends_on || null,
            start_time: form.start_time || null,
            end_time: form.end_time || null,
            is_active: form.is_active,
        };
        const options = {
            preserveScroll: true,
            onError: (bag: Record<string, string>) => setErrors(bag),
            onSuccess: reset,
            onFinish: () => setProcessing(false),
        };

        if (editing === null) router.post('/promotions', payload, options);
        else router.put(`/promotions/${editing}`, payload, options);
    }

    function remove(promotion: PromotionRow) {
        if (window.confirm(`Hapus promo ${promotion.name}?`)) {
            router.delete(`/promotions/${promotion.id}`, { preserveScroll: true });
        }
    }

    function target(promotion: PromotionRow) {
        if (promotion.product) return promotion.product;
        if (promotion.category) return `Kategori ${promotion.category}`;
        return 'Semua produk';
    }

    function when(promotion: PromotionRow) {
        const dates =
            promotion.starts_on || promotion.ends_on
                ? `${promotion.starts_on ?? '…'} s/d ${promotion.ends_on ?? '…'}`
                : 'Setiap hari';
        const hours = promotion.start_time ? `, ${promotion.start_time}–${promotion.end_time}` : '';
        return dates + hours;
    }

    return (
        <AppLayout title="Promo Otomatis">
            <Head title="Promo Otomatis" />

            <div>
                <h2 className="page-title max-md:hidden">
                    <span className="flex size-7 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600">
                        <Icon name="tag" className="size-4" />
                    </span>
                    Promo Otomatis
                </h2>
                <p className="page-subtitle">
                    Beli X gratis Y atau diskon persen, termasuk happy hour. Kasir tidak perlu memasukkan kode; potongan
                    terbaik dipasang sendiri di keranjang.
                </p>
            </div>

            <form onSubmit={submit} className="mt-3 card p-3">
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="lg:col-span-2">
                        <label htmlFor="name" className="field-label">
                            Nama promo
                        </label>
                        <input
                            id="name"
                            value={form.name}
                            placeholder="Happy hour kopi"
                            onChange={(event) => setForm({ ...form, name: event.target.value })}
                            className="field"
                        />
                        {error('name')}
                    </div>
                    <div>
                        <label htmlFor="kind" className="field-label">
                            Jenis
                        </label>
                        <select
                            id="kind"
                            value={form.kind}
                            onChange={(event) => setForm({ ...form, kind: event.target.value as Kind })}
                            className="field"
                        >
                            <option value="free_items">Beli X gratis Y</option>
                            <option value="percent">Diskon %</option>
                        </select>
                    </div>
                    {form.kind === 'free_items' ? (
                        <div className="grid grid-cols-2 gap-2">
                            <div>
                                <label htmlFor="buy_qty" className="field-label">
                                    Beli
                                </label>
                                <input
                                    id="buy_qty"
                                    inputMode="numeric"
                                    value={form.buy_qty}
                                    onChange={(event) => setForm({ ...form, buy_qty: event.target.value })}
                                    className="field"
                                />
                            </div>
                            <div>
                                <label htmlFor="free_qty" className="field-label">
                                    Gratis
                                </label>
                                <input
                                    id="free_qty"
                                    inputMode="numeric"
                                    value={form.free_qty}
                                    onChange={(event) => setForm({ ...form, free_qty: event.target.value })}
                                    className="field"
                                />
                            </div>
                            <div className="col-span-2">
                                {error('buy_qty')}
                                {error('free_qty')}
                            </div>
                        </div>
                    ) : (
                        <div>
                            <label htmlFor="percent" className="field-label">
                                Diskon (%)
                            </label>
                            <input
                                id="percent"
                                inputMode="numeric"
                                value={form.percent}
                                onChange={(event) => setForm({ ...form, percent: event.target.value })}
                                className="field"
                            />
                            {error('percent')}
                        </div>
                    )}

                    <div>
                        <label htmlFor="scope" className="field-label">
                            Berlaku untuk
                        </label>
                        <select
                            id="scope"
                            value={form.scope}
                            onChange={(event) => setForm({ ...form, scope: event.target.value as typeof form.scope })}
                            className="field"
                        >
                            <option value="product">Satu produk</option>
                            <option value="category">Satu kategori</option>
                            <option value="all">Semua produk</option>
                        </select>
                    </div>
                    {form.scope === 'product' && (
                        <div className="lg:col-span-3">
                            <label htmlFor="product_id" className="field-label">
                                Produk
                            </label>
                            <select
                                id="product_id"
                                required
                                value={form.product_id}
                                onChange={(event) => setForm({ ...form, product_id: event.target.value })}
                                className="field"
                            >
                                <option value="">Pilih produk</option>
                                {products.map((product) => (
                                    <option key={product.id} value={product.id}>
                                        {product.label}
                                    </option>
                                ))}
                            </select>
                            {error('product_id')}
                        </div>
                    )}
                    {form.scope === 'category' && (
                        <div className="lg:col-span-3">
                            <label htmlFor="category" className="field-label">
                                Kategori
                            </label>
                            <select
                                id="category"
                                required
                                value={form.category}
                                onChange={(event) => setForm({ ...form, category: event.target.value })}
                                className="field"
                            >
                                <option value="">Pilih kategori</option>
                                {categories.map((category) => (
                                    <option key={category} value={category}>
                                        {category}
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}
                    {form.scope === 'all' && <div className="hidden lg:col-span-3 lg:block" />}

                    <div>
                        <label htmlFor="starts_on" className="field-label">
                            Mulai tanggal (opsional)
                        </label>
                        <input
                            id="starts_on"
                            type="date"
                            value={form.starts_on}
                            onChange={(event) => setForm({ ...form, starts_on: event.target.value })}
                            className="field"
                        />
                    </div>
                    <div>
                        <label htmlFor="ends_on" className="field-label">
                            Sampai tanggal (opsional)
                        </label>
                        <input
                            id="ends_on"
                            type="date"
                            value={form.ends_on}
                            onChange={(event) => setForm({ ...form, ends_on: event.target.value })}
                            className="field"
                        />
                        {error('ends_on')}
                    </div>
                    <div>
                        <label htmlFor="start_time" className="field-label">
                            Jam mulai (happy hour)
                        </label>
                        <input
                            id="start_time"
                            type="time"
                            value={form.start_time}
                            onChange={(event) => setForm({ ...form, start_time: event.target.value })}
                            className="field"
                        />
                        {error('start_time')}
                    </div>
                    <div>
                        <label htmlFor="end_time" className="field-label">
                            Jam selesai
                        </label>
                        <input
                            id="end_time"
                            type="time"
                            value={form.end_time}
                            onChange={(event) => setForm({ ...form, end_time: event.target.value })}
                            className="field"
                        />
                    </div>
                </div>

                <div className="mt-3 flex flex-wrap items-center justify-between gap-2">
                    <label className="flex items-center gap-2 text-xs text-slate-700">
                        <input
                            type="checkbox"
                            checked={form.is_active}
                            onChange={(event) => setForm({ ...form, is_active: event.target.checked })}
                            className="size-4 rounded border-slate-300 text-cyan-600"
                        />
                        Aktif
                    </label>
                    <div className="flex gap-2">
                        {editing !== null && (
                            <button
                                type="button"
                                onClick={reset}
                                className="h-9 rounded-lg border border-slate-200 px-3 text-xs font-medium text-slate-600 hover:bg-slate-50"
                            >
                                Batal
                            </button>
                        )}
                        <button
                            type="submit"
                            disabled={processing}
                            className="h-9 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-60"
                        >
                            {editing === null ? 'Tambah promo' : 'Simpan perubahan'}
                        </button>
                    </div>
                </div>
            </form>

            <div className="mt-2.5 overflow-hidden card">
                <div className="overflow-x-auto">
                    <table className="stack-table w-full text-left text-xs">
                        <thead className="border-b border-slate-100 bg-slate-50/50">
                            <tr>
                                <th className="th">Nama</th>
                                <th className="th">Promo</th>
                                <th className="th">Untuk</th>
                                <th className="th">Waktu</th>
                                <th className="th text-center">Status</th>
                                <th className="th text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 text-slate-600">
                            {promotions.map((promotion) => (
                                <tr key={promotion.id}>
                                    <td className="stack-title px-3 py-2 font-medium text-slate-800">
                                        {promotion.name}
                                    </td>
                                    <td data-label="Promo" className="px-3 py-2">
                                        {promotion.label}
                                    </td>
                                    <td data-label="Untuk" className="px-3 py-2">
                                        {target(promotion)}
                                    </td>
                                    <td data-label="Waktu" className="px-3 py-2">
                                        {when(promotion)}
                                    </td>
                                    <td data-label="Status" className="px-3 py-2 text-center">
                                        <span
                                            className={`rounded-full px-2 py-0.5 text-[10px] font-semibold ${
                                                promotion.is_active
                                                    ? 'bg-emerald-50 text-emerald-700'
                                                    : 'bg-slate-100 text-slate-500'
                                            }`}
                                        >
                                            {promotion.is_active ? 'Aktif' : 'Nonaktif'}
                                        </span>
                                    </td>
                                    <td className="stack-actions px-3 py-2 text-right whitespace-nowrap">
                                        <button
                                            type="button"
                                            onClick={() => edit(promotion)}
                                            className="mr-1 rounded-md px-2 py-1 text-cyan-700 hover:bg-cyan-50"
                                        >
                                            Ubah
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => remove(promotion)}
                                            className="rounded-md px-2 py-1 text-rose-600 hover:bg-rose-50"
                                        >
                                            Hapus
                                        </button>
                                    </td>
                                </tr>
                            ))}
                            {promotions.length === 0 && (
                                <tr>
                                    <td colSpan={6} className="px-4 py-8 text-center text-xs text-slate-400">
                                        Belum ada promo.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </AppLayout>
    );
}
