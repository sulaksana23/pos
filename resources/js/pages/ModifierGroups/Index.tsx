import { Head, Link, router } from '@inertiajs/react';

import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';
import { rupiah } from '../../lib/format';

type GroupRow = {
    id: number;
    name: string;
    is_multiple: boolean;
    is_required: boolean;
    is_active: boolean;
    rule_label: string;
    products_count: number;
    options: { id: number; name: string; price: number; is_active: boolean; sort_order: number }[];
};

export default function Index({ groups }: { groups: GroupRow[] }) {
    function remove(group: GroupRow) {
        if (window.confirm(`Hapus grup ${group.name}?`)) {
            router.delete(`/modifier-groups/${group.id}`, { preserveScroll: true });
        }
    }

    return (
        <AppLayout title="Varian & Tambahan">
            <Head title="Varian & Tambahan" />

            <div className="flex flex-wrap items-center justify-between gap-2.5">
                <div>
                    <h2 className="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900">
                        <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                            <Icon name="tag" className="h-4 w-4" />
                        </span>
                        Varian & Tambahan
                    </h2>
                    <p className="mt-0.5 text-xs text-slate-500">
                        Grup pilihan seperti ukuran, level gula, atau topping untuk produk.
                    </p>
                </div>

                <Link
                    href="/modifier-groups/create"
                    className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white transition hover:bg-cyan-700"
                >
                    <Icon name="plus" className="h-3.5 w-3.5" /> Tambah Grup
                </Link>
            </div>

            <div className="mt-3 grid gap-2.5 md:grid-cols-2">
                {groups.map((group) => (
                    <div key={group.id} className="rounded-xl border border-slate-200 bg-white p-3.5">
                        <div className="flex items-start justify-between gap-2">
                            <div>
                                <p className="flex items-center gap-2 text-xs font-semibold text-slate-800">
                                    {group.name}
                                    {!group.is_active && (
                                        <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-500">
                                            Nonaktif
                                        </span>
                                    )}
                                </p>
                                <p className="mt-0.5 text-[11px] text-slate-500">
                                    {group.rule_label} · dipakai {group.products_count} produk
                                </p>
                            </div>
                            <div className="flex items-center gap-1">
                                <Link
                                    href={`/modifier-groups/${group.id}/edit`}
                                    className="inline-flex h-7 items-center gap-1 rounded-md border border-slate-200 bg-white px-2 text-[11px] font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                                >
                                    <Icon name="pencil" className="h-3 w-3" /> Edit
                                </Link>
                                <button
                                    type="button"
                                    onClick={() => remove(group)}
                                    className="inline-flex h-7 items-center gap-1 rounded-md border border-rose-200 bg-rose-50 px-2 text-[11px] font-semibold text-rose-600 transition hover:bg-rose-100"
                                >
                                    <Icon name="trash" className="h-3 w-3" /> Hapus
                                </button>
                            </div>
                        </div>

                        <div className="mt-2.5 flex flex-wrap gap-1.5">
                            {group.options.map((option) => (
                                <span
                                    key={option.id}
                                    className={`rounded-full border px-2 py-0.5 text-[10px] font-medium ${
                                        option.is_active
                                            ? 'border-slate-200 bg-slate-50 text-slate-600'
                                            : 'border-slate-100 bg-white text-slate-300 line-through'
                                    }`}
                                >
                                    {option.name}
                                    {option.price > 0 && ` +${rupiah(option.price)}`}
                                </span>
                            ))}
                        </div>
                    </div>
                ))}
                {groups.length === 0 && (
                    <div className="rounded-xl border border-dashed border-slate-300 bg-white/60 p-10 text-center text-xs text-slate-400 md:col-span-2">
                        Belum ada grup varian/tambahan. Klik "Tambah Grup" untuk membuat.
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
