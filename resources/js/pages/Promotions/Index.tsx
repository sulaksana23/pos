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

    const inputClass =
        'h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-slate-800 outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15';
    const labelClass = 'mb-1 block text-[11px] font-medium text-slate-600';
    const error = (key: string) => errors[key] && <p className="mt-1 text-[11px] text-rose-600">{errors[key]}</p>;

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
                <h2 className="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900">
                    <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600">
                        <Icon name="tag" className="h-4 w-4" />
                    </span>
                    Promo Otomatis
                </h2>
                <p className="mt-0.5 text-xs text-slate-500">
                    Beli X gratis Y atau diskon persen, termasuk happy hour. Kasir tidak perlu memasukkan kode; potongan
                    terbaik dipasang sendiri di keranjang.
                </p>
            </div>

            <form onSubmit={submit} className="mt-3 rounded-xl border border-slate-200 bg-white p-3">
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="lg:col-span-2">
                        <label htmlFor="name" className={labelClass}>
                            Nama promo
                        </label>
                        <input
                            id="name"
                            value={form.name}
                            placeholder="Happy hour kopi"
                            onChange={(event) => setForm({ ...form, name: event.target.value })}
                            className={inputClass}
                        />
                        {error('name')}
                    </div>
                    <div>
                        <label htmlFor="kind" className={labelClass}>
                            Jenis
                        </label>
                        <select
                            id="kind"
                            value={form.kind}
                            onChange={(event) => setForm({ ...form, kind: event.target.value as Kind })}
                            className={inputClass}
                        >
                            <option value="free_items">Beli X gratis Y</option>
                            <option value="percent">Diskon %</option>
                        </select>
                    </div>
                    {form.kind === 'free_items' ? (
                        <div className="grid grid-cols-2 gap-2">
                            <div>
                                <label htmlFor="buy_qty" className={labelClass}>
                                    Beli
                                </label>
                                <input
                                    id="buy_qty"
                                    inputMode="numeric"
                                    value={form.buy_qty}
                                    onChange={(event) => setForm({ ...form, buy_qty: event.target.value })}
                                    className={inputClass}
                                />
                            </div>
                            <div>
                                <label htmlFor="free_qty" className={labelClass}>
                                    Gratis
                                </label>
                                <input
                                    id="free_qty"
                                    inputMode="numeric"
                                    value={form.free_qty}
                                    onChange={(event) => setForm({ ...form, free_qty: event.target.value })}
                                    className={inputClass}
                                />
                            </div>
                            <div className="col-span-2">
                                {error('buy_qty')}
                                {error('free_qty')}
                            </div>
                        </div>
                    ) : (
                        <div>
                            <label htmlFor="percent" className={labelClass}>
                                Diskon (%)
                            </label>
                            <input
                                id="percent"
                                inputMode="numeric"
                                value={form.percent}
                                onChange={(event) => setForm({ ...form, percent: event.target.value })}
                                className={inputClass}
                            />
                            {error('percent')}
                        </div>
                    )}

                    <div>
                        <label htmlFor="scope" className={labelClass}>
                            Berlaku untuk
                        </label>
                        <select
                            id="scope"
                            value={form.scope}
                            onChange={(event) => setForm({ ...form, scope: event.target.value as typeof form.scope })}
                            className={inputClass}
                        >
                            <option value="product">Satu produk</option>
                            <option value="category">Satu kategori</option>
                            <option value="all">Semua produk</option>
                        </select>
                    </div>
                    {form.scope === 'product' && (
                        <div className="lg:col-span-3">
                            <label htmlFor="product_id" className={labelClass}>
                                Produk
                            </label>
                            <select
                                id="product_id"
                                value={form.product_id}
                                onChange={(event) => setForm({ ...form, product_id: event.target.value })}
                                className={inputClass}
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
                            <label htmlFor="category" className={labelClass}>
                                Kategori
                            </label>
                            <select
                                id="category"
                                value={form.category}
                                onChange={(event) => setForm({ ...form, category: event.target.value })}
                                className={inputClass}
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
                        <label htmlFor="starts_on" className={labelClass}>
                            Mulai tanggal (opsional)
                        </label>
                        <input
                            id="starts_on"
                            type="date"
                            value={form.starts_on}
                            onChange={(event) => setForm({ ...form, starts_on: event.target.value })}
                            className={inputClass}
                        />
                    </div>
                    <div>
                        <label htmlFor="ends_on" className={labelClass}>
                            Sampai tanggal (opsional)
                        </label>
                        <input
                            id="ends_on"
                            type="date"
                            value={form.ends_on}
                            onChange={(event) => setForm({ ...form, ends_on: event.target.value })}
                            className={inputClass}
                        />
                        {error('ends_on')}
                    </div>
                    <div>
                        <label htmlFor="start_time" className={labelClass}>
                            Jam mulai (happy hour)
                        </label>
                        <input
                            id="start_time"
                            type="time"
                            value={form.start_time}
                            onChange={(event) => setForm({ ...form, start_time: event.target.value })}
                            className={inputClass}
                        />
                        {error('start_time')}
                    </div>
                    <div>
                        <label htmlFor="end_time" className={labelClass}>
                            Jam selesai
                        </label>
                        <input
                            id="end_time"
                            type="time"
                            value={form.end_time}
                            onChange={(event) => setForm({ ...form, end_time: event.target.value })}
                            className={inputClass}
                        />
                    </div>
                </div>

                <div className="mt-3 flex flex-wrap items-center justify-between gap-2">
                    <label className="flex items-center gap-2 text-xs text-slate-700">
                        <input
                            type="checkbox"
                            checked={form.is_active}
                            onChange={(event) => setForm({ ...form, is_active: event.target.checked })}
                            className="h-4 w-4 rounded border-slate-300 text-cyan-600"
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

            <div className="mt-2.5 overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-xs">
                        <thead className="border-b border-slate-100 bg-slate-50/50">
                            <tr>
                                <th className="px-3 py-2 text-[11px] font-semibold text-slate-500">Nama</th>
                                <th className="px-3 py-2 text-[11px] font-semibold text-slate-500">Promo</th>
                                <th className="px-3 py-2 text-[11px] font-semibold text-slate-500">Untuk</th>
                                <th className="px-3 py-2 text-[11px] font-semibold text-slate-500">Waktu</th>
                                <th className="px-3 py-2 text-center text-[11px] font-semibold text-slate-500">
                                    Status
                                </th>
                                <th className="px-3 py-2 text-right text-[11px] font-semibold text-slate-500">Aksi</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 text-slate-600">
                            {promotions.map((promotion) => (
                                <tr key={promotion.id}>
                                    <td className="px-3 py-2 font-medium text-slate-800">{promotion.name}</td>
                                    <td className="px-3 py-2">{promotion.label}</td>
                                    <td className="px-3 py-2">{target(promotion)}</td>
                                    <td className="px-3 py-2">{when(promotion)}</td>
                                    <td className="px-3 py-2 text-center">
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
                                    <td className="px-3 py-2 text-right whitespace-nowrap">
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
