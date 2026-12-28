import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';
import { rupiah } from '../../lib/format';

type SupplierRow = {
    id: number;
    name: string;
    phone: string | null;
    address: string | null;
    note: string | null;
    is_active: boolean;
    payment_terms: number;
    purchases_count: number;
    debt: number;
};

type FormState = {
    id: number | null;
    name: string;
    phone: string;
    address: string;
    note: string;
    is_active: boolean;
    payment_terms: number;
};

const emptyForm: FormState = {
    id: null,
    name: '',
    phone: '',
    address: '',
    note: '',
    is_active: true,
    payment_terms: 0,
};

export default function Index({ suppliers, totalDebt }: { suppliers: SupplierRow[]; totalDebt: number }) {
    const [form, setForm] = useState<FormState>(emptyForm);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    function submit(event: React.FormEvent) {
        event.preventDefault();
        setProcessing(true);

        const options = {
            preserveScroll: true,
            onError: (bag: Record<string, string>) => setErrors(bag),
            onSuccess: () => {
                setErrors({});
                setForm(emptyForm);
            },
            onFinish: () => setProcessing(false),
        };

        if (form.id) {
            router.put(`/suppliers/${form.id}`, { ...form }, options);
        } else {
            router.post('/suppliers', { ...form }, options);
        }
    }

    function edit(supplier: SupplierRow) {
        setErrors({});
        setForm({
            id: supplier.id,
            name: supplier.name,
            phone: supplier.phone ?? '',
            address: supplier.address ?? '',
            note: supplier.note ?? '',
            is_active: supplier.is_active,
            payment_terms: supplier.payment_terms,
        });
    }

    function remove(supplier: SupplierRow) {
        if (window.confirm(`Hapus supplier ${supplier.name}?`)) {
            router.delete(`/suppliers/${supplier.id}`, { preserveScroll: true });
        }
    }

    return (
        <AppLayout title="Supplier">
            <Head title="Supplier" />

            <div className="flex flex-wrap items-center justify-between gap-2.5">
                <div>
                    <h2 className="page-title max-md:hidden">
                        <span className="page-icon">
                            <Icon name="inbox" className="size-4" />
                        </span>
                        Supplier
                    </h2>
                    <p className="page-subtitle">Daftar pemasok barang beserta sisa hutang pembelian.</p>
                </div>

                <span className="inline-flex items-center gap-1.5 rounded-full border border-rose-200 bg-rose-50 px-2.5 py-1 text-[11px] font-medium text-rose-700">
                    Hutang supplier {rupiah(totalDebt)}
                </span>
            </div>

            <div className="mt-3 grid gap-3 lg:grid-cols-[1fr_320px]">
                <div className="overflow-hidden card">
                    <table className="stack-table w-full text-xs">
                        <thead className="bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                            <tr>
                                <th className="px-3 py-2 text-left">Nama</th>
                                <th className="px-3 py-2 text-left">Kontak</th>
                                <th className="px-3 py-2 text-left">Tempo</th>
                                <th className="px-3 py-2 text-right">Pembelian</th>
                                <th className="px-3 py-2 text-right">Hutang</th>
                                <th className="px-3 py-2 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {suppliers.length === 0 && (
                                <tr>
                                    <td colSpan={6} className="px-3 py-6 text-center text-slate-400">
                                        Belum ada supplier.
                                    </td>
                                </tr>
                            )}
                            {suppliers.map((supplier) => (
                                <tr
                                    key={supplier.id}
                                    className={supplier.is_active ? '' : 'bg-slate-50/60 text-slate-400'}
                                >
                                    <td className="stack-title px-3 py-2">
                                        <p className="font-medium text-slate-800">{supplier.name}</p>
                                        {supplier.address && (
                                            <p className="text-[11px] text-slate-500">{supplier.address}</p>
                                        )}
                                        {!supplier.is_active && (
                                            <span className="mt-0.5 inline-block rounded bg-slate-200 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600">
                                                Nonaktif
                                            </span>
                                        )}
                                    </td>
                                    <td data-label="Kontak" className="px-3 py-2 text-slate-600">
                                        {supplier.phone ?? '-'}
                                        {supplier.note && <p className="text-[11px] text-slate-400">{supplier.note}</p>}
                                    </td>
                                    <td data-label="Tempo" className="px-3 py-2">
                                        <span
                                            className={`rounded-full px-2 py-0.5 text-[10px] font-semibold ${supplier.payment_terms > 0 ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700'}`}
                                        >
                                            {supplier.payment_terms > 0 ? `${supplier.payment_terms} hari` : 'Tunai'}
                                        </span>
                                    </td>
                                    <td
                                        data-label="Pembelian"
                                        className="px-3 py-2 text-right tabular-nums text-slate-600"
                                    >
                                        {supplier.purchases_count}
                                    </td>
                                    <td
                                        data-label="Hutang"
                                        className="px-3 py-2 text-right tabular-nums font-medium text-rose-600"
                                    >
                                        {rupiah(supplier.debt)}
                                    </td>
                                    <td className="stack-actions px-3 py-2">
                                        <div className="flex justify-end gap-1">
                                            <button
                                                type="button"
                                                onClick={() => edit(supplier)}
                                                title="Ubah"
                                                className="flex size-7 items-center justify-center rounded-md text-slate-400 transition hover:bg-cyan-50 hover:text-cyan-600"
                                            >
                                                <Icon name="pencil" className="size-3.5" />
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => remove(supplier)}
                                                title="Hapus"
                                                className="flex size-7 items-center justify-center rounded-md text-slate-400 transition hover:bg-rose-50 hover:text-rose-600"
                                            >
                                                <Icon name="trash" className="size-3.5" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                <form onSubmit={submit} className="h-fit card p-3">
                    <h3 className="text-[13px] font-semibold text-slate-800">
                        {form.id ? 'Ubah Supplier' : 'Tambah Supplier'}
                    </h3>

                    <div className="mt-2 space-y-2">
                        <div>
                            <label htmlFor="name" className="field-label">
                                Nama supplier
                            </label>
                            <input
                                id="name"
                                type="text"
                                value={form.name}
                                onChange={(event) => setForm({ ...form, name: event.target.value })}
                                className="field"
                                required
                            />
                            {errors.name && <p className="field-error">{errors.name}</p>}
                        </div>
                        <div>
                            <label htmlFor="phone" className="field-label">
                                Telepon
                            </label>
                            <input
                                id="phone"
                                type="text"
                                value={form.phone}
                                onChange={(event) => setForm({ ...form, phone: event.target.value })}
                                className="field"
                            />
                            {errors.phone && <p className="field-error">{errors.phone}</p>}
                        </div>
                        <div>
                            <label htmlFor="address" className="field-label">
                                Alamat
                            </label>
                            <textarea
                                id="address"
                                value={form.address}
                                onChange={(event) => setForm({ ...form, address: event.target.value })}
                                className={`field h-16 py-2`}
                            />
                            {errors.address && <p className="field-error">{errors.address}</p>}
                        </div>
                        <div>
                            <label htmlFor="payment_terms" className="field-label">
                                Jatuh tempo (hari)
                            </label>
                            <input
                                id="payment_terms"
                                type="number"
                                min={0}
                                max={365}
                                value={form.payment_terms}
                                onChange={(event) =>
                                    setForm({ ...form, payment_terms: Number(event.target.value) || 0 })
                                }
                                className="field tabular-nums"
                            />
                            <p className="mt-1 text-[11px] text-slate-400">
                                Dihitung dari tanggal pesan. Isi 0 bila dibayar tunai saat barang datang.
                            </p>
                            {errors.payment_terms && <p className="field-error">{errors.payment_terms}</p>}
                        </div>
                        <div>
                            <label htmlFor="note" className="field-label">
                                Catatan
                            </label>
                            <input
                                id="note"
                                type="text"
                                value={form.note}
                                onChange={(event) => setForm({ ...form, note: event.target.value })}
                                className="field"
                            />
                            {errors.note && <p className="field-error">{errors.note}</p>}
                        </div>
                        <label className="flex items-center gap-2 text-xs text-slate-700">
                            <input
                                type="checkbox"
                                checked={form.is_active}
                                onChange={(event) => setForm({ ...form, is_active: event.target.checked })}
                                className="size-4 rounded border-slate-300 text-cyan-600"
                            />
                            Supplier aktif
                        </label>
                    </div>

                    <div className="mt-3 flex gap-2">
                        <button
                            type="submit"
                            disabled={processing}
                            className="inline-flex h-9 flex-1 items-center justify-center gap-1.5 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-60"
                        >
                            <Icon name="check" className="size-3.5" /> Simpan
                        </button>
                        {form.id && (
                            <button
                                type="button"
                                onClick={() => setForm(emptyForm)}
                                className="h-9 rounded-lg border border-slate-200 px-3 text-xs font-medium text-slate-600 transition hover:bg-slate-50"
                            >
                                Batal
                            </button>
                        )}
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
