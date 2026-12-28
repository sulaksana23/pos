import { Head, Link } from '@inertiajs/react';
import { useEffect } from 'react';

import Icon from '../../components/Icon';
import { rupiah } from '../../lib/format';

type Row = { name: string; qty: string; price?: number; subtotal?: number; expires_at?: string | null };
type PrintedDocument = {
    title: string;
    code: string;
    details: [string, string][];
    rows: Row[];
    total: number | null;
    note: string | null;
    signatures: [string, string];
    back_url: string;
};
type Contact = { name: string; address: string | null; phone: string | null };

export default function Print({
    document: sheet,
    store,
    supplier,
}: {
    document: PrintedDocument;
    store: Contact;
    supplier: Contact;
}) {
    useEffect(() => {
        const timer = window.setTimeout(() => window.print(), 300);
        return () => window.clearTimeout(timer);
    }, []);

    const hasPrice = sheet.rows.some((row) => row.price !== undefined);
    const hasSubtotal = sheet.rows.some((row) => row.subtotal !== undefined);
    const hasExpiry = sheet.rows.some((row) => row.expires_at);
    const columns = 2 + Number(hasPrice) + Number(hasExpiry);
    const cell = 'border border-slate-300 px-2 py-1.5';

    return (
        <div className="min-h-screen bg-slate-100 py-6 text-slate-900 print:bg-white print:py-0">
            <Head title={`${sheet.title} ${sheet.code}`} />

            <div className="mx-auto mb-4 flex max-w-[210mm] justify-end gap-2 px-4 print:hidden">
                <Link href={sheet.back_url} className="btn-secondary">
                    Kembali
                </Link>
                <button type="button" onClick={() => window.print()} className="btn-primary">
                    <Icon name="printer" className="size-3.5" /> Cetak
                </button>
            </div>

            <div className="mx-auto max-w-[210mm] bg-white p-8 text-xs shadow print:p-0 print:shadow-none">
                <div className="flex justify-between gap-6 border-b-2 border-slate-800 pb-3">
                    <div>
                        <p className="text-base font-bold">{store.name}</p>
                        {store.address && <p>{store.address}</p>}
                        {store.phone && <p>{store.phone}</p>}
                    </div>
                    <div className="text-right">
                        <h1 className="text-base font-bold">{sheet.title}</h1>
                        <p className="font-mono text-sm">{sheet.code}</p>
                    </div>
                </div>

                <div className="mt-4 flex justify-between gap-6">
                    <div>
                        <p className="text-slate-500">Supplier</p>
                        <p className="font-semibold">{supplier.name}</p>
                        {supplier.address && <p>{supplier.address}</p>}
                        {supplier.phone && <p>{supplier.phone}</p>}
                    </div>
                    <dl className="grid h-fit grid-cols-[auto_auto] gap-x-4 gap-y-0.5">
                        {sheet.details.map(([label, value]) => (
                            <div key={label} className="contents">
                                <dt className="text-slate-500">{label}</dt>
                                <dd className="text-right font-medium">{value}</dd>
                            </div>
                        ))}
                    </dl>
                </div>

                <table className="mt-4 w-full border-collapse">
                    <thead>
                        <tr className="bg-slate-100 text-left">
                            <th className={cell}>Barang</th>
                            <th className={`${cell} text-right`}>Jumlah</th>
                            {hasPrice && <th className={`${cell} text-right`}>Harga</th>}
                            {hasExpiry && <th className={cell}>Kedaluwarsa</th>}
                            {hasSubtotal && <th className={`${cell} text-right`}>Subtotal</th>}
                        </tr>
                    </thead>
                    <tbody>
                        {sheet.rows.map((row, index) => (
                            <tr key={index} className="break-inside-avoid">
                                <td className={cell}>{row.name}</td>
                                <td className={`${cell} text-right tabular-nums`}>{row.qty}</td>
                                {hasPrice && (
                                    <td className={`${cell} text-right tabular-nums`}>{rupiah(row.price ?? 0)}</td>
                                )}
                                {hasExpiry && <td className={cell}>{row.expires_at ?? '-'}</td>}
                                {hasSubtotal && (
                                    <td className={`${cell} text-right tabular-nums`}>{rupiah(row.subtotal ?? 0)}</td>
                                )}
                            </tr>
                        ))}
                    </tbody>
                    {sheet.total !== null && (
                        <tfoot>
                            <tr className="font-bold">
                                <td colSpan={columns} className={`${cell} text-right`}>
                                    Total
                                </td>
                                <td className={`${cell} text-right tabular-nums`}>{rupiah(sheet.total)}</td>
                            </tr>
                        </tfoot>
                    )}
                </table>

                {sheet.note && <p className="mt-3">Catatan: {sheet.note}</p>}

                <div className="mt-10 grid break-inside-avoid grid-cols-2 gap-10 text-center">
                    {sheet.signatures.map((name) => (
                        <div key={name}>
                            <p>{name}</p>
                            <div className="mx-auto mt-16 w-40 border-t border-slate-500" />
                        </div>
                    ))}
                </div>
            </div>
        </div>
    );
}
