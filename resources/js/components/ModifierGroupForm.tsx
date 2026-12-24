import { Link, useForm } from '@inertiajs/react';

import Icon from './Icon';

export type ProductOption = { id: number; name: string; category: string | null; is_active: boolean };
export type GroupOption = { id?: number; name: string; price: number; is_active: boolean };
export type GroupValues = {
    id?: number;
    name: string;
    is_multiple: boolean;
    is_required: boolean;
    is_active: boolean;
    options: GroupOption[];
};

type Props = {
    group?: GroupValues;
    products: ProductOption[];
    selectedProductIds: number[];
    action: string;
    method: 'post' | 'put';
};

export default function ModifierGroupForm({ group, products, selectedProductIds, action, method }: Props) {
    const { data, setData, post, put, processing, errors } = useForm({
        name: group?.name ?? '',
        is_multiple: group?.is_multiple ?? false,
        is_required: group?.is_required ?? false,
        is_active: group?.is_active ?? true,
        product_ids: selectedProductIds,
        options: group?.options.map((option) => ({ ...option })) ?? [{ name: '', price: 0, is_active: true }],
    });

    function setOption(index: number, patch: Partial<GroupOption>) {
        setData(
            'options',
            data.options.map((option, position) => (position === index ? { ...option, ...patch } : option)),
        );
    }

    function addOption() {
        setData('options', [...data.options, { name: '', price: 0, is_active: true }]);
    }

    function removeOption(index: number) {
        setData(
            'options',
            data.options.filter((_, position) => position !== index),
        );
    }

    function toggleProduct(id: number) {
        setData(
            'product_ids',
            data.product_ids.includes(id)
                ? data.product_ids.filter((value) => value !== id)
                : [...data.product_ids, id],
        );
    }

    function submit(event: React.FormEvent) {
        event.preventDefault();

        if (method === 'put') {
            put(action);
        } else {
            post(action);
        }
    }

    const inputClass =
        'h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-slate-800 outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15';

    return (
        <form onSubmit={submit} className="grid gap-3 lg:grid-cols-[minmax(0,1fr)_300px]">
            <div className="space-y-3">
                <div className="rounded-xl border border-slate-200 bg-white p-4">
                    <label className="mb-1 block text-[11px] font-medium text-slate-600">
                        Nama grup <span className="text-rose-500">*</span>
                    </label>
                    <input
                        type="text"
                        required
                        maxLength={64}
                        placeholder="mis. Ukuran"
                        value={data.name}
                        onChange={(event) => setData('name', event.target.value)}
                        className={inputClass}
                    />
                    {errors.name && <p className="mt-1 text-[11px] text-rose-600">{errors.name}</p>}

                    <div className="mt-3 flex flex-wrap gap-4 text-xs text-slate-600">
                        <label className="flex items-center gap-2">
                            <input
                                type="checkbox"
                                checked={data.is_multiple}
                                onChange={(event) => setData('is_multiple', event.target.checked)}
                                className="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600"
                            />
                            Boleh pilih beberapa
                        </label>
                        <label className="flex items-center gap-2">
                            <input
                                type="checkbox"
                                checked={data.is_required}
                                onChange={(event) => setData('is_required', event.target.checked)}
                                className="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600"
                            />
                            Wajib dipilih
                        </label>
                        <label className="flex items-center gap-2">
                            <input
                                type="checkbox"
                                checked={data.is_active}
                                onChange={(event) => setData('is_active', event.target.checked)}
                                className="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600"
                            />
                            Aktif
                        </label>
                    </div>
                </div>

                <div className="rounded-xl border border-slate-200 bg-white">
                    <div className="flex items-center justify-between border-b border-slate-100 px-4 py-2.5">
                        <h3 className="text-xs font-semibold text-slate-700">Opsi</h3>
                        <button
                            type="button"
                            onClick={addOption}
                            className="inline-flex items-center gap-1 rounded-md border border-slate-200 bg-white px-2 py-1 text-[11px] font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                        >
                            <Icon name="plus" className="h-3 w-3" /> Tambah opsi
                        </button>
                    </div>

                    <div className="space-y-2 p-3">
                        {data.options.map((option, index) => (
                            <div
                                key={index}
                                className="flex flex-wrap items-center gap-2 rounded-lg border border-slate-100 bg-slate-50/70 p-2"
                            >
                                <input
                                    type="text"
                                    required
                                    maxLength={64}
                                    placeholder="Nama opsi"
                                    value={option.name}
                                    onChange={(event) => setOption(index, { name: event.target.value })}
                                    className={`${inputClass} h-8 min-w-[140px] flex-1`}
                                />
                                <div className="flex items-center gap-1">
                                    <span className="text-[10px] font-medium text-slate-400">+Rp</span>
                                    <input
                                        type="number"
                                        min={0}
                                        value={option.price}
                                        onChange={(event) =>
                                            setOption(index, { price: Number(event.target.value || 0) })
                                        }
                                        className={`${inputClass} h-8 w-28 text-right`}
                                    />
                                </div>
                                <label className="flex items-center gap-1.5 text-[11px] text-slate-500">
                                    <input
                                        type="checkbox"
                                        checked={option.is_active}
                                        onChange={(event) => setOption(index, { is_active: event.target.checked })}
                                        className="h-3 w-3 rounded border-slate-300 accent-cyan-600"
                                    />
                                    Aktif
                                </label>
                                <button
                                    type="button"
                                    onClick={() => removeOption(index)}
                                    disabled={data.options.length <= 1}
                                    title="Hapus opsi"
                                    className="flex h-7 w-7 items-center justify-center rounded-md text-slate-400 transition hover:bg-white hover:text-rose-600 disabled:opacity-30"
                                >
                                    <Icon name="trash" className="h-3.5 w-3.5" />
                                </button>
                            </div>
                        ))}
                        {errors.options && <p className="text-[11px] text-rose-600">{errors.options}</p>}
                    </div>
                </div>

                <div className="flex items-center gap-2">
                    <button
                        type="submit"
                        disabled={processing}
                        className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-4 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-50"
                    >
                        <Icon name="check" className="h-3.5 w-3.5" />
                        {processing ? 'Menyimpan...' : 'Simpan Grup'}
                    </button>
                    <Link
                        href="/modifier-groups"
                        className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                    >
                        Batal
                    </Link>
                </div>
            </div>

            <div className="rounded-xl border border-slate-200 bg-white">
                <div className="border-b border-slate-100 px-3.5 py-2.5">
                    <h3 className="text-xs font-semibold text-slate-700">Produk yang memakai grup ini</h3>
                    <p className="mt-0.5 text-[10px] text-slate-400">{data.product_ids.length} produk dipilih</p>
                </div>
                <div className="max-h-96 space-y-1 overflow-y-auto p-2">
                    {products.map((product) => (
                        <label
                            key={product.id}
                            className="flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-xs text-slate-700 hover:bg-slate-50"
                        >
                            <input
                                type="checkbox"
                                checked={data.product_ids.includes(product.id)}
                                onChange={() => toggleProduct(product.id)}
                                className="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600"
                            />
                            <span className="min-w-0 flex-1 truncate">{product.name}</span>
                            {!product.is_active && <span className="text-[10px] text-slate-400">nonaktif</span>}
                        </label>
                    ))}
                    {errors.product_ids && <p className="px-2 text-[11px] text-rose-600">{errors.product_ids}</p>}
                </div>
            </div>
        </form>
    );
}
