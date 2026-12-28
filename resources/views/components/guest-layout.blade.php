<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ \App\Models\Setting::storeName() }}</title>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="manifest" href="/manifest.webmanifest">
        <meta name="theme-color" content="#0f172a">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <meta name="apple-mobile-web-app-title" content="POS">
        <script>if ('serviceWorker' in navigator) { window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js')); }
        // Salinan kasir milik pengguna sebelumnya tidak boleh terbuka lagi setelah keluar.
        window.caches?.delete('pos-kasir');</script>

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-slate-50 font-sans text-[13px] text-slate-900 antialiased">
        <div class="flex min-h-screen">
            {{-- Panel brand --}}
            <div class="relative hidden w-[45%] flex-col justify-between overflow-hidden bg-slate-900 p-8 text-white lg:flex">
                <div class="pointer-events-none absolute -left-24 -top-24 h-72 w-72 rounded-full bg-cyan-500/10 blur-3xl"></div>
                <div class="pointer-events-none absolute -bottom-32 -right-16 h-80 w-80 rounded-full bg-cyan-500/10 blur-3xl"></div>

                <div class="relative flex items-center gap-2.5">
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-cyan-400 text-slate-900">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-4 w-4">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 0 0-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 0 0-16.526-1.417M7.5 14.25 5.106 5.272M6 20.25a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Zm12.75 0a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z" />
                        </svg>
                    </span>
                    <div class="leading-tight">
                        <p class="text-sm font-semibold tracking-tight">{{ \App\Models\Setting::storeName() }}</p>
                        <p class="text-[10px] font-medium uppercase tracking-[0.16em] text-slate-500">Point of Sale</p>
                    </div>
                </div>

                <div class="relative max-w-sm">
                    <h2 class="text-2xl font-semibold leading-snug tracking-tight">
                        Kasir lebih cepat,<br>usaha lebih rapi.
                    </h2>
                    <p class="mt-2.5 text-[13px] leading-relaxed text-slate-400">
                        Satu aplikasi untuk transaksi, stok, dan laporan penjualan toko kamu.
                    </p>

                    <ul class="mt-7 space-y-4">
                        <li class="flex items-start gap-3">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-white/[0.06] text-cyan-400 ring-1 ring-white/10">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-4 w-4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 15.75V18m-7.5-6.757V18m-3.75-6h19.5M4.5 19.5h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Z" />
                                </svg>
                            </span>
                            <div class="leading-snug">
                                <p class="text-xs font-semibold text-slate-200">Transaksi kilat</p>
                                <p class="mt-0.5 text-[11px] text-slate-400">Pilih produk, bayar, cetak struk dalam hitungan detik.</p>
                            </div>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-white/[0.06] text-cyan-400 ring-1 ring-white/10">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-4 w-4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m20.25 7.5-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z" />
                                </svg>
                            </span>
                            <div class="leading-snug">
                                <p class="text-xs font-semibold text-slate-200">Stok selalu terpantau</p>
                                <p class="mt-0.5 text-[11px] text-slate-400">Stok berkurang otomatis setiap kali ada penjualan.</p>
                            </div>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-white/[0.06] text-cyan-400 ring-1 ring-white/10">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-4 w-4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" />
                                </svg>
                            </span>
                            <div class="leading-snug">
                                <p class="text-xs font-semibold text-slate-200">Laporan harian</p>
                                <p class="mt-0.5 text-[11px] text-slate-400">Pantau omzet dan produk terlaris kapan saja.</p>
                            </div>
                        </li>
                    </ul>
                </div>

                <p class="relative text-[11px] text-slate-500">&copy; {{ date('Y') }} {{ \App\Models\Setting::storeName() }}</p>
                <p class="relative mt-1 text-center text-[10px] text-slate-400">
                    Dukung pengembangan aplikasi ini di
                    <a href="https://trakteer.id/bali_techsolution" target="_blank" rel="noopener noreferrer"
                       class="font-semibold text-cyan-600 hover:text-cyan-700 hover:underline">Trakteer</a>
                </p>
            </div>

            {{-- Form --}}
            <div class="flex w-full flex-1 flex-col items-center justify-center px-4 py-8">
                <div class="w-full max-w-[340px]">
                    <div class="mb-5 flex items-center justify-center gap-2 lg:hidden">
                        <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-500 text-slate-900">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 0 0-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 0 0-16.526-1.417M7.5 14.25 5.106 5.272M6 20.25a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Zm12.75 0a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z" />
                            </svg>
                        </span>
                        <span class="text-sm font-semibold tracking-tight">{{ \App\Models\Setting::storeName() }}</span>
                    </div>

                    <div class="card p-5">
                        {{ $slot }}
                    </div>
                </div>
            </div>
        </div>
    </body>
</html>
