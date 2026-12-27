import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';

type BackupRow = {
    name: string;
    size: number;
    size_label: string;
    created_at: string;
};

export default function Index({ backups, keep, time }: { backups: BackupRow[]; keep: number; time: string }) {
    const [processing, setProcessing] = useState(false);

    function create() {
        setProcessing(true);
        router.post('/backups', {}, { onFinish: () => setProcessing(false) });
    }

    return (
        <AppLayout title="Backup Database">
            <Head title="Backup Database" />

            <div className="flex flex-wrap items-center justify-between gap-2.5">
                <div>
                    <h2 className="page-title max-md:hidden">
                        <span className="page-icon">
                            <Icon name="download" className="size-4" />
                        </span>
                        Backup Database
                    </h2>
                    <p className="page-subtitle">Cadangan penuh tabel aplikasi dalam satu file JSON terkompresi.</p>
                </div>

                <div className="flex flex-wrap items-center gap-1.5 text-[11px] font-medium text-slate-500">
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1">
                        Jadwal harian {time}
                    </span>
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1">
                        Simpan {keep} terakhir
                    </span>
                    <button
                        type="button"
                        onClick={create}
                        disabled={processing}
                        className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-60"
                    >
                        <Icon name="plus" className="size-3.5" /> Buat Backup Sekarang
                    </button>
                </div>
            </div>

            <div className="mt-3 overflow-hidden card">
                <table className="stack-table w-full text-xs">
                    <thead className="bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                        <tr>
                            <th className="px-3 py-2 text-left">Nama file</th>
                            <th className="px-3 py-2 text-left">Dibuat</th>
                            <th className="px-3 py-2 text-right">Ukuran</th>
                            <th className="px-3 py-2 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {backups.length === 0 && (
                            <tr>
                                <td colSpan={4} className="px-3 py-6 text-center text-slate-400">
                                    Belum ada file backup.
                                </td>
                            </tr>
                        )}
                        {backups.map((backup) => (
                            <tr key={backup.name}>
                                <td className="stack-title px-3 py-2 font-mono text-[11px] text-slate-700">
                                    {backup.name}
                                </td>
                                <td data-label="Dibuat" className="px-3 py-2 tabular-nums text-slate-600">
                                    {backup.created_at}
                                </td>
                                <td data-label="Ukuran" className="px-3 py-2 text-right tabular-nums text-slate-600">
                                    {backup.size_label}
                                </td>
                                <td className="stack-actions px-3 py-2 text-right">
                                    <a
                                        href={`/backups/${backup.name}`}
                                        className="inline-flex h-7 items-center gap-1.5 rounded-md border border-slate-200 px-2 text-[11px] font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                                    >
                                        <Icon name="download" className="size-3.5" /> Unduh
                                    </a>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </AppLayout>
    );
}
