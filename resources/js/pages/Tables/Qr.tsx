import { Head, Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import Icon from '../../components/Icon';

const steps = ['Scan QR', 'Pilih menu & kirim', 'Bayar di kasir'];

export default function Qr({
    table,
    orderUrl,
    qrSvg,
    storeName,
    storeAddress,
    storePhone,
}: {
    table: { id: number; number: string; label: string; is_active: boolean };
    orderUrl: string;
    qrSvg: string;
    storeName: string;
    storeAddress: string;
    storePhone: string;
}) {
    const [copied, setCopied] = useState(false);
    const [lanExample, setLanExample] = useState('http://192.168.x.x:8000');

    useEffect(() => {
        setLanExample(`http://192.168.x.x:${window.location.port || 80}`);
    }, []);

    function copyOrderLink() {
        const done = () => {
            setCopied(true);
            window.setTimeout(() => setCopied(false), 2500);
        };

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard
                .writeText(orderUrl)
                .then(done)
                .catch(() => window.prompt('Salin link pesanan:', orderUrl));
            return;
        }

        const input = document.createElement('textarea');
        input.value = orderUrl;
        document.body.appendChild(input);
        input.select();

        try {
            document.execCommand('copy');
            done();
        } catch {
            window.prompt('Salin link pesanan:', orderUrl);
        }

        document.body.removeChild(input);
    }

    const contact = [storeAddress, storePhone].filter((part) => part.trim() !== '').join(' · ');

    return (
        <>
            <Head title={`QR Meja ${table.number} — ${storeName}`} />

            <div className="qr-page min-h-screen bg-slate-100 font-sans text-slate-900 antialiased">
                <div className="mx-auto flex min-h-screen max-w-md flex-col items-center justify-center gap-4 px-4 py-8">
                    <div className="flex w-full flex-wrap items-center justify-center gap-2 print:hidden">
                        <button
                            type="button"
                            onClick={() => window.print()}
                            className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-cyan-600 px-3.5 text-xs font-semibold text-white transition hover:bg-cyan-700"
                        >
                            <Icon name="printer" className="h-3.5 w-3.5" /> Cetak QR
                        </button>
                        <button
                            type="button"
                            onClick={copyOrderLink}
                            className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                        >
                            <Icon name="receipt" className="h-3.5 w-3.5" /> Salin Link
                        </button>
                        <Link
                            href="/tables"
                            className="inline-flex h-9 items-center rounded-lg border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                        >
                            Kembali
                        </Link>
                    </div>

                    <div className="w-full overflow-hidden rounded-[26px] bg-white shadow-[0_24px_60px_-30px_rgba(15,23,42,0.35)] ring-1 ring-slate-200 print:shadow-none">
                        <div className="relative overflow-hidden bg-slate-900 px-6 pt-6 pb-7 text-center text-white">
                            <div className="pointer-events-none absolute -top-14 -left-10 h-32 w-32 rounded-full bg-cyan-500/25 blur-2xl" />
                            <div className="pointer-events-none absolute -right-8 -bottom-16 h-36 w-36 rounded-full bg-cyan-400/15 blur-2xl" />

                            <div className="relative flex items-center justify-center gap-2.5">
                                <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-cyan-400 text-slate-900 shadow-lg shadow-cyan-500/20">
                                    <Icon name="cart" className="h-4 w-4" />
                                </span>
                                <div className="min-w-0 text-left leading-tight">
                                    <p className="max-w-[220px] truncate text-[13px] font-semibold tracking-tight">
                                        {storeName}
                                    </p>
                                    <p className="text-[9px] font-semibold tracking-[0.22em] text-cyan-300 uppercase">
                                        Pesan Mandiri
                                    </p>
                                </div>
                            </div>

                            <div className="relative mt-6">
                                <p className="text-[10px] font-semibold tracking-[0.34em] text-cyan-300 uppercase">
                                    Meja
                                </p>
                                <p className="mt-0.5 text-[56px] leading-none font-black tracking-tight">
                                    {table.number}
                                </p>
                            </div>
                            <p className="relative mt-3 text-[11px] leading-relaxed text-slate-300">
                                Scan QR untuk lihat menu &amp; pesan langsung dari meja.
                            </p>
                        </div>

                        <div className="px-6 pt-6 pb-6 text-center">
                            <div className="relative mx-auto w-[248px] max-w-full rounded-3xl border border-slate-200 bg-white p-4 shadow-[0_10px_30px_-18px_rgba(8,145,178,0.45)] print:shadow-none">
                                <span className="pointer-events-none absolute top-2 left-2 h-5 w-5 rounded-tl-lg border-t-[3px] border-l-[3px] border-cyan-500" />
                                <span className="pointer-events-none absolute top-2 right-2 h-5 w-5 rounded-tr-lg border-t-[3px] border-r-[3px] border-cyan-500" />
                                <span className="pointer-events-none absolute bottom-2 left-2 h-5 w-5 rounded-bl-lg border-b-[3px] border-l-[3px] border-cyan-500" />
                                <span className="pointer-events-none absolute right-2 bottom-2 h-5 w-5 rounded-br-lg border-r-[3px] border-b-[3px] border-cyan-500" />
                                <div
                                    className="[&>svg]:mx-auto [&>svg]:block [&>svg]:h-auto [&>svg]:w-full"
                                    dangerouslySetInnerHTML={{ __html: qrSvg }}
                                />
                            </div>

                            <div className="mt-5 grid grid-cols-3 gap-2">
                                {steps.map((step, index) => (
                                    <div
                                        key={step}
                                        className="rounded-xl bg-slate-50 px-1.5 py-2.5 ring-1 ring-slate-100"
                                    >
                                        <span className="mx-auto flex h-6 w-6 items-center justify-center rounded-full bg-cyan-600 text-[11px] font-bold text-white">
                                            {index + 1}
                                        </span>
                                        <p className="mt-1.5 text-[10px] leading-tight font-semibold text-slate-600">
                                            {step}
                                        </p>
                                    </div>
                                ))}
                            </div>

                            <div className="mt-4 rounded-xl bg-slate-50 px-3 py-2 ring-1 ring-slate-100">
                                <p className="text-[9px] font-semibold tracking-[0.18em] text-slate-400 uppercase">
                                    Link pesanan
                                </p>
                                <p className="mt-0.5 font-mono text-[10px] leading-snug break-all text-slate-500">
                                    {orderUrl}
                                </p>
                            </div>

                            {!table.is_active && (
                                <p className="mt-3 rounded-xl bg-amber-50 px-3 py-2 text-[11px] font-medium text-amber-700 ring-1 ring-amber-100">
                                    Meja ini sedang nonaktif — aktifkan dulu agar QR bisa dipakai.
                                </p>
                            )}
                        </div>

                        <div className="border-t border-slate-100 bg-slate-50/70 px-6 py-3.5 text-center">
                            {contact !== '' && <p className="text-[10px] font-medium text-slate-500">{contact}</p>}
                            <p className="mt-0.5 text-[10px] text-slate-400">
                                Pesanan langsung masuk ke kasir &amp; dapur.
                            </p>
                        </div>
                    </div>

                    <p className="max-w-sm text-center text-[10px] leading-relaxed text-slate-400 print:hidden">
                        Alamat QR mengikuti alamat yang sedang dibuka. Untuk scan dari HP pelanggan, buka halaman ini
                        lewat IP LAN server (mis. <span className="font-mono">{lanExample}</span>), bukan{' '}
                        <span className="font-mono">localhost</span>.
                    </p>
                    {copied && <span className="text-[11px] font-semibold text-emerald-600">Link tersalin!</span>}
                </div>
            </div>
        </>
    );
}
