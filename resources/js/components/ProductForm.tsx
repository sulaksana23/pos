import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';

import { shrinkPhoto } from '../lib/photo';
import Icon from './Icon';

export type ProductValues = {
    id: number;
    sku: string;
    name: string;
    category: string | null;
    image: string | null;
    barcode: string | null;
    price: number;
    wholesale_min_qty: number | null;
    wholesale_price: number | null;
    cost: number;
    stock: number;
    stock_alert: number;
    is_active: boolean;
    is_ingredient: boolean;
    unit_name: string | null;
};

export type BranchPrice = { id: number; name: string; price: number | null };

type Props = {
    branchPrices?: BranchPrice[];
    product?: ProductValues;
    categoryOptions: string[];
    action: string;
    method: 'post' | 'put';
};

export default function ProductForm({ product, categoryOptions, branchPrices = [], action, method }: Props) {
    const { data, setData, post, put, processing, errors, transform } = useForm({
        sku: product?.sku ?? '',
        name: product?.name ?? '',
        category: product?.category ?? '',
        image: product?.image ?? '',
        photo: null as string | null,
        barcode: product?.barcode ?? '',
        price: product?.price ?? 0,
        wholesale_min_qty: product?.wholesale_min_qty?.toString() ?? '',
        wholesale_price: product?.wholesale_price?.toString() ?? '',
        cost: product?.cost ?? 0,
        stock: product?.stock ?? 0,
        stock_alert: product?.stock_alert ?? 5,
        is_active: product?.is_active ?? true,
        is_ingredient: product?.is_ingredient ?? false,
        unit_name: product?.unit_name ?? '',
        branch_prices: Object.fromEntries(
            branchPrices.map((branch) => [branch.id, branch.price?.toString() ?? '']),
        ) as Record<string, string>,
    });

    transform((values) => ({
        ...values,
        category: values.category === '' ? null : values.category,
        barcode: values.barcode.trim() === '' ? null : values.barcode.trim(),
        wholesale_min_qty: values.wholesale_min_qty === '' ? null : Number(values.wholesale_min_qty),
        wholesale_price: values.wholesale_price === '' ? null : Number(values.wholesale_price),
        image: values.image.trim() === '' ? null : values.image.trim(),
        unit_name: values.unit_name.trim() === '' ? null : values.unit_name.trim(),
        branch_prices: Object.fromEntries(
            Object.entries(values.branch_prices).map(([id, price]) => [id, price === '' ? null : Number(price)]),
        ),
    }));

    const [photoError, setPhotoError] = useState('');
    const picture = data.photo ?? data.image.trim();

    async function pickPhoto(input: HTMLInputElement) {
        const file = input.files?.[0];
        input.value = '';
        if (!file) return;

        try {
            setData('photo', await shrinkPhoto(file));
            setPhotoError('');
        } catch {
            setPhotoError('File ini bukan gambar yang bisa dibaca.');
        }
    }

    function removePhoto() {
        setData((values) => ({ ...values, photo: null, image: '' }));
        setPhotoError('');
    }

    function submit(event: React.FormEvent) {
        event.preventDefault();

        if (method === 'put') {
            put(action, { preserveScroll: true });
        } else {
            post(action);
        }
    }

    return (
        <form onSubmit={submit} className="max-w-2xl overflow-hidden card">
            <div className="grid gap-3 p-4 sm:grid-cols-2">
                <div>
                    <label htmlFor="sku" className="field-label">
                        SKU <span className="text-rose-500">*</span>
                    </label>
                    <input
                        id="sku"
                        type="text"
                        required
                        maxLength={32}
                        value={data.sku}
                        onChange={(event) => setData('sku', event.target.value)}
                        className="field"
                    />
                    {errors.sku && <p className="field-error">{errors.sku}</p>}
                </div>

                <div>
                    <label htmlFor="name" className="field-label">
                        Nama produk <span className="text-rose-500">*</span>
                    </label>
                    <input
                        id="name"
                        type="text"
                        required
                        maxLength={255}
                        value={data.name}
                        onChange={(event) => setData('name', event.target.value)}
                        className="field"
                    />
                    {errors.name && <p className="field-error">{errors.name}</p>}
                </div>

                <div className="sm:col-span-2">
                    <label htmlFor="barcode" className="field-label">
                        Barcode
                    </label>
                    <input
                        id="barcode"
                        type="text"
                        maxLength={64}
                        value={data.barcode}
                        placeholder="Klik di sini lalu pindai kemasannya"
                        onChange={(event) => setData('barcode', event.target.value)}
                        onKeyDown={(event) => {
                            // A scanner ends with Enter, which would submit the form half filled in.
                            if (event.key === 'Enter') event.preventDefault();
                        }}
                        className="field"
                    />
                    {errors.barcode && <p className="field-error">{errors.barcode}</p>}
                </div>

                <div className="sm:col-span-2">
                    <label htmlFor="category" className="field-label">
                        Kategori
                    </label>
                    <select
                        id="category"
                        value={data.category}
                        onChange={(event) => setData('category', event.target.value)}
                        className="field"
                    >
                        <option value="">— Tanpa kategori —</option>
                        {categoryOptions.map((category) => (
                            <option key={category} value={category}>
                                {category}
                            </option>
                        ))}
                    </select>
                    {errors.category && <p className="field-error">{errors.category}</p>}
                </div>

                <div className="sm:col-span-2">
                    <label htmlFor="photo" className="field-label">
                        Foto produk
                    </label>
                    <div className="flex items-center gap-3">
                        <span className="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-slate-50 text-slate-400">
                            {picture !== '' ? (
                                <img src={picture} alt="Foto produk" className="size-full object-cover" />
                            ) : (
                                <Icon name="box" className="size-5" />
                            )}
                        </span>
                        <div className="min-w-0 flex-1 text-xs">
                            <input
                                id="photo"
                                type="file"
                                accept="image/*"
                                onChange={(event) => void pickPhoto(event.target)}
                                className="block w-full text-slate-600 file:mr-2 file:h-8 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:font-semibold file:text-slate-700 hover:file:bg-slate-200"
                            />
                            <p className="mt-1 text-[11px] text-slate-500">
                                Dipotong persegi dan dikecilkan otomatis. Tampil di kasir dan menu QR.
                            </p>
                            {picture !== '' && (
                                <button
                                    type="button"
                                    onClick={removePhoto}
                                    className="mt-1 text-[11px] font-semibold text-rose-600 hover:underline"
                                >
                                    Hapus foto
                                </button>
                            )}
                        </div>
                    </div>
                    {(photoError || errors.photo) && <p className="field-error">{photoError || errors.photo}</p>}
                    <label htmlFor="image" className="mt-2 field-label">
                        Atau alamat gambar
                    </label>
                    <input
                        id="image"
                        type="text"
                        maxLength={255}
                        value={data.image}
                        placeholder="/images/products/kopi-susu.svg atau https://..."
                        onChange={(event) =>
                            setData((values) => ({ ...values, photo: null, image: event.target.value }))
                        }
                        className="field"
                    />
                    {errors.image && <p className="field-error">{errors.image}</p>}
                </div>

                <div>
                    <label htmlFor="price" className="field-label">
                        Harga jual (Rp) <span className="text-rose-500">*</span>
                    </label>
                    <input
                        id="price"
                        type="number"
                        min={0}
                        required
                        value={data.price}
                        onChange={(event) => setData('price', Number(event.target.value || 0))}
                        className="field"
                    />
                    {errors.price && <p className="field-error">{errors.price}</p>}
                </div>

                <div>
                    <label htmlFor="cost" className="field-label">
                        Harga modal (Rp)
                    </label>
                    <input
                        id="cost"
                        type="number"
                        min={0}
                        value={data.cost}
                        onChange={(event) => setData('cost', Number(event.target.value || 0))}
                        className="field"
                    />
                    {errors.cost && <p className="field-error">{errors.cost}</p>}
                </div>

                <div>
                    <label htmlFor="wholesale_min_qty" className="field-label">
                        Grosir mulai beli (jumlah)
                    </label>
                    <input
                        id="wholesale_min_qty"
                        type="number"
                        min={2}
                        max={999}
                        value={data.wholesale_min_qty}
                        placeholder="mis. 12"
                        onChange={(event) => setData('wholesale_min_qty', event.target.value)}
                        className="field"
                    />
                    {errors.wholesale_min_qty && <p className="field-error">{errors.wholesale_min_qty}</p>}
                </div>

                <div>
                    <label htmlFor="wholesale_price" className="field-label">
                        Harga grosir per barang (Rp)
                    </label>
                    <input
                        id="wholesale_price"
                        type="number"
                        min={0}
                        value={data.wholesale_price}
                        placeholder="Kosongkan bila tidak ada"
                        onChange={(event) => setData('wholesale_price', event.target.value)}
                        className="field"
                    />
                    {errors.wholesale_price && <p className="field-error">{errors.wholesale_price}</p>}
                </div>

                {branchPrices.length > 1 && (
                    <fieldset className="rounded-lg border border-slate-200 p-3 sm:col-span-2">
                        <legend className="px-1 text-[11px] font-medium text-slate-600">Harga per cabang</legend>
                        <p className="mb-2 text-[11px] text-slate-500">
                            Kosongkan bila sama dengan harga jual di atas. Harga grosir berlaku selama lebih murah dari
                            harga cabangnya.
                        </p>
                        <div className="grid gap-2 sm:grid-cols-2">
                            {branchPrices.map((branch) => (
                                <div key={branch.id}>
                                    <label htmlFor={`branch_price_${branch.id}`} className="field-label">
                                        {branch.name} (Rp)
                                    </label>
                                    <input
                                        id={`branch_price_${branch.id}`}
                                        type="number"
                                        min={0}
                                        value={data.branch_prices[branch.id]}
                                        placeholder={data.price.toString()}
                                        onChange={(event) =>
                                            setData('branch_prices', {
                                                ...data.branch_prices,
                                                [branch.id]: event.target.value,
                                            })
                                        }
                                        className="field"
                                    />
                                </div>
                            ))}
                        </div>
                        {errors.branch_prices && <p className="field-error">{errors.branch_prices}</p>}
                    </fieldset>
                )}

                <div>
                    <label htmlFor="stock" className="field-label">
                        Stok <span className="text-rose-500">*</span>
                    </label>
                    <input
                        id="stock"
                        type="number"
                        min={0}
                        required
                        value={data.stock}
                        onChange={(event) => setData('stock', Number(event.target.value || 0))}
                        className="field"
                    />
                    {errors.stock && <p className="field-error">{errors.stock}</p>}
                </div>

                <div>
                    <label htmlFor="stock_alert" className="field-label">
                        Batas stok menipis
                    </label>
                    <input
                        id="stock_alert"
                        type="number"
                        min={0}
                        value={data.stock_alert}
                        onChange={(event) => setData('stock_alert', Number(event.target.value || 0))}
                        className="field"
                    />
                    {errors.stock_alert && <p className="field-error">{errors.stock_alert}</p>}
                </div>

                <label className="flex items-center gap-2 text-xs text-slate-600 sm:col-span-2">
                    <input
                        type="checkbox"
                        checked={data.is_active}
                        onChange={(event) => setData('is_active', event.target.checked)}
                        className="size-3.5 rounded border-slate-300 accent-cyan-600"
                    />
                    Aktif (tampil di layar kasir)
                </label>

                <label className="flex items-center gap-2 text-xs text-slate-600 sm:col-span-2">
                    <input
                        type="checkbox"
                        checked={data.is_ingredient}
                        onChange={(event) => setData('is_ingredient', event.target.checked)}
                        className="size-3.5 rounded border-slate-300 accent-cyan-600"
                    />
                    Bahan baku (dipakai di resep, tidak dijual di kasir)
                </label>

                {data.is_ingredient && (
                    <div>
                        <label htmlFor="unit_name" className="field-label">
                            Satuan bahan
                        </label>
                        <input
                            id="unit_name"
                            maxLength={20}
                            placeholder="gram, ml, pcs"
                            value={data.unit_name}
                            onChange={(event) => setData('unit_name', event.target.value)}
                            className="field"
                        />
                        <p className="mt-1 text-[11px] text-slate-400">
                            Stok, harga modal, dan resep memakai satuan ini. Modal diisi per satuan, mis. per gram.
                        </p>
                        {errors.unit_name && <p className="field-error">{errors.unit_name}</p>}
                    </div>
                )}
            </div>

            <div className="flex items-center gap-2 border-t border-slate-100 px-4 py-3">
                <button
                    type="submit"
                    disabled={processing}
                    className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-4 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-50"
                >
                    <Icon name="check" className="size-3.5" />
                    {processing ? 'Menyimpan...' : 'Simpan Produk'}
                </button>
                <Link
                    href="/products"
                    className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                >
                    Batal
                </Link>
            </div>
        </form>
    );
}
