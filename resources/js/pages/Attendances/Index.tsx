import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';

type Entry = { id: number; user: string; clock_in_at: string; clock_out_at: string | null; minutes: number };
type Summary = { user: string; count: number; minutes: number };

const hours = (minutes: number) => `${Math.floor(minutes / 60)} j ${minutes % 60} m`;

export default function Index({
    current,
    entries,
    summary,
    isAdmin,
    filters,
}: {
    current: { id: number; clock_in_at: string; minutes: number } | null;
    entries: Entry[];
    summary: Summary[];
    isAdmin: boolean;
    filters: { from: string; to: string };
}) {
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [processing, setProcessing] = useState(false);

    const clockIn = () =>
        router.post('/attendances', {}, { onStart: () => setProcessing(true), onFinish: () => setProcessing(false) });
    const clockOut = (id: number, question: string) =>
        window.confirm(question) &&
        router.put(
            `/attendances/${id}`,
            {},
            { onStart: () => setProcessing(true), onFinish: () => setProcessing(false) },
        );

    return (
        <AppLayout title="Absensi">
            <Head title="Absensi" />

            <h2 className="page-title max-md:hidden">
                <span className="page-icon">
                    <Icon name="clock" className="size-4" />
                </span>
                Absensi
            </h2>
            <p className="page-subtitle">
                Absen masuk saat mulai bekerja dan absen pulang saat selesai. Membuka shift kasir juga mencatat absen
                masuk.
            </p>

            <div className="mt-3 card flex flex-wrap items-center justify-between gap-3 p-4">
                <div>
                    <p className="text-[11px] text-slate-500">
                        {current ? 'Sedang bekerja sejak' : 'Belum absen masuk'}
                    </p>
                    <p className="text-base font-semibold text-slate-900 tabular-nums">
                        {current ? `${current.clock_in_at} · ${hours(current.minutes)}` : '—'}
                    </p>
                </div>
                {current ? (
                    <button
                        type="button"
                        disabled={processing}
                        onClick={() => clockOut(current.id, 'Absen pulang sekarang?')}
                        className="h-11 rounded-xl bg-rose-600 px-6 text-sm font-semibold text-white hover:bg-rose-700 disabled:opacity-60"
                    >
                        Absen pulang
                    </button>
                ) : (
                    <button
                        type="button"
                        disabled={processing}
                        onClick={clockIn}
                        className="h-11 rounded-xl bg-cyan-600 px-6 text-sm font-semibold text-white hover:bg-cyan-700 disabled:opacity-60"
                    >
                        Absen masuk
                    </button>
                )}
            </div>

            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    router.get('/attendances', { from, to }, { preserveState: true });
                }}
                className="mt-3 flex flex-wrap items-end gap-2"
            >
                <label>
                    <span className="field-label">Dari</span>
                    <input
                        type="date"
                        value={from}
                        onChange={(event) => setFrom(event.target.value)}
                        className="field"
                    />
                </label>
                <label>
                    <span className="field-label">Sampai</span>
                    <input type="date" value={to} onChange={(event) => setTo(event.target.value)} className="field" />
                </label>
                <button
                    type="submit"
                    className="h-9 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-600"
                >
                    Tampilkan
                </button>
            </form>

            {isAdmin && (
                <div className="mt-3 card overflow-hidden">
                    <h3 className="border-b border-slate-100 px-3 py-2 text-[13px] font-semibold text-slate-800">
                        Rekap per orang
                    </h3>
                    <table className="w-full text-xs">
                        <thead className="bg-slate-50 text-[11px] text-slate-500">
                            <tr>
                                <th className="px-3 py-1.5 text-left font-medium">Nama</th>
                                <th className="px-3 py-1.5 text-right font-medium">Kali masuk</th>
                                <th className="px-3 py-1.5 text-right font-medium">Total jam</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {summary.map((row) => (
                                <tr key={row.user}>
                                    <td className="px-3 py-1.5 font-medium text-slate-800">{row.user}</td>
                                    <td className="px-3 py-1.5 text-right tabular-nums">{row.count}</td>
                                    <td className="px-3 py-1.5 text-right font-semibold tabular-nums">
                                        {hours(row.minutes)}
                                    </td>
                                </tr>
                            ))}
                            {summary.length === 0 && (
                                <tr>
                                    <td colSpan={3} className="px-3 py-4 text-slate-400">
                                        Belum ada absensi di rentang ini.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            )}

            <div className="mt-3 card divide-y divide-slate-100">
                {entries.map((entry) => (
                    <div key={entry.id} className="flex items-center justify-between gap-3 px-3 py-2 text-xs">
                        <span>
                            {isAdmin && <span className="block font-semibold text-slate-800">{entry.user}</span>}
                            <span className="text-slate-600 tabular-nums">
                                {entry.clock_in_at} → {entry.clock_out_at ?? 'masih bekerja'}
                            </span>
                        </span>
                        <span className="flex shrink-0 items-center gap-2">
                            <span className="font-semibold text-slate-700 tabular-nums">{hours(entry.minutes)}</span>
                            {isAdmin && !entry.clock_out_at && entry.id !== current?.id && (
                                <button
                                    type="button"
                                    disabled={processing}
                                    onClick={() => clockOut(entry.id, `Catat absen pulang ${entry.user} sekarang?`)}
                                    className="h-8 rounded-lg border border-slate-200 bg-white px-3 font-semibold text-slate-600 hover:border-cyan-300 disabled:opacity-60"
                                >
                                    Absen pulang
                                </button>
                            )}
                        </span>
                    </div>
                ))}
                {entries.length === 0 && <p className="px-3 py-4 text-xs text-slate-400">Belum ada absensi.</p>}
            </div>
        </AppLayout>
    );
}
