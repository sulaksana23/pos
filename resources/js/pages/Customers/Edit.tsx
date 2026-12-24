import { Head, Link, useForm } from '@inertiajs/react';

import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';

type Customer = { id: number; name: string; phone: string | null; email: string | null; note: string | null };

export default function Edit({ customer }: { customer: Customer }) {
    const { data, setData, put, processing, errors } = useForm({
        name: customer.name,
        phone: customer.phone ?? '',
        email: customer.email ?? '',
        note: customer.note ?? '',
    });

    function submit(event: React.FormEvent) {
        event.preventDefault();
        put(`/customers/${customer.id}`);
    }

    const inputClass =
        'h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-slate-800 outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15';

    return (
        <AppLayout title="Edit Pelanggan">
            <Head title="Edit Pelanggan" />

            <div className="mb-3">
                <h2 className="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900">
                    <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600">
                        <Icon name="pencil" className="h-4 w-4" />
                    </span>
                    Edit Pelanggan
                </h2>
                <p className="mt-0.5 text-xs text-slate-500">Perbarui data kontak pelanggan.</p>
            </div>

            <form onSubmit={submit} className="max-w-lg overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div className="grid gap-3 p-4">
                    <div>
                        <label htmlFor="name" className="mb-1 block text-[11px] font-medium text-slate-600">
                            Nama <span className="text-rose-500">*</span>
                        </label>
                        <input
                            id="name"
                            type="text"
                            required
                            maxLength={100}
                            value={data.name}
                            onChange={(event) => setData('name', event.target.value)}
                            className={inputClass}
                        />
                        {errors.name && <p className="mt-1 text-[11px] text-rose-600">{errors.name}</p>}
                    </div>
                    <div>
                        <label htmlFor="phone" className="mb-1 block text-[11px] font-medium text-slate-600">
                            No. HP
                        </label>
                        <input
                            id="phone"
                            type="text"
                            maxLength={30}
                            value={data.phone}
                            onChange={(event) => setData('phone', event.target.value)}
                            className={inputClass}
                        />
                        {errors.phone && <p className="mt-1 text-[11px] text-rose-600">{errors.phone}</p>}
                    </div>
                    <div>
                        <label htmlFor="email" className="mb-1 block text-[11px] font-medium text-slate-600">
                            Email
                        </label>
                        <input
                            id="email"
                            type="email"
                            maxLength={255}
                            value={data.email}
                            onChange={(event) => setData('email', event.target.value)}
                            className={inputClass}
                        />
                        {errors.email && <p className="mt-1 text-[11px] text-rose-600">{errors.email}</p>}
                    </div>
                    <div>
                        <label htmlFor="note" className="mb-1 block text-[11px] font-medium text-slate-600">
                            Catatan
                        </label>
                        <input
                            id="note"
                            type="text"
                            maxLength={255}
                            value={data.note}
                            onChange={(event) => setData('note', event.target.value)}
                            className={inputClass}
                        />
                        {errors.note && <p className="mt-1 text-[11px] text-rose-600">{errors.note}</p>}
                    </div>
                </div>

                <div className="flex items-center gap-2 border-t border-slate-100 px-4 py-3">
                    <button
                        type="submit"
                        disabled={processing}
                        className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-4 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-50"
                    >
                        <Icon name="check" className="h-3.5 w-3.5" />
                        {processing ? 'Menyimpan...' : 'Simpan'}
                    </button>
                    <Link
                        href={`/customers/${customer.id}`}
                        className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                    >
                        Batal
                    </Link>
                </div>
            </form>
        </AppLayout>
    );
}
