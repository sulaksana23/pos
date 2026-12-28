import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';

import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';
import type { BusinessType } from '../../types';

type Branch = {
    id: number;
    name: string;
    address: string | null;
    phone: string | null;
    timezone: string | null;
    printer_host: string | null;
    is_active: boolean;
    business_type: BusinessType;
    business_label: string;
    is_main: boolean;
    staff: number;
};
type Zone = { value: string; label: string };
type TypeOption = { value: BusinessType; label: string };

export default function Index({
    branches,
    timezones,
    businessTypes,
}: {
    branches: Branch[];
    timezones: Zone[];
    businessTypes: TypeOption[];
}) {
    const [editing, setEditing] = useState<Branch | null>(null);

    return (
        <AppLayout title="Cabang">
            <Head title="Cabang" />

            <h2 className="page-title max-md:hidden">
                <span className="page-icon">
                    <Icon name="grid" className="size-4" />
                </span>
                Cabang
            </h2>
            <p className="mt-0.5 max-w-2xl text-xs text-slate-500">
                Produk, harga, pelanggan, voucher, dan supplier dipakai bersama. Stok, penjualan, kas, dan meja dihitung
                per cabang. Tiap cabang bisa berupa restoran/kafe atau toko. Pindah cabang lewat pilihan di atas
                halaman.
            </p>

            <div className="mt-3 grid items-start gap-3 lg:grid-cols-[minmax(0,1fr)_320px]">
                <ul className="divide-y divide-slate-100 overflow-hidden card">
                    {branches.map((branch) => (
                        <li key={branch.id} className="flex flex-wrap items-center gap-x-3 gap-y-2 px-3.5 py-3">
                            <div className="min-w-40 flex-1">
                                <p className="text-[13px] font-medium text-slate-800">
                                    {branch.name}
                                    <span
                                        className={`ml-2 rounded-full px-1.5 py-0.5 text-[10px] font-semibold ${branch.business_type === 'retail' ? 'bg-amber-50 text-amber-700' : 'bg-cyan-50 text-cyan-700'}`}
                                    >
                                        {branch.business_label}
                                    </span>
                                    {!branch.is_active && (
                                        <span className="ml-2 text-[11px] font-normal text-slate-400">Nonaktif</span>
                                    )}
                                </p>
                                <p className="text-[11px] text-slate-500">
                                    {branch.address ?? 'Alamat ikut Pengaturan'}
                                </p>
                                <p className="text-[11px] text-slate-500">
                                    {timezones.find((zone) => zone.value === branch.timezone)?.label ??
                                        'Zona waktu ikut Pengaturan'}
                                    , {branch.staff} pengguna aktif
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setEditing(branch)}
                                className="h-8 rounded-lg border border-slate-200 px-2.5 text-[11px] font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                            >
                                Ubah
                            </button>
                        </li>
                    ))}
                </ul>

                <BranchForm
                    key={editing?.id ?? 'new'}
                    branch={editing}
                    timezones={timezones}
                    businessTypes={businessTypes}
                    onDone={() => setEditing(null)}
                />
            </div>
        </AppLayout>
    );
}

function BranchForm({
    branch,
    timezones,
    businessTypes,
    onDone,
}: {
    branch: Branch | null;
    timezones: Zone[];
    businessTypes: TypeOption[];
    onDone: () => void;
}) {
    const form = useForm({
        name: branch?.name ?? '',
        address: branch?.address ?? '',
        phone: branch?.phone ?? '',
        timezone: branch?.timezone ?? '',
        printer_host: branch?.printer_host ?? '',
        is_active: branch?.is_active ?? true,
        business_type: branch?.business_type ?? ('restaurant' as BusinessType),
    });

    function submit(event: React.FormEvent) {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            address: data.address || null,
            phone: data.phone || null,
            timezone: data.timezone || null,
            printer_host: data.printer_host || null,
        }));
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onDone();
            },
        };

        if (branch) form.put(`/branches/${branch.id}`, options);
        else form.post('/branches', options);
    }

    const texts = [
        { key: 'name', label: 'Nama cabang', required: true, max: 100 },
        { key: 'address', label: 'Alamat (kosong: ikut Pengaturan)', required: false, max: 255 },
        { key: 'phone', label: 'Telepon (kosong: ikut Pengaturan)', required: false, max: 30 },
        { key: 'printer_host', label: 'IP printer thermal (kosong: ikut Pengaturan)', required: false, max: 255 },
    ] as const;

    return (
        <form onSubmit={submit} className="space-y-3 card p-3.5">
            <h3 className="text-[13px] font-semibold text-slate-800">
                {branch ? `Ubah ${branch.name}` : 'Tambah cabang'}
            </h3>
            {texts.map((field) => (
                <div key={field.key}>
                    <label htmlFor={`branch_${field.key}`} className="field-label">
                        {field.label}
                    </label>
                    <input
                        id={`branch_${field.key}`}
                        type="text"
                        required={field.required}
                        maxLength={field.max}
                        value={form.data[field.key]}
                        onChange={(event) => form.setData(field.key, event.target.value)}
                        className="field"
                    />
                    {form.errors[field.key] && <p className="field-error">{form.errors[field.key]}</p>}
                </div>
            ))}
            <div>
                <span className="field-label">Jenis usaha</span>
                <div className="grid grid-cols-2 gap-1 rounded-lg bg-slate-100 p-1">
                    {businessTypes.map((type) => (
                        <button
                            key={type.value}
                            type="button"
                            aria-pressed={form.data.business_type === type.value}
                            onClick={() => form.setData('business_type', type.value)}
                            className={`rounded-md py-1.5 text-xs font-semibold transition ${form.data.business_type === type.value ? 'bg-white text-cyan-700 shadow-sm' : 'text-slate-500 hover:text-slate-700'}`}
                        >
                            {type.label}
                        </button>
                    ))}
                </div>
                <p className="mt-1 text-[11px] text-slate-400">
                    Toko tidak memakai dine-in, meja, dapur, reservasi, dan pesanan belum bayar.
                </p>
                {form.errors.business_type && <p className="field-error">{form.errors.business_type}</p>}
            </div>
            <div>
                <label htmlFor="branch_timezone" className="field-label">
                    Zona waktu
                </label>
                <select
                    id="branch_timezone"
                    value={form.data.timezone}
                    onChange={(event) => form.setData('timezone', event.target.value)}
                    className="field"
                >
                    <option value="">Ikut Pengaturan</option>
                    {timezones.map((zone) => (
                        <option key={zone.value} value={zone.value}>
                            {zone.label}
                        </option>
                    ))}
                </select>
            </div>
            {branch && !branch.is_main && (
                <label className="flex items-center gap-2 text-xs text-slate-700">
                    <input
                        type="checkbox"
                        checked={form.data.is_active}
                        onChange={(event) => form.setData('is_active', event.target.checked)}
                        className="size-4 rounded border-slate-300 text-cyan-600"
                    />
                    Cabang aktif
                </label>
            )}
            {form.errors.is_active && <p className="text-[11px] text-rose-600">{form.errors.is_active}</p>}
            <div className="flex gap-2">
                <button
                    type="submit"
                    disabled={form.processing}
                    className="h-9 flex-1 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-60"
                >
                    {branch ? 'Simpan cabang' : 'Tambah cabang'}
                </button>
                {branch && (
                    <button
                        type="button"
                        onClick={onDone}
                        className="h-9 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-600 transition hover:bg-slate-50"
                    >
                        Batal
                    </button>
                )}
            </div>
        </form>
    );
}
