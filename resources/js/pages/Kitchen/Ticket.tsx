import { Head, router } from '@inertiajs/react';
import { useEffect } from 'react';

import Icon from '../../components/Icon';

type KitchenItem = {
    id: number;
    product_name: string;
    qty: number;
    note: string | null;
    modifiers: string | null;
};
type TicketData = {
    id: number;
    ticket_no: string;
    label: string;
    order_type: string;
    table_number: string | null;
    customer_name: string | null;
    note: string | null;
    paid: boolean;
    created_at: string;
    age_minutes: number;
    items: KitchenItem[];
};

export default function Ticket({
    ticket,
    storeName,
    printerEnabled,
}: {
    ticket: TicketData;
    storeName: string;
    printerEnabled: boolean;
}) {
    useEffect(() => {
        const timer = window.setTimeout(() => window.print(), 300);
        return () => window.clearTimeout(timer);
    }, []);

    return (
        <div className="min-h-screen bg-slate-100 py-6 text-slate-900">
            <Head title={`Tiket ${ticket.ticket_no}`} />

            <div className="mx-auto w-[80mm] max-w-full bg-white p-3 font-mono text-[12px] shadow">
                <div className="text-center">
                    <p className="text-[10px] tracking-[0.2em] uppercase">{storeName}</p>
                    <p className="mt-1 text-sm font-bold">TIKET DAPUR</p>
                    <p className="text-[11px]">{ticket.ticket_no}</p>
                </div>

                <div className="mt-2 border-y border-dashed border-slate-400 py-1.5 text-[11px]">
                    <p>{ticket.label}</p>
                    <p className="text-slate-500">{ticket.created_at}</p>
                    <p className="font-semibold">{ticket.paid ? 'LUNAS' : 'BELUM BAYAR'}</p>
                </div>

                {ticket.note && (
                    <p className="mt-1.5 border border-slate-400 px-1.5 py-1 text-[11px]">Catatan: {ticket.note}</p>
                )}

                <ul className="mt-2 space-y-1">
                    {ticket.items.map((item) => (
                        <li key={item.id} className="border-b border-dashed border-slate-300 pb-1">
                            <div className="flex justify-between gap-2 font-semibold">
                                <span>{item.product_name}</span>
                                <span>{item.qty}×</span>
                            </div>
                            {item.modifiers && <p className="pl-2 text-[10px]">+ {item.modifiers}</p>}
                            {item.note && <p className="pl-2 text-[10px]">Catatan: {item.note}</p>}
                        </li>
                    ))}
                </ul>

                <h3 className="mt-3 text-center text-[10px] tracking-[0.2em] uppercase">Tiket Dapur</h3>
            </div>

            <div className="mt-4 flex justify-center gap-2 print:hidden">
                <button
                    type="button"
                    onClick={() => window.print()}
                    className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-3.5 text-xs font-semibold text-white hover:bg-cyan-700"
                >
                    <Icon name="printer" className="h-3.5 w-3.5" /> Cetak
                </button>
                {printerEnabled && (
                    <button
                        type="button"
                        onClick={() => router.post(`/kitchen/${ticket.id}/print-thermal`, {}, { preserveScroll: true })}
                        className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-600 hover:border-cyan-300 hover:text-cyan-700"
                    >
                        <Icon name="printer" className="h-3.5 w-3.5" /> Cetak ke Printer
                    </button>
                )}
            </div>
        </div>
    );
}
