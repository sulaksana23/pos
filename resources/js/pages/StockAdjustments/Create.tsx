import { Head, Link, router } from '@inertiajs/react';
import { useRef, useState } from 'react';

import Icon from '../../components/Icon';
import AppLayout from '../../layouts/AppLayout';

type ProductOption = { id: number; sku: string; name: string; stock: number };
type ReasonOption = { value: string; label: string };

export default function Create({ products, reasons }: { products: ProductOption[]; reasons: ReasonOption[] }) {
    const [productId, setProductId] = useState('');
    const [mode, setMode] = useState<'add' | 'subtract' | 'set'>('add');
    const [qty, setQty] = useState('');
    const [reason, setReason] = useState(reasons[0]?.value ?? 'stock_opname');
    const [note, setNote] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const [importErrors, setImportErrors] = useState<Record<string, string>>({});
    const [importing, setImporting] = useState(false);
    const fileRef = useRef<HTMLInputElement>(null);
    const selected = products.find((product) => String(product.id) === productId);
    const amount = Number(qty) || 0;
    const preview =
        selected === undefined
            ? null
            : mode === 'add'
              ? selected.stock + amount
              : mode === 'subtract'
                ? selected.stock - amount
                : amount;

    function submit(event: React.FormEvent) {
        event.preventDefault();
        setProcessing(true);
        router.post(
            '/stock-adjustments',
            {
                product_id: Number(productId),
                mode,
                qty: amount,
                reason,
                note: note || null,
            },
            {
                onError: (bag: Record<string, string>) => setErrors(bag),
                onFinish: () => setProcessing(false),
            },
        );
    }

    function submitImport(event: React.FormEvent) {
        event.preventDefault();
        const file = fileRef.current?.files?.[0];

        if (!file) {
            return;
        }

        setImporting(true);
        router.post(
            '/stock-adjustments/import',
            { file },
            {
                forceFormData: true,
                preserveScroll: true,
                onError: (bag: Record<string, string>) => setImportErrors(bag),
                onSuccess: () => {
                    setImportErrors({});
                    if (fileRef.current) {
                        fileRef.current.value = '';
                    }
                },
                onFinish: () => setImporting(false),
            },
        );
    }

    return (
        <AppLayout title="Sesuaikan Stok">
            <Head title="Sesuaikan Stok" />

            <div className="flex items-center gap-2">
                <Link
                    href="/stock-adjustments"
                    className="flex size-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition hover:text-cyan-600"
                >
                    <Icon name="arrow-left" className="size-4" />
                </Link>
                <h2 className="text-[15px] font-semibold tracking-tight text-slate-900">Sesuaikan Stok</h2>
            </div>

            <div className="mt-3 grid gap-3 lg:grid-cols-[1fr_360px]">
                <form onSubmit={submit} className="card p-3">
                    <h3 className="text-[13px] font-semibold text-slate-800">Penyesuaian Manual</h3>

                    <div className="mt-2 space-y-2">
                        <div>
                            <label htmlFor="product_id" className="field-label">
                                Produk
                            </label>
                            <select
                                id="product_id"
                                value={productId}
                                onChange={(event) => setProductId(event.target.value)}
                                className="field"
                                required
                            >
                                <option value="">Pilih produk</option>
                                {products.map((product) => (
                                    <option key={product.id} value={product.id}>
                                        {product.name} ({product.sku}) — stok {product.stock}
                                    </option>
                                ))}
                            </select>
                            {errors.product_id && <p className="field-error">{errors.product_id}</p>}
                        </div>

                        <div className="grid gap-2 sm:grid-cols-3">
                            <div>
                                <label htmlFor="mode" className="field-label">
                                    Mode
                                </label>
                                <select
                                    id="mode"
                                    value={mode}
                                    onChange={(event) => setMode(event.target.value as 'add' | 'subtract' | 'set')}
                                    className="field"
                                >
                                    <option value="add">Tambah (+)</option>
                                    <option value="subtract">Kurangi (-)</option>
                                    <option value="set">Setel (=)</option>
                                </select>
                                {errors.mode && <p className="field-error">{errors.mode}</p>}
                            </div>
                            <div>
                                <label htmlFor="qty" className="field-label">
                                    Jumlah
                                </label>
                                <input
                                    id="qty"
                                    type="number"
                                    min={0}
                                    max={1000000}
                                    value={qty}
                                    onChange={(event) => setQty(event.target.value)}
                                    className={`field tabular-nums`}
                                    required
                                />
                                {errors.qty && <p className="field-error">{errors.qty}</p>}
                            </div>
                            <div>
                                <label htmlFor="reason" className="field-label">
                                    Alasan
                                </label>
                                <select
                                    id="reason"
                                    value={reason}
                                    onChange={(event) => setReason(event.target.value)}
                                    className="field"
                                >
                                    {reasons.map((option) => (
                                        <option key={option.value} value={option.value}>
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                                {errors.reason && <p className="field-error">{errors.reason}</p>}
                            </div>
                        </div>

                        <div>
                            <label htmlFor="note" className="field-label">
                                Catatan
                            </label>
                            <input
                                id="note"
                                type="text"
                                value={note}
                                onChange={(event) => setNote(event.target.value)}
                                className="field"
                            />
                            {errors.note && <p className="field-error">{errors.note}</p>}
                        </div>

                        {selected && preview !== null && (
                            <p className="rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600">
                                Stok {selected.name}:{' '}
                                <span className="font-semibold tabular-nums">{selected.stock}</span> →{' '}
                                <span
                                    className={`font-semibold tabular-nums ${preview < 0 ? 'text-rose-600' : 'text-slate-900'}`}
                                >
                                    {preview}
                                </span>
                            </p>
                        )}
                    </div>

                    <button
                        type="submit"
                        disabled={processing}
                        className="mt-3 inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-3 text-xs font-semibold text-white transition hover:bg-cyan-700 disabled:opacity-60"
                    >
                        <Icon name="check" className="size-3.5" /> Simpan Penyesuaian
                    </button>
                </form>

                <form onSubmit={submitImport} className="h-fit card p-3">
                    <h3 className="text-[13px] font-semibold text-slate-800">Impor Stok Massal</h3>
                    <p className="mt-1 text-[11px] text-slate-500">
                        Unggah CSV berisi kolom <code>sku</code> dan <code>stok</code>. Unduh{' '}
                        <a href="/stock-adjustments/export" className="font-medium text-cyan-700 underline">
                            template CSV
                        </a>{' '}
                        dari daftar produk.
                    </p>

                    <div className="mt-2">
                        <label htmlFor="file" className="field-label">
                            File CSV (maks 2 MB)
                        </label>
                        <input
                            ref={fileRef}
                            id="file"
                            type="file"
                            accept=".csv,.txt,text/csv,text/plain"
                            className="block w-full text-xs text-slate-600 file:mr-2 file:h-8 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:text-xs file:font-semibold file:text-slate-700 hover:file:bg-slate-200"
                            required
                        />
                        {importErrors.file && <p className="field-error">{importErrors.file}</p>}
                    </div>

                    <button
                        type="submit"
                        disabled={importing}
                        className="mt-3 inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-60"
                    >
                        <Icon name="download" className="size-3.5" /> Impor Sekarang
                    </button>
                </form>
            </div>
        </AppLayout>
    );
}
