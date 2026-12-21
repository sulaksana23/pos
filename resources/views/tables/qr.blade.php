<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>QR Meja {{ $table->number }} — {{ $storeName }}</title>

        <link rel="icon" href="/favicon.ico" sizes="any">

        @fonts
        @vite(['resources/css/app.css'])

        <style>
            html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }

            @media print {
                .no-print { display: none !important; }
                body { background: #fff !important; }
                .print-card { box-shadow: none !important; }
                .qr-frame { box-shadow: none !important; }
                @page { margin: 10mm; }
            }
        </style>
    </head>
    <body class="min-h-screen bg-slate-100 font-sans text-slate-900 antialiased">
        <div class="mx-auto flex min-h-screen max-w-md flex-col items-center justify-center gap-4 px-4 py-8">
            {{-- Toolbar (tidak ikut tercetak) --}}
            <div class="no-print flex w-full flex-wrap items-center justify-center gap-2">
                <button type="button" onclick="window.print()" class="btn btn-primary">
                    <x-icon name="printer" /> Cetak QR
                </button>
                <button type="button" onclick="copyOrderLink()" class="btn btn-ghost">
                    <x-icon name="document-text" /> Salin Link
                </button>
                <a href="{{ route('tables.index') }}" class="btn btn-ghost">Kembali</a>
            </div>

            {{-- Kartu QR meja (siap cetak) --}}
            <div class="print-card w-full overflow-hidden rounded-[26px] bg-white shadow-[0_24px_60px_-30px_rgba(15,23,42,0.35)] ring-1 ring-slate-200">
                <div class="relative overflow-hidden bg-slate-900 px-6 pb-7 pt-6 text-center text-white">
                    <div class="pointer-events-none absolute -left-10 -top-14 h-32 w-32 rounded-full bg-cyan-500/25 blur-2xl"></div>
                    <div class="pointer-events-none absolute -right-8 -bottom-16 h-36 w-36 rounded-full bg-cyan-400/15 blur-2xl"></div>

                    <div class="relative flex items-center justify-center gap-2.5">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-cyan-400 text-slate-900 shadow-lg shadow-cyan-500/20">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-4 w-4" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 0 0-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 0 0-16.526-1.417M7.5 14.25 5.106 5.272M6 20.25a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Zm12.75 0a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z" />
                            </svg>
                        </span>
                        <div class="min-w-0 text-left leading-tight">
                            <p class="max-w-[220px] truncate text-[13px] font-semibold tracking-tight">{{ $storeName }}</p>
                            <p class="text-[9px] font-semibold uppercase tracking-[0.22em] text-cyan-300">Pesan Mandiri</p>
                        </div>
                    </div>

                    <div class="relative mt-6">
                        <p class="text-[10px] font-semibold uppercase tracking-[0.34em] text-cyan-300">Meja</p>
                        <p class="mt-0.5 text-[56px] font-black leading-none tracking-tight">{{ $table->number }}</p>
                    </div>
                    <p class="relative mt-3 text-[11px] leading-relaxed text-slate-300">
                        Scan QR untuk lihat menu &amp; pesan langsung dari meja.
                    </p>
                </div>

                <div class="px-6 pb-6 pt-6 text-center">
                    {{-- Kode QR dengan aksen sudut scan --}}
                    <div class="qr-frame relative mx-auto w-[248px] max-w-full rounded-3xl border border-slate-200 bg-white p-4 shadow-[0_10px_30px_-18px_rgba(8,145,178,0.45)]">
                        <span class="pointer-events-none absolute left-2 top-2 h-5 w-5 rounded-tl-lg border-l-[3px] border-t-[3px] border-cyan-500"></span>
                        <span class="pointer-events-none absolute right-2 top-2 h-5 w-5 rounded-tr-lg border-r-[3px] border-t-[3px] border-cyan-500"></span>
                        <span class="pointer-events-none absolute bottom-2 left-2 h-5 w-5 rounded-bl-lg border-b-[3px] border-l-[3px] border-cyan-500"></span>
                        <span class="pointer-events-none absolute bottom-2 right-2 h-5 w-5 rounded-br-lg border-b-[3px] border-r-[3px] border-cyan-500"></span>
                        <div class="[&>svg]:mx-auto [&>svg]:block [&>svg]:h-auto [&>svg]:w-full">{!! $qrSvg !!}</div>
                    </div>

                    {{-- Langkah pemakaian --}}
                    <div class="mt-5 grid grid-cols-3 gap-2">
                        <div class="rounded-xl bg-slate-50 px-1.5 py-2.5 ring-1 ring-slate-100">
                            <span class="mx-auto flex h-6 w-6 items-center justify-center rounded-full bg-cyan-600 text-[11px] font-bold text-white">1</span>
                            <p class="mt-1.5 text-[10px] font-semibold leading-tight text-slate-600">Scan QR</p>
                        </div>
                        <div class="rounded-xl bg-slate-50 px-1.5 py-2.5 ring-1 ring-slate-100">
                            <span class="mx-auto flex h-6 w-6 items-center justify-center rounded-full bg-cyan-600 text-[11px] font-bold text-white">2</span>
                            <p class="mt-1.5 text-[10px] font-semibold leading-tight text-slate-600">Pilih menu &amp; kirim</p>
                        </div>
                        <div class="rounded-xl bg-slate-50 px-1.5 py-2.5 ring-1 ring-slate-100">
                            <span class="mx-auto flex h-6 w-6 items-center justify-center rounded-full bg-cyan-600 text-[11px] font-bold text-white">3</span>
                            <p class="mt-1.5 text-[10px] font-semibold leading-tight text-slate-600">Bayar di kasir</p>
                        </div>
                    </div>

                    {{-- Link pesanan (bisa diketik manual) --}}
                    <div class="mt-4 rounded-xl bg-slate-50 px-3 py-2 ring-1 ring-slate-100">
                        <p class="text-[9px] font-semibold uppercase tracking-[0.18em] text-slate-400">Link pesanan</p>
                        <p class="mt-0.5 break-all font-mono text-[10px] leading-snug text-slate-500">{{ $orderUrl }}</p>
                    </div>

                    @if (! $table->is_active)
                        <p class="mt-3 rounded-xl bg-amber-50 px-3 py-2 text-[11px] font-medium text-amber-700 ring-1 ring-amber-100">
                            Meja ini sedang nonaktif — aktifkan dulu agar QR bisa dipakai.
                        </p>
                    @endif
                </div>

                <div class="border-t border-slate-100 bg-slate-50/70 px-6 py-3.5 text-center">
                    @if ($storeAddress !== '' || $storePhone !== '')
                        <p class="text-[10px] font-medium text-slate-500">
                            {{ $storeAddress }}@if ($storeAddress !== '' && $storePhone !== '') · @endif{{ $storePhone }}
                        </p>
                    @endif
                    <p class="mt-0.5 text-[10px] text-slate-400">Pesanan langsung masuk ke kasir &amp; dapur.</p>
                </div>
            </div>

            <p class="no-print max-w-sm text-center text-[10px] leading-relaxed text-slate-400">
                Alamat QR mengikuti alamat yang sedang dibuka. Untuk scan dari HP pelanggan,
                buka halaman ini lewat IP LAN server (mis. <span class="font-mono">http://192.168.x.x:8081</span>), bukan <span class="font-mono">localhost</span>.
            </p>
            <span id="copy-status" class="no-print text-[11px] font-semibold text-emerald-600"></span>
        </div>

        <script>
            function copyOrderLink() {
                const link = @json($orderUrl);
                const status = document.getElementById('copy-status');

                const done = () => {
                    status.textContent = 'Link tersalin!';
                    window.setTimeout(() => { status.textContent = ''; }, 2500);
                };

                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(link).then(done).catch(() => window.prompt('Salin link pesanan:', link));
                    return;
                }

                const input = document.createElement('textarea');
                input.value = link;
                document.body.appendChild(input);
                input.select();

                try {
                    document.execCommand('copy');
                    done();
                } catch (error) {
                    window.prompt('Salin link pesanan:', link);
                }

                document.body.removeChild(input);
            }
        </script>
    </body>
</html>
