import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

import MoneyInput from '../../components/MoneyInput';
import Icon from '../../components/Icon';
import ProductForm, { type BranchPrice, type ProductValues } from '../../components/ProductForm';
import AppLayout from '../../layouts/AppLayout';
import { number, parseNumber, rupiah } from '../../lib/format';

export default function Edit({
    product,
    categoryOptions,
    branchPrices,
    units,
    recipe,
    ingredients,
}: {
    product: ProductValues;
    categoryOptions: string[];
    branchPrices: BranchPrice[];
    units: Unit[];
    recipe: RecipeRow[];
    ingredients: IngredientOption[];
}) {
    return (
        <AppLayout title="Edit Produk">
            <Head title={`Edit ${product.name}`} />

            <div className="mb-3">
                <h2 className="page-title">
                    <span className="page-icon">
                        <Icon name="pencil" className="size-4" />
                    </span>
                    Edit Produk
                </h2>
                <p className="page-subtitle">
                    {product.name} · <span className="font-mono">{product.sku}</span>
                </p>
            </div>

            <ProductForm
                product={product}
                categoryOptions={categoryOptions}
                branchPrices={branchPrices}
                action={`/products/${product.id}`}
                method="put"
            />

            {!product.is_ingredient && <Recipe productId={product.id} recipe={recipe} ingredients={ingredients} />}
            <Units productId={product.id} units={units} />
        </AppLayout>
    );
}

type Unit = { id: number; name: string; qty: number; price: number; barcode: string | null };

