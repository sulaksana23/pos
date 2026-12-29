import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

import BottomSheet from '../../components/BottomSheet';
import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';
import { rupiah } from '../../lib/format';

type TableReservationSummary = {
    id: number;
    customer_name: string;
    reserved_time: string;
    party_size: number;
    status: string;
    status_label: string;
};

type TableRow = {
    id: number;
    uuid: string;
    number: string;
    label: string;
    capacity: number | null;
    is_active: boolean;
    order_url: string;
    occupied: boolean;
    open_bill: {
        id: number;
        code: string;
        label: string;
        total: number;
        items_count: number;
        updated_at: string;
    } | null;
    reservations: TableReservationSummary[];
};

type Summary = { total: number; active: number; occupied: number; reserved: number; reservations: number };

const input =
    'h-8 w-full rounded-md border border-slate-200 bg-white px-2 text-[12px] text-slate-700 outline-none focus:border-cyan-500';

export default function Index({ tables, summary }: { tables: TableRow[]; summary: Summary }) {
    const [number, setNumber] = useState('');
    const [capacity, setCapacity] = useState('');
    const [editing, setEditing] = useState<TableRow | null>(null);
    const [editNumber, setEditNumber] = useState('');
    const [editCapacity, setEditCapacity] = useState('');
    const [editActive, setEditActive] = useState(true);

    function add(event: React.FormEvent) {
        event.preventDefault();
        router.post(
            '/tables',
            {
                number,
                capacity: capacity === '' ? null : Number(capacity),
                is_active: true,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setNumber('');
                    setCapacity('');
                },
            },
        );
    }

    function startEdit(table: TableRow) {
        setEditing(table);
        setEditNumber(table.number);
        setEditCapacity(table.capacity === null ? '' : String(table.capacity));
        setEditActive(table.is_active);
    }

    function saveEdit(event: React.FormEvent) {
        event.preventDefault();
        if (!editing) return;
        router.put(
            `/tables/${editing.uuid}`,
            {
                number: editNumber,
                capacity: editCapacity === '' ? null : Number(editCapacity),
                is_active: editActive,
            },
            {
                preserveScroll: true,
                onSuccess: () => setEditing(null),
            },
        );
    }

    function remove(table: TableRow) {
        if (window.confirm(`Hapus ${table.label}?`)) {
            router.delete(`/tables/${table.uuid}`, { preserveScroll: true });
        }
    }

    const stats = [
        { label: 'Meja', value: summary.total, tone: 'text-slate-800' },
        { label: 'Aktif', value: summary.active, tone: 'text-emerald-700' },
        { label: 'Terisi', value: summary.occupied, tone: 'text-cyan-700' },
        { label: 'Dipesan', value: summary.reserved, tone: 'text-amber-700' },
    ];

    return (
        <AppLayout title="Meja">
            <Head title="Meja" />

            <div className="flex flex-wrap items-center justify-between gap-2.5">
                <div>
                    <h2 className="page-title max-md:hidden">
                        <span className="page-icon">
                            <Icon name="grid" className="size-4" />
                        </span>
                        Meja & Lantai
                    </h2>
                    <p className="page-subtitle">
                        Kelola meja, pantau pesanan terbuka dan reservasi hari ini, cetak QR pesan mandiri.
                    </p>
                </div>
            </div>

            <div className="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
                {stats.map((stat) => (
                    <div key={stat.label} className="card px-3 py-2">
                        <p className="text-[10px] font-semibold tracking-wide text-slate-400 uppercase">{stat.label}</p>
                        <p className={`mt-0.5 text-lg font-semibold tabular-nums ${stat.tone}`}>{stat.value}</p>
                    </div>
                ))}
            </div>

            <form onSubmit={add} className="mt-3 flex flex-wrap items-end gap-2 card p-3">
                <div className="w-28">
                    <label className="text-[10px] font-semibold text-slate-500">Nomor meja</label>
                    <input
                        value={number}
                        onChange={(e) => setNumber(e.target.value)}
                        maxLength={20}
                        required
                        className={input}
                    />
                </div>
                <div className="w-28">
                    <label className="text-[10px] font-semibold text-slate-500">Kapasitas</label>
                    <input
                        type="number"
                        min={1}
                        max={100}
                        value={capacity}
                        onChange={(e) => setCapacity(e.target.value)}
                        className={input}
                    />
                </div>
                <button
                    type="submit"
                    className="inline-flex h-8 items-center gap-1.5 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white transition hover:bg-cyan-700"
                >
                    <Icon name="plus" className="size-3.5" /> Tambah Meja
                </button>
            </form>

            {tables.length === 0 ? (
                <p className="mt-3 rounded-xl border border-dashed border-slate-200 bg-white p-6 text-center text-xs text-slate-500">
                    Belum ada meja. Tambahkan meja untuk menampilkan denah & QR pesan mandiri.
                </p>
            ) : (
                <div className="mt-3 grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                    {tables.map((table) => (
                        <div
                            key={table.id}
                            className={`rounded-xl border bg-white p-3 ${
                                table.occupied
                                    ? 'border-cyan-300 ring-1 ring-cyan-200'
                                    : table.is_active
                                      ? 'border-slate-200'
                                      : 'border-slate-200 opacity-60'
                            }`}
                        >
                            <div className="flex items-start justify-between gap-2">
                                <div>
                                    <p className="text-sm font-semibold text-slate-900">{table.label}</p>
                                    <p className="text-[11px] text-slate-500">
                                        {table.capacity ? `${table.capacity} kursi` : 'Tanpa kapasitas'}
                                        {!table.is_active && ' · Nonaktif'}
                                    </p>
                                </div>
                                <div className="flex items-center gap-1">
                                    <Link
                                        href={`/tables/${table.uuid}/qr`}
                                        title="Cetak QR pesan mandiri"
                                        className="flex size-7 items-center justify-center rounded-md border border-slate-200 text-slate-500 transition hover:border-cyan-300 hover:text-cyan-700"
                                    >
                                        <Icon name="qr" className="size-3.5" />
                                    </Link>
                                    <button
                                        type="button"
                                        onClick={() => startEdit(table)}
                                        title="Ubah meja"
                                        className="flex size-7 items-center justify-center rounded-md border border-slate-200 text-slate-500 transition hover:border-cyan-300 hover:text-cyan-700"
                                    >
                                        <Icon name="pencil" className="size-3.5" />
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => remove(table)}
                                        title="Hapus meja"
                                        className="flex size-7 items-center justify-center rounded-md border border-slate-200 text-slate-400 transition hover:border-rose-300 hover:text-rose-600"
                                    >
                                        <Icon name="trash" className="size-3.5" />
                                    </button>
                                </div>
                            </div>

                            {table.open_bill && (
                                <div className="mt-2 rounded-lg border border-cyan-200 bg-cyan-50/70 px-2.5 py-2 text-[11px] text-cyan-800">
                                    <p className="font-semibold">
                                        {table.open_bill.code} · {table.open_bill.items_count} item
                                    </p>
                                    <p className="tabular-nums">
                                        {rupiah(table.open_bill.total)} · {table.open_bill.updated_at}
                                    </p>
                                    <p className="text-[10px] text-cyan-700">{table.open_bill.label}</p>
                                </div>
                            )}

                            {table.reservations.length > 0 && (
                                <ul className="mt-2 space-y-1">
                                    {table.reservations.map((reservation) => (
                                        <li
                                            key={reservation.id}
                                            className="flex items-center justify-between rounded-md bg-amber-50 px-2 py-1 text-[11px] text-amber-800"
                                        >
                                            <span>
                                                {reservation.reserved_time} · {reservation.customer_name} (
                                                {reservation.party_size})
                                            </span>
                                            <span className="text-[10px] font-semibold">
                                                {reservation.status_label}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    ))}
                </div>
            )}

            {editing && (
                <BottomSheet
                    label="Ubah meja"
                    onClose={() => setEditing(null)}
                    closeOnBackdrop={false}
                    className="lg:max-w-sm"
                >
                    {(close) => (
                        <form onSubmit={saveEdit} className="overflow-y-auto p-4">
                            <h3 className="text-sm font-semibold text-slate-900">Ubah {editing.label}</h3>
                            <div className="mt-3 space-y-2">
                                <div>
                                    <label className="text-[10px] font-semibold text-slate-500">Nomor meja</label>
                                    <input
                                        value={editNumber}
                                        onChange={(e) => setEditNumber(e.target.value)}
                                        maxLength={20}
                                        required
                                        className={input}
                                    />
                                </div>
                                <div>
                                    <label className="text-[10px] font-semibold text-slate-500">Kapasitas</label>
                                    <input
                                        type="number"
                                        min={1}
                                        max={100}
                                        value={editCapacity}
                                        onChange={(e) => setEditCapacity(e.target.value)}
                                        className={input}
                                    />
                                </div>
                                <label className="flex items-center gap-2 text-[12px] text-slate-600">
                                    <input
                                        type="checkbox"
                                        checked={editActive}
                                        onChange={(e) => setEditActive(e.target.checked)}
                                    />
                                    Meja aktif
                                </label>
                            </div>
                            <div className="mt-4 flex justify-end gap-2">
                                <button
                                    type="button"
                                    onClick={close}
                                    className="h-8 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-600"
                                >
                                    Batal
                                </button>
                                <button
                                    type="submit"
                                    className="h-8 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white hover:bg-cyan-700"
                                >
                                    Simpan
                                </button>
                            </div>
                        </form>
                    )}
                </BottomSheet>
            )}
        </AppLayout>
    );
}
