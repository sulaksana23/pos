import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

import Icon from '../../components/Icon';
import Pagination from '../../components/Pagination';
import AppLayout from '../../layouts/AppLayout';
import type { Paginator } from '../../types';

type LogRow = {
    id: number;
    created_at: string;
    user: string | null;
    action: string;
    action_label: string;
    description: string;
    subject_type: string | null;
    subject_id: number | null;
    ip_address: string | null;
    properties: Record<string, unknown> | null;
};

export default function Index({
    logs,
    actions,
    users,
    filters,
}: {
    logs: Paginator<LogRow>;
    actions: { value: string; label: string }[];
    users: { id: number; name: string }[];
    filters: { action: string | null; user_id: number | null; from: string | null; to: string | null };
}) {
    const [action, setAction] = useState(filters.action ?? '');
    const [userId, setUserId] = useState(filters.user_id ? String(filters.user_id) : '');
    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to ?? '');

    function apply(event: React.FormEvent) {
        event.preventDefault();
        router.get(
            '/activity-logs',
            Object.fromEntries(
                Object.entries({ action, user_id: userId, from, to }).filter(([, value]) => value !== ''),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    return (
        <AppLayout title="Audit Log">
            <Head title="Audit Log" />

            <div className="flex flex-wrap items-center justify-between gap-2.5">
                <div>
                    <h2 className="page-title max-md:hidden">
                        <span className="page-icon">
                            <Icon name="document-text" className="size-4" />
                        </span>
                        Audit Log
                    </h2>
                    <p className="page-subtitle">
                        Jejak aksi sensitif: void, retur, tukar, harga, pengguna, dan backup.
                    </p>
                </div>
                <span className="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-medium text-slate-500">
                    {logs.total} catatan
                </span>
            </div>

            <form onSubmit={apply} className="mt-3 flex flex-wrap items-end gap-2 card p-3">
                <div>
                    <label htmlFor="action" className="field-label">
                        Aksi
                    </label>
                    <select
                        id="action"
                        value={action}
                        onChange={(event) => setAction(event.target.value)}
                        className={`field w-48`}
                    >
                        <option value="">Semua aksi</option>
                        {actions.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </select>
                </div>
                <div>
                    <label htmlFor="user_id" className="field-label">
                        Pengguna
                    </label>
                    <select
                        id="user_id"
                        value={userId}
                        onChange={(event) => setUserId(event.target.value)}
                        className={`field w-40`}
                    >
                        <option value="">Semua</option>
                        {users.map((user) => (
                            <option key={user.id} value={user.id}>
                                {user.name}
                            </option>
                        ))}
                    </select>
                </div>
                <div>
                    <label htmlFor="from" className="field-label">
                        Dari
                    </label>
                    <input
                        id="from"
                        type="date"
                        value={from}
                        onChange={(event) => setFrom(event.target.value)}
                        className={`field tabular-nums`}
                    />
                </div>
                <div>
                    <label htmlFor="to" className="field-label">
                        Sampai
                    </label>
                    <input
                        id="to"
                        type="date"
                        value={to}
                        onChange={(event) => setTo(event.target.value)}
                        className={`field tabular-nums`}
                    />
                </div>
                <button
                    type="submit"
                    className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                >
                    <Icon name="filter" className="size-3.5" /> Terapkan
                </button>
            </form>

            <div className="mt-3 overflow-hidden card">
                <table className="stack-table w-full text-xs">
                    <thead className="bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                        <tr>
                            <th className="px-3 py-2 text-left">Waktu</th>
                            <th className="px-3 py-2 text-left">Pengguna</th>
                            <th className="px-3 py-2 text-left">Aksi</th>
                            <th className="px-3 py-2 text-left">Keterangan</th>
                            <th className="px-3 py-2 text-left">IP</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {logs.data.length === 0 && (
                            <tr>
                                <td colSpan={5} className="px-3 py-6 text-center text-slate-400">
                                    Belum ada catatan audit.
                                </td>
                            </tr>
                        )}
                        {logs.data.map((log) => (
                            <tr key={log.id}>
                                <td
                                    data-label="Waktu"
                                    className="whitespace-nowrap px-3 py-2 tabular-nums text-slate-500"
                                >
                                    {log.created_at}
                                </td>
                                <td data-label="Pengguna" className="px-3 py-2 text-slate-700">
                                    {log.user ?? 'Sistem'}
                                </td>
                                <td data-label="Aksi" className="px-3 py-2">
                                    <span className="rounded-full border border-slate-200 bg-slate-50 px-2 py-0.5 text-[10px] font-semibold text-slate-600">
                                        {log.action_label}
                                    </span>
                                </td>
                                <td className="stack-title px-3 py-2 text-slate-700">{log.description}</td>
                                <td data-label="IP" className="px-3 py-2 text-slate-400">
                                    {log.ip_address ?? '-'}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <Pagination links={logs.links} />
        </AppLayout>
    );
}
