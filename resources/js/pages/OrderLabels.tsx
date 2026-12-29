import { Head } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import Icon from '../components/Icon';

type Label = { name: string; options: string | null; note: string | null; number: number; total: number };

const SIZES = {
    '58x40': { width: 58, height: 40 },
    '50x30': { width: 50, height: 30 },
    '40x30': { width: 40, height: 30 },
} as const;
type Size = keyof typeof SIZES;
const sizeKey = 'pos-label-size';

export default function OrderLabels({
    storeName,
    order,
    labels,
}: {
    storeName: string;
    order: { number: string; label: string; at: string };
    labels: Label[];
}) {
    const [size, setSize] = useState<Size>(() => {
        const saved = localStorage.getItem(sizeKey);
        return saved && saved in SIZES ? (saved as Size) : '58x40';
    });
    const { width, height } = SIZES[size];

    useEffect(() => {
        localStorage.setItem(sizeKey, size);
    }, [size]);

    useEffect(() => {
        const timer = window.setTimeout(() => window.print(), 400);
        return () => window.clearTimeout(timer);
    }, []);

    return (
        <div className="min-h-screen bg-slate-100 py-6 text-slate-900 print:bg-white print:p-0">
            <Head title={`Label ${order.number}`} />
            <style>{`@page { size: ${width}mm ${height}mm; margin: 0; } @media print { .order-label { break-after: page; box-shadow: none; margin: 0; } }`}</style>

            <div className="mb-4 flex flex-wrap items-center justify-center gap-2 print:hidden">
                <label className="text-xs text-slate-600">
                    Ukuran label{' '}
                    <select
                        value={size}
                        onChange={(event) => setSize(event.target.value as Size)}
                        className="field inline-block h-9 w-auto"
                    >
                        {Object.keys(SIZES).map((key) => (
                            <option key={key} value={key}>
                                {key.replace('x', ' × ')} mm
                            </option>
                        ))}
                    </select>
                </label>
                <button
                    type="button"
                    onClick={() => window.print()}
                    className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-3.5 text-xs font-semibold text-white hover:bg-cyan-700"
                >
                    <Icon name="printer" className="size-3.5" /> Cetak {labels.length} label
                </button>
            </div>

            <div className="flex flex-col items-center gap-3 print:block">
                {labels.map((label) => (
                    <div
                        key={label.number}
                        style={{ width: `${width}mm`, height: `${height}mm` }}
                        className="order-label flex flex-col overflow-hidden bg-white px-[2.5mm] py-[2mm] font-sans shadow"
                    >
                        <div className="flex justify-between text-[7pt] leading-tight text-slate-600">
                            <span className="truncate">{storeName}</span>
                            <span className="shrink-0 font-semibold">
                                {label.number}/{label.total}
                            </span>
                        </div>
                        <p className="mt-[1mm] text-[11pt] leading-tight font-bold">{label.name}</p>
                        {label.options && <p className="text-[8pt] leading-tight">{label.options}</p>}
                        {label.note && <p className="text-[8pt] leading-tight italic">“{label.note}”</p>}
                        <div className="mt-auto flex justify-between gap-1 text-[7pt] leading-tight text-slate-700">
                            <span className="truncate">{order.label}</span>
                            <span className="shrink-0">
                                {order.number.slice(-4)} · {order.at}
                            </span>
                        </div>
                    </div>
                ))}
                {labels.length === 0 && <p className="text-xs text-slate-500">Tidak ada barang untuk dilabeli.</p>}
            </div>
        </div>
    );
}
