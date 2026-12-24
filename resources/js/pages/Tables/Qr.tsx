import { Head } from '@inertiajs/react';
import { useEffect } from 'react';

import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';

export default function Qr({
    table,
    orderUrl,
    qrSvg,
    storeName,
}: {
    table: { id: number; number: string; label: string };
    orderUrl: string;
    qrSvg: string;
    storeName: string;
}) {
    useEffect(() => {
        document.title = `QR ${table.label}`;
    }, [table.label]);

    return (
        <AppLayout title="QR Meja">
            <Head title={`QR ${table.label}`} />

            <div className="mx-auto max-w-sm rounded-xl border border-slate-200 bg-white p-5 text-center">
                <p className="text-[10px] font-semibold tracking-[0.2em] text-slate-400 uppercase">{storeName}</p>
                <h2 className="mt-1 text-lg font-semibold text-slate-900">{table.label}</h2>
                <p className="mt-0.5 text-xs text-slate-500">Pindai untuk pesan & bayar mandiri dari meja.</p>

                <div
                    className="mx-auto mt-4 w-56 [&_svg]:h-auto [&_svg]:w-full"
                    dangerouslySetInnerHTML={{ __html: qrSvg }}
                />

                <p className="mt-3 text-[11px] break-all text-slate-500">{orderUrl}</p>

                <div className="mt-4 flex justify-center gap-2 print:hidden">
                    <button
                        type="button"
                        onClick={() => window.print()}
                        className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-3.5 text-xs font-semibold text-white hover:bg-cyan-700"
                    >
                        <Icon name="printer" className="h-3.5 w-3.5" /> Cetak QR
                    </button>
                </div>
            </div>
        </AppLayout>
    );
}
