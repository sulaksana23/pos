import { Head, Link, useForm } from '@inertiajs/react';

import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';

type Customer = {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    note: string | null;
    credit_limit: number | null;
};

export default function Edit({ customer }: { customer: Customer }) {
    const { data, setData, put, transform, processing, errors } = useForm({
        name: customer.name,
        phone: customer.phone ?? '',
        email: customer.email ?? '',
        note: customer.note ?? '',
        credit_limit: customer.credit_limit === null ? '' : String(customer.credit_limit),
    });

    function submit(event: React.FormEvent) {
        event.preventDefault();
        transform((form) => ({
            ...form,
            credit_limit: form.credit_limit.trim() === '' ? null : Number(form.credit_limit),
        }));
        put(`/customers/${customer.id}`);
    }

    return (
        <AppLayout title="Edit Pelanggan">
            <Head title="Edit Pelanggan" />

            <div className="mb-3">
                <h2 className="page-title">
                    <span className="page-icon">
                        <Icon name="pencil" className="size-4" />
                    </span>
                    Edit Pelanggan
                </h2>
                <p className="page-subtitle">Perbarui data kontak pelanggan.</p>
            </div>

            <form onSubmit={submit} className="max-w-lg overflow-hidden card">
                <div className="grid gap-3 p-4">
                    <div>
                        <label htmlFor="name" className="field-label">
                            Nama <span className="text-rose-500">*</span>
                        </label>
                        <input
                            id="name"
                            type="text"
                            required
                            maxLength={100}
                            value={data.name}
                            onChange={(event) => setData('name', event.target.value)}
                            className="field"
                        />
                        {errors.name && <p className="field-error">{errors.name}</p>}
                    </div>
                    <div>
                        <label htmlFor="phone" className="field-label">
                            No. HP
                        </label>
                        <input
                            id="phone"
                            type="text"
                            maxLength={30}
                            value={data.phone}
                            onChange={(event) => setData('phone', event.target.value)}
                            className="field"
                        />
                        {errors.phone && <p className="field-error">{errors.phone}</p>}
                    </div>
                    <div>
                        <label htmlFor="email" className="field-label">
                            Email
                        </label>
                        <input
                            id="email"
                            type="email"
                            maxLength={255}
                            value={data.email}
                            onChange={(event) => setData('email', event.target.value)}
                            className="field"
                        />
                        {errors.email && <p className="field-error">{errors.email}</p>}
                    </div>
                    <div>
                        <label htmlFor="note" className="field-label">
                            Catatan
                        </label>
                        <input
                            id="note"
                            type="text"
                            maxLength={255}
                            value={data.note}
                            onChange={(event) => setData('note', event.target.value)}
                            className="field"
                        />
                        {errors.note && <p className="field-error">{errors.note}</p>}
                    </div>
                    <div>
                        <label htmlFor="credit_limit" className="field-label">
                            Batas kasbon (Rp)
                        </label>
                        <input
                            id="credit_limit"
                            type="number"
                            min={0}
                            step={1000}
                            placeholder="Kosongkan bila tanpa batas"
                            value={data.credit_limit}
                            onChange={(event) => setData('credit_limit', event.target.value)}
                            className="field"
                        />
                        {errors.credit_limit && <p className="field-error">{errors.credit_limit}</p>}
                    </div>
                </div>

                <div className="flex items-center gap-2 border-t border-slate-100 px-4 py-3">
                    <button
                        type="submit"
                        disabled={processing}
                        className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-4 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-50"
                    >
                        <Icon name="check" className="size-3.5" />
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
