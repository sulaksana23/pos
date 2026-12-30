import { Head, router, useForm, usePage } from '@inertiajs/react';

import NumberInput from '../../components/NumberInput';
import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';
import { rupiah } from '../../lib/format';
import type { SharedProps } from '../../types';

type Section = { title: string; rows: { label: string; amount: number }[]; total: number };
type Entry = { id: number; kind_label: string; name: string; amount: number; date: string };

function signed(amount: number): string {
    return amount < 0 ? `- ${rupiah(-amount)}` : rupiah(amount);
}

export default function BalanceSheet({
    sections,
    entries,
    kinds,
}: {
    sections: Section[];
    entries: Entry[];
    kinds: { value: string; label: string }[];
}) {
    const { today, branches } = usePage<SharedProps>().props;
    const { data, setData, post, processing, errors, reset, transform } = useForm({
        kind: 'cash',
        name: '',
        amount: '',
        date: today,
    });

    transform((values) => ({ ...values, amount: Number(values.amount) }));

    function submit(event: React.FormEvent) {
        event.preventDefault();
        post('/reports/balance-sheet', { preserveScroll: true, onSuccess: () => reset('name', 'amount') });
    }

    function remove(entry: Entry) {
        if (window.confirm(`Hapus isian ${entry.name}?`)) {
            router.delete(`/reports/balance-sheet/${entry.id}`, { preserveScroll: true });
        }
    }

    return (
        <AppLayout title="Neraca">
            <Head title="Neraca" />

            <div className="mb-3">
                <h2 className="page-title">
                    <span className="page-icon">
                        <Icon name="calculator" className="size-4" />
                    </span>
                    Neraca
                </h2>
                <p className="page-subtitle">
                    Keadaan cabang ini sekarang, dihitung dari semua transaksi. Aset selalu sama dengan kewajiban
                    ditambah modal.
                    {branches.length > 1 &&
                        ' Kasbon yang dibayar di cabang lain bisa membuat piutang satu cabang tampak negatif.'}
                </p>
            </div>

            <div className="grid gap-3 lg:grid-cols-2">
                {sections.map((section, index) => (
                    <section
                        key={section.title}
                        className={`overflow-hidden card ${index === 0 ? 'lg:row-span-2' : ''}`}
                    >
                        <h3 className="border-b border-slate-100 px-4 py-3 text-xs font-semibold text-slate-800">
                            {section.title}
                        </h3>
                        <dl className="divide-y divide-slate-100 text-xs">
                            {section.rows.map((row) => (
                                <div key={row.label} className="flex justify-between gap-3 px-4 py-2.5">
                                    <dt className="text-slate-600">{row.label}</dt>
                                    <dd
                                        className={`font-medium tabular-nums ${row.amount < 0 ? 'text-rose-600' : 'text-slate-800'}`}
                                    >
                                        {signed(row.amount)}
                                    </dd>
                                </div>
                            ))}
                            <div className="flex justify-between gap-3 bg-slate-50 px-4 py-2.5 font-semibold text-slate-900">
                                <dt>Total {section.title.toLowerCase()}</dt>
                                <dd className="tabular-nums">{signed(section.total)}</dd>
                            </div>
                        </dl>
                    </section>
                ))}
            </div>

            <div className="mt-3 overflow-hidden card">
                <div className="border-b border-slate-100 px-4 py-3">
                    <h3 className="text-xs font-semibold text-slate-800">Isian manual</h3>
                    <p className="mt-0.5 text-[11px] text-slate-500">
                        Untuk yang tidak tercatat dari transaksi. Isi angka negatif untuk mengurangi, misalnya cicilan
                        pinjaman atau penyusutan alat. Uang pinjaman yang diterima atau dibayar dicatat juga di Saldo
                        kas &amp; bank.
                    </p>
                </div>
                <form
                    onSubmit={submit}
                    className="grid gap-2 border-b border-slate-100 p-4 sm:grid-cols-2 lg:grid-cols-[180px_1fr_160px_150px_auto] lg:items-end"
                >
                    <div>
                        <label htmlFor="kind" className="field-label">
                            Jenis
                        </label>
                        <select
                            id="kind"
                            value={data.kind}
                            onChange={(event) => setData('kind', event.target.value)}
                            className="field"
                        >
                            {kinds.map((kind) => (
                                <option key={kind.value} value={kind.value}>
                                    {kind.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div>
                        <label htmlFor="name" className="field-label">
                            Keterangan
                        </label>
                        <input
                            id="name"
                            type="text"
                            required
                            maxLength={100}
                            placeholder="mis. Saldo awal BCA"
                            value={data.name}
                            onChange={(event) => setData('name', event.target.value)}
                            className="field"
                        />
                    </div>
                    <div>
                        <label htmlFor="amount" className="field-label">
                            Jumlah (Rp)
                        </label>
                        <NumberInput
                            allowNegative
                            id="amount"
                            required
                            value={data.amount}
                            onChange={(digits) => setData('amount', digits)}
                            className="field tabular-nums"
                        />
                    </div>
                    <div>
                        <label htmlFor="date" className="field-label">
                            Tanggal
                        </label>
                        <input
                            id="date"
                            type="date"
                            required
                            max={today}
                            value={data.date}
                            onChange={(event) => setData('date', event.target.value)}
                            className="field tabular-nums"
                        />
                    </div>
                    <button
                        type="submit"
                        disabled={processing}
                        className="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg bg-cyan-600 px-4 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-50"
                    >
                        <Icon name="plus" className="size-3.5" /> Tambah
                    </button>
                    {Object.values(errors).map((message) => (
                        <p key={message} className="col-span-full field-error">
                            {message}
                        </p>
                    ))}
                </form>
                <ul className="divide-y divide-slate-100 text-xs">
                    {entries.length === 0 && (
                        <li className="px-4 py-6 text-center text-slate-500">
                            Belum ada isian. Mulai dari saldo awal kas dan bank.
                        </li>
                    )}
                    {entries.map((entry) => (
                        <li key={entry.id} className="flex items-center justify-between gap-3 px-4 py-2.5">
                            <span>
                                <span className="font-medium text-slate-800">{entry.name}</span>
                                <span className="block text-[11px] text-slate-500">
                                    {entry.kind_label} · {entry.date}
                                </span>
                            </span>
                            <span className="flex items-center gap-3">
                                <span className="font-semibold tabular-nums">{signed(entry.amount)}</span>
                                <button
                                    type="button"
                                    title={`Hapus ${entry.name}`}
                                    onClick={() => remove(entry)}
                                    className="flex size-7 items-center justify-center rounded-md text-slate-400 transition hover:bg-rose-50 hover:text-rose-600"
                                >
                                    <Icon name="trash" className="size-3.5" />
                                </button>
                            </span>
                        </li>
                    ))}
                </ul>
            </div>
        </AppLayout>
    );
}
