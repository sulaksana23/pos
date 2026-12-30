import { rupiah } from '../../lib/format';
import type { Queued } from '../../lib/kasir';

/** Sales saved on this device that still wait for the server. */
export default function OfflineQueue({
    online,
    queued,
    open,
    syncing,
    onToggle,
    onSync,
    onReopen,
    onDelete,
}: {
    online: boolean;
    queued: Queued[];
    open: boolean;
    syncing: boolean;
    onToggle: () => void;
    onSync: () => void;
    onReopen: (entry: Queued) => void;
    onDelete: (entry: Queued) => void;
}) {
    return (
        <div
            role="status"
            className="mb-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900"
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="font-medium">
                    {!online && 'Tidak ada jaringan. '}
                    {queued.length > 0
                        ? `${queued.length} penjualan menunggu dikirim.`
                        : 'Penjualan akan disimpan di perangkat ini dulu.'}
                </p>
                {queued.length > 0 && (
                    <div className="flex gap-1.5">
                        <button
                            type="button"
                            onClick={onToggle}
                            className="h-7 rounded-md border border-amber-300 bg-white px-2.5 text-[11px] font-semibold text-amber-900 hover:bg-amber-100"
                        >
                            {open ? 'Tutup' : 'Lihat'}
                        </button>
                        <button
                            type="button"
                            onClick={onSync}
                            disabled={syncing}
                            className="h-7 rounded-md bg-cyan-600 px-2.5 text-[11px] font-semibold text-white hover:bg-cyan-700 disabled:opacity-50"
                        >
                            {syncing ? 'Mengirim...' : 'Kirim sekarang'}
                        </button>
                    </div>
                )}
            </div>
            {open && queued.length > 0 && (
                <ul className="mt-2 max-h-48 divide-y divide-amber-200/70 overflow-y-auto border-t border-amber-200/70">
                    {queued.map((entry) => (
                        <li
                            key={entry.sale.client_id}
                            className="flex flex-wrap items-center justify-between gap-2 py-2"
                        >
                            <div className="min-w-0">
                                <p>
                                    <span className="font-mono">{entry.receiptNo}</span> · {entry.date} ·{' '}
                                    <span className="font-semibold tabular-nums">
                                        {rupiah(entry.sale.expected_total)}
                                    </span>
                                </p>
                                {entry.error && <p className="text-[11px] text-rose-700">{entry.error}</p>}
                            </div>
                            <div className="flex gap-1.5">
                                <button
                                    type="button"
                                    onClick={() => onReopen(entry)}
                                    disabled={syncing}
                                    className="h-7 rounded-md border border-amber-300 bg-white px-2.5 text-[11px] font-semibold text-amber-900 hover:bg-amber-100 disabled:opacity-50"
                                >
                                    Perbaiki
                                </button>
                                <button
                                    type="button"
                                    onClick={() => onDelete(entry)}
                                    disabled={syncing}
                                    className="h-7 rounded-md border border-rose-200 bg-white px-2.5 text-[11px] font-semibold text-rose-700 hover:bg-rose-50 disabled:opacity-50"
                                >
                                    Hapus
                                </button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