function Units({ productId, units }: { productId: number; units: Unit[] }) {
    const blank = { name: '', qty: '', price: '', barcode: '' };
    const [form, setForm] = useState(blank);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    function add(event: React.FormEvent) {
        event.preventDefault();
        setProcessing(true);
        router.post(
            `/products/${productId}/units`,
            {
                name: form.name,
                qty: parseNumber(form.qty),
                price: parseNumber(form.price),
                barcode: form.barcode || null,
            },
            {
                preserveScroll: true,
                onError: (bag: Record<string, string>) => setErrors(bag),
                onSuccess: () => {
                    setForm(blank);
                    setErrors({});
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    function remove(unit: Unit) {
        if (window.confirm(`Hapus satuan ${unit.name}?`)) {
            router.delete(`/products/${productId}/units/${unit.id}`, { preserveScroll: true });
        }
    }

    return (
        <div className="mt-3 card p-3">
            <h3 className="text-[13px] font-semibold text-slate-800">Satuan lain</h3>
            <p className="mt-0.5 text-[11px] text-slate-500">
                Jual dalam pak atau dus dengan harga sendiri. Stok tetap dihitung dalam satuan dasar.
            </p>

            {units.length > 0 && (
                <ul className="mt-2 divide-y divide-slate-100 text-xs">
                    {units.map((unit) => (
                        <li key={unit.id} className="flex items-center justify-between gap-2 py-1.5">
                            <span className="text-slate-700">
                                <span className="font-medium">{unit.name}</span> = {number(unit.qty)} satuan ·{' '}
                                {rupiah(unit.price)}
                                {unit.barcode && <span className="ml-1 font-mono text-slate-400">{unit.barcode}</span>}
                            </span>
                            <button
                                type="button"
                                onClick={() => remove(unit)}
                                className="rounded-md px-2 py-1 text-rose-600 hover:bg-rose-50"
                            >
                                Hapus
                            </button>
                        </li>
                    ))}
                </ul>
            )}

            <form onSubmit={add} className="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-5">
                <input
                    aria-label="Nama satuan"
                    placeholder="Dus"
                    value={form.name}
                    onChange={(event) => setForm({ ...form, name: event.target.value })}
                    className="field"
                />
                <input
                    aria-label="Isi"
                    placeholder="Isi, mis. 24"
                    inputMode="numeric"
                    value={form.qty}
                    onChange={(event) => setForm({ ...form, qty: event.target.value })}
                    className="field"
                />
                <MoneyInput
                    aria-label="Harga"
                    placeholder="Harga"
                    value={form.price}
                    onChange={(digits) => setForm({ ...form, price: digits })}
                    className="field"
                />
                <input
                    aria-label="Barcode"
                    placeholder="Barcode (opsional)"
                    value={form.barcode}
                    onChange={(event) => setForm({ ...form, barcode: event.target.value })}
                    className="field"
                />
                <button
                    type="submit"
                    disabled={processing}
                    className="h-9 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-60"
                >
                    Tambah satuan
                </button>
            </form>
            {Object.values(errors).map((message) => (
                <p key={message} className="field-error">
                    {message}
                </p>
            ))}
        </div>
    );
}

type RecipeRow = { id: number; ingredient: string; unit_name: string | null; qty: number; cost: number };
type IngredientOption = { id: number; name: string; unit_name: string | null };

function Recipe({
    productId,
    recipe,
    ingredients,
}: {
    productId: number;
    recipe: RecipeRow[];
    ingredients: IngredientOption[];
}) {
    const blank = { ingredient_id: '', qty: '' };
    const [form, setForm] = useState(blank);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const chosen = ingredients.find((option) => String(option.id) === form.ingredient_id);
    const cost = recipe.reduce((sum, row) => sum + row.cost, 0);

    function add(event: React.FormEvent) {
        event.preventDefault();
        setProcessing(true);
        router.post(
            `/products/${productId}/recipe-items`,
            { ingredient_id: Number(form.ingredient_id), qty: parseNumber(form.qty) },
            {
                preserveScroll: true,
                onError: (bag: Record<string, string>) => setErrors(bag),
                onSuccess: () => {
                    setForm(blank);
                    setErrors({});
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    function remove(row: RecipeRow) {
        if (window.confirm(`Hapus ${row.ingredient} dari resep?`)) {
            router.delete(`/products/${productId}/recipe-items/${row.id}`, { preserveScroll: true });
        }
    }

    return (
        <div className="mt-3 card p-3">
            <h3 className="text-[13px] font-semibold text-slate-800">Resep</h3>
            <p className="mt-0.5 text-[11px] text-slate-500">
                Isi bahan untuk satu porsi. Setiap penjualan mengurangi stok bahan, dan harga modal dihitung dari resep.
                Tanpa resep, stok produk ini sendiri yang dipakai.
            </p>

            {recipe.length > 0 && (
                <ul className="mt-2 divide-y divide-slate-100 text-xs">
                    {recipe.map((row) => (
                        <li key={row.id} className="flex items-center justify-between gap-2 py-1.5">
                            <span className="text-slate-700">
                                <span className="font-medium">{row.ingredient}</span> {number(row.qty)}{' '}
                                {row.unit_name ?? 'satuan'} · modal {rupiah(row.cost)}
                            </span>
                            <button
                                type="button"
                                onClick={() => remove(row)}
                                className="rounded-md px-2 py-1 text-rose-600 hover:bg-rose-50"
                            >
                                Hapus
                            </button>
                        </li>
                    ))}
                    <li className="flex justify-between py-1.5 font-semibold text-slate-800">
                        <span>Modal per porsi</span>
                        <span className="tabular-nums">{rupiah(cost)}</span>
                    </li>
                </ul>
            )}

            {ingredients.length === 0 ? (
                <p className="mt-2 text-[11px] text-slate-400">
                    Belum ada bahan baku. Tambah produk baru dan centang “Bahan baku”, mis. Kopi bubuk dalam gram.
                </p>
            ) : (
                <form onSubmit={add} className="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                    <select
                        aria-label="Bahan"
                        value={form.ingredient_id}
                        onChange={(event) => setForm({ ...form, ingredient_id: event.target.value })}
                        className="field sm:col-span-2"
                        required
                    >
                        <option value="">Pilih bahan</option>
                        {ingredients.map((option) => (
                            <option key={option.id} value={option.id}>
                                {option.name}
                            </option>
                        ))}
                    </select>
                    <input
                        aria-label="Jumlah per porsi"
                        placeholder={`Jumlah${chosen?.unit_name ? ` (${chosen.unit_name})` : ''}`}
                        inputMode="numeric"
                        value={form.qty}
                        onChange={(event) => setForm({ ...form, qty: event.target.value })}
                        className="field"
                        required
                    />
                    <button
                        type="submit"
                        disabled={processing}
                        className="h-9 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-60"
                    >
                        Tambah bahan
                    </button>
                </form>
            )}
            {Object.values(errors).map((message) => (
                <p key={message} className="field-error">
                    {message}
                </p>
            ))}
        </div>
    );
}
