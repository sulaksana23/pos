import { Head, Link, useForm } from '@inertiajs/react';

import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';

type Count = {
    id: number;
    status: 'counting' | 'submitted' | 'approved' | 'cancelled';
    status_label: string;
    user: string;
    note: string | null;
    items: number;
    created_at: string;
};

const statusClass: Record<Count['status'], string> = {
    counting: 'bg-cyan-50 text-cyan-700',
    submitted: 'bg-amber-50 text-amber-700',
    approved: 'bg-emerald-50 text-emerald-700',
    cancelled: 'bg-slate-100 text-slate-500',
};

export default function Index({ counts, hasOpen }: { counts: Count[]; hasOpen: boolean }) {
    const form = useForm({ note: '' });

    function start(event: React.FormEvent) {
        event.preventDefault();
        form.post('/stock-counts');
    }

    return (
        <AppLayout title="Stok Opname">
            <Head title="Stok Opname" />

            <h2 className="page-title max-md:hidden">
                <span className="page-icon">
                    <Icon name="document-text" className="size-4" />
                </span>
                Stok Opname
            </h2>
            <p className="page-subtitle">
                Hitung barang di rak tanpa melihat angka sistem. Admin memeriksa selisihnya lalu menyetujui; penjualan
                selama penghitungan tetap terhitung.
            </p>

            {!hasOpen && (
                <form onSubmit={start} className="mt-3 card flex flex-wrap items-end gap-2 p-3">
                    <div className="min-w-48 flex-1">
                        <label htmlFor="note" className="field-label">
                            Catatan (opsional)
                        </label>
                        <input
                            id="note"
                            maxLength={255}
                            placeholder="mis. Opname akhir bulan, rak minuman"
                            value={form.data.note}
                            onChange={(event) => form.setData('note', event.target.value)}
                            className="field"
                        />
                        {form.errors.note && <p className="field-error">{form.errors.note}</p>}
                    </div>
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-4 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-60"
                    >
                        <Icon name="plus" className="size-3.5" />
                        Mulai stok opname
                    </button>
                </form>
            )}

            <div className="mt-3 card divide-y divide-slate-100">
                {counts.map((count) => (
                    <Link
                        key={count.id}
                        href={`/stock-counts/${count.id}`}
                        className="flex items-center justify-between gap-3 px-3 py-2.5 text-xs hover:bg-slate-50"
                    >
                        <span className="min-w-0">
                            <span className="block font-semibold text-slate-800">
                                Opname #{count.id} · {count.items} barang
                            </span>
                            <span className="block truncate text-[11px] text-slate-500">
                                {count.created_at} · {count.user}
                                {count.note ? ` · ${count.note}` : ''}
                            </span>
                        </span>
                        <span
                            className={`rounded-full px-2 py-0.5 text-[10px] font-semibold ${statusClass[count.status]}`}
                        >
                            {count.status_label}
                        </span>
                    </Link>
                ))}
                {counts.length === 0 && <p className="px-3 py-4 text-xs text-slate-400">Belum ada stok opname.</p>}
            </div>
        </AppLayout>
    );
}
