<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>Layar Pelanggan — {{ \App\Models\Setting::storeName() }}</title>
        <link rel="icon" href="/favicon.ico" sizes="any">
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-slate-900 font-sans text-white antialiased">
        <div x-data="customerDisplay" class="flex min-h-dvh flex-col p-6 sm:p-10">
            <header class="flex items-center justify-between gap-4">
                <h1 class="text-2xl font-semibold tracking-tight">{{ \App\Models\Setting::storeName() }}</h1>
                <span class="text-sm text-slate-400">Terima kasih sudah berbelanja</span>
            </header>

            <div x-show="kind === 'idle'" class="flex flex-1 items-center justify-center text-center">
                <p class="text-3xl font-medium text-slate-300">Selamat datang!</p>
            </div>

            <div x-show="kind === 'cart'" x-cloak class="mt-8 flex flex-1 flex-col gap-6 lg:flex-row">
                <ul class="flex-1 divide-y divide-slate-800 overflow-y-auto">
                    <template x-for="(item, index) in state.items || []" :key="index">
                        <li class="flex items-baseline justify-between gap-4 py-3 text-xl">
                            <span>
                                <span class="text-slate-400 tabular-nums" x-text="item.qty + '×'"></span>
                                <span x-text="item.name"></span>
                                <span x-show="item.promotion" class="ml-2 rounded bg-emerald-500/20 px-2 py-0.5 text-sm text-emerald-300" x-text="item.promotion"></span>
                            </span>
                            <span class="font-medium tabular-nums" x-text="rupiah(item.total)"></span>
                        </li>
                    </template>
                </ul>
                <aside class="rounded-2xl bg-slate-800 p-6 lg:w-96 lg:self-start">
                    <dl class="space-y-2 text-lg text-slate-300">
                        <div class="flex justify-between"><dt>Subtotal</dt><dd class="tabular-nums" x-text="rupiah(state.subtotal)"></dd></div>
                        <div x-show="state.discount > 0" class="flex justify-between text-emerald-300"><dt>Hemat</dt><dd class="tabular-nums" x-text="'- ' + rupiah(state.discount)"></dd></div>
                        <div x-show="state.tax > 0" class="flex justify-between"><dt>Pajak</dt><dd class="tabular-nums" x-text="rupiah(state.tax)"></dd></div>
                    </dl>
                    <div class="mt-4 border-t border-slate-700 pt-4">
                        <p class="text-sm text-slate-400">Total</p>
                        <p class="text-5xl font-bold tabular-nums" x-text="rupiah(state.total)"></p>
                    </div>
                    <div x-show="state.qr" class="mt-4 rounded-xl bg-white p-3 text-center text-slate-900">
                        <div class="mx-auto max-w-64 [&_svg]:h-auto [&_svg]:w-full" x-html="state.qr"></div>
                        <p class="mt-1 text-sm font-semibold">Pindai untuk membayar</p>
                    </div>
                </aside>
            </div>

            <div x-show="kind === 'paid'" x-cloak class="flex flex-1 flex-col items-center justify-center gap-3 text-center">
                <p class="text-lg text-slate-400" x-text="state.receiptNo"></p>
                <p class="text-3xl font-semibold">Pembayaran berhasil</p>
                <p class="text-xl text-slate-300" x-text="'Total ' + rupiah(state.total)"></p>
                <p x-show="state.change > 0" class="text-5xl font-bold text-emerald-300 tabular-nums" x-text="'Kembali ' + rupiah(state.change)"></p>
            </div>
        </div>
    </body>
</html>
