import { Head, router, useForm } from '@inertiajs/react';

import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';

type CategoryRow = {
    id: number;
    name: string;
    is_active: boolean;
    products_count: number;
};

function CategoryEditRow({ category }: { category: CategoryRow }) {
    const { data, setData, put, processing, errors } = useForm({
        name: category.name,
        is_active: category.is_active,
    });

    function submit(event: React.FormEvent) {
        event.preventDefault();
        put(`/categories/${category.id}`, { preserveScroll: true });
    }

    function destroy() {
        if (window.confirm(`Hapus kategori ${category.name}?`)) {
            router.delete(`/categories/${category.id}`, { preserveScroll: true });
        }
    }

    return (
        <tr className="transition hover:bg-slate-50/70">
            <td className="px-3 py-2">
                <form id={`category-update-${category.id}`} onSubmit={submit}>
                    <input
                        type="text"
                        value={data.name}
                        onChange={(event) => setData('name', event.target.value)}
                        required
                        maxLength={64}
                        aria-label="Nama kategori"
                        className="h-8 w-full max-w-xs rounded-lg border border-slate-200 bg-white px-2 text-xs font-semibold text-slate-800 outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15"
                    />
                    {errors.name && <p className="mt-1 text-[11px] text-rose-600">{errors.name}</p>}
                </form>
            </td>
            <td className="px-3 py-2 text-center tabular-nums">
                {category.products_count > 0 ? (
                    <a
                        href={`/products?category=${encodeURIComponent(category.name)}`}
                        className="font-medium text-cyan-600 hover:text-cyan-700"
                    >
                        {category.products_count}
                    </a>
                ) : (
                    <span className="text-slate-400">0</span>
                )}
            </td>
            <td className="px-3 py-2">
                <label className="flex items-center gap-1.5 text-[11px] text-slate-500">
                    <input
                        type="checkbox"
                        checked={data.is_active}
                        onChange={(event) => setData('is_active', event.target.checked)}
                        className="h-3 w-3 rounded border-slate-300 accent-cyan-600"
                    />
                    Aktif
                </label>
            </td>
            <td className="px-3 py-2 text-right whitespace-nowrap">
                <button
                    type="submit"
                    form={`category-update-${category.id}`}
                    disabled={processing}
                    className="inline-flex h-7 items-center gap-1 rounded-md border border-slate-200 bg-white px-2 text-[11px] font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700 disabled:opacity-50"
                >
                    <Icon name="check" className="h-3 w-3" /> Simpan
                </button>
                <button
                    type="button"
                    onClick={destroy}
                    className="ml-1 inline-flex h-7 items-center gap-1 rounded-md border border-rose-200 bg-rose-50 px-2 text-[11px] font-semibold text-rose-600 transition hover:bg-rose-100"
                >
                    <Icon name="trash" className="h-3 w-3" /> Hapus
                </button>
            </td>
        </tr>
    );
}

export default function Index({
    categories,
    uncategorizedCount,
}: {
    categories: CategoryRow[];
    uncategorizedCount: number;
}) {
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        is_active: true,
    });

    function submit(event: React.FormEvent) {
        event.preventDefault();
        post('/categories', { preserveScroll: true, onSuccess: () => reset('name') });
    }

    return (
        <AppLayout title="Kategori">
            <Head title="Kategori" />

            <div className="flex flex-wrap items-center justify-between gap-2.5">
                <div>
                    <h2 className="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900">
                        <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                            <Icon name="tag" className="h-4 w-4" />
                        </span>
                        Kategori Produk
                    </h2>
                    <p className="mt-0.5 text-xs text-slate-500">
                        Master kategori untuk produk. Kategori aktif muncul sebagai pilihan di form produk.
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-1.5 text-[11px] font-medium text-slate-500">
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1">
                        <span className="h-1.5 w-1.5 rounded-full bg-cyan-500" />
                        {categories.length} kategori
                    </span>
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-2 py-1 text-amber-700">
                        <span className="h-1.5 w-1.5 rounded-full bg-amber-500" />
                        {uncategorizedCount} produk tanpa kategori
                    </span>
                </div>
            </div>

            <div className="mt-3 overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div className="flex items-center gap-1.5 border-b border-slate-100 px-3.5 py-2.5">
                    <Icon name="plus" className="h-4 w-4 shrink-0 text-slate-400" />
                    <h3 className="text-xs font-semibold text-slate-700">Tambah Kategori</h3>
                </div>
                <form
                    onSubmit={submit}
                    className="grid gap-2.5 p-3.5 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:items-end"
                >
                    <div>
                        <label htmlFor="name" className="mb-1 block text-[11px] font-medium text-slate-600">
                            Nama kategori <span className="text-rose-500">*</span>
                        </label>
                        <input
                            id="name"
                            type="text"
                            required
                            maxLength={64}
                            placeholder="mis. Minuman"
                            value={data.name}
                            onChange={(event) => setData('name', event.target.value)}
                            className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-slate-800 outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15"
                        />
                        {errors.name && <p className="mt-1 text-[11px] text-rose-600">{errors.name}</p>}
                    </div>
                    <label className="flex h-9 items-center gap-2 text-xs text-slate-600">
                        <input
                            type="checkbox"
                            checked={data.is_active}
                            onChange={(event) => setData('is_active', event.target.checked)}
                            className="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600"
                        />
                        Aktif
                    </label>
                    <button
                        type="submit"
                        disabled={processing}
                        className="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-50"
                    >
                        <Icon name="check" className="h-3.5 w-3.5" /> Tambah
                    </button>
                </form>
            </div>

            <div className="mt-2.5 overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-xs">
                        <thead className="border-b border-slate-100 bg-slate-50/50">
                            <tr>
                                <th className="px-3 py-2 text-[11px] font-semibold text-slate-500">Kategori</th>
                                <th className="px-3 py-2 text-center text-[11px] font-semibold text-slate-500">
                                    Produk
                                </th>
                                <th className="px-3 py-2 text-[11px] font-semibold text-slate-500">Status</th>
                                <th className="px-3 py-2 text-right text-[11px] font-semibold text-slate-500">Aksi</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 text-slate-600">
                            {categories.map((category) => (
                                <CategoryEditRow key={category.id} category={category} />
                            ))}
                            {categories.length === 0 && (
                                <tr>
                                    <td colSpan={4} className="px-4 py-10 text-center text-xs text-slate-400">
                                        Belum ada kategori. Tambahkan kategori di atas agar bisa dipilih di form produk.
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
