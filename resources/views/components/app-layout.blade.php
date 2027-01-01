<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ?? 'Dashboard' }} — {{ \App\Models\Setting::storeName() }}</title>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="manifest" href="/manifest.webmanifest">
        <meta name="theme-color" content="#ffffff">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <meta name="apple-mobile-web-app-title" content="POS">
        <script>if ('serviceWorker' in navigator) { window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js')); }</script>

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-slate-50 font-sans text-xs text-slate-900 antialiased">
        <div x-data="{ menuOpen: false, query: '', rail: localStorage.getItem('menu-rail') === '1' }"
             x-effect="if (menuOpen) { $nextTick(() => $refs.closeMenu.focus()) }"
             @keydown.escape.window="if (menuOpen) { menuOpen = false; $refs.openMenu.focus() }"
             class="flex h-dvh overflow-hidden print:block print:h-auto print:overflow-visible">
            <div x-show="menuOpen" x-cloak x-transition.opacity @click="menuOpen = false" class="fixed inset-0 z-40 bg-slate-900/50 lg:hidden print:hidden"></div>

            {{-- Sidebar --}}
            <aside id="main-menu" aria-label="Menu utama"
                   class="invisible fixed inset-y-0 left-0 z-50 flex w-64 max-w-[85vw] shrink-0 -translate-x-full flex-col border-r border-slate-200 bg-white pb-[env(safe-area-inset-bottom)] duration-200 motion-reduce:transition-none lg:visible lg:static lg:translate-x-0 print:hidden"
                   :class="[menuOpen ? '!visible !translate-x-0 transition-transform' : 'transition-[transform,visibility]', rail ? 'lg:w-14' : 'lg:w-52']">
                <button type="button" x-ref="closeMenu" @click="menuOpen = false" aria-label="Tutup menu"
                        class="absolute right-1 top-1 flex h-10 w-10 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 lg:hidden">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-5 w-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
                <div class="flex h-11 shrink-0 items-center gap-2 px-3 pr-12 lg:pr-3" :class="rail && 'lg:justify-center lg:!px-0'">
                    <a href="{{ route('dashboard') }}" class="flex min-w-0 flex-1 items-center gap-2" :class="rail && 'lg:hidden'">
                        <span class="flex size-7 shrink-0 items-center justify-center rounded-md bg-cyan-600 text-white">
                            <x-icon name="receipt" class="size-3.5" />
                        </span>
                        <span class="truncate font-semibold tracking-tight">{{ \App\Models\Setting::storeName() }}</span>
                        <span class="text-[10px] text-slate-400">v{{ config('app.version') }}</span>
                    </a>
                    <button type="button" @click="rail = !rail; localStorage.setItem('menu-rail', rail ? '1' : '0')" title="Ciutkan atau lebarkan menu" aria-label="Ciutkan atau lebarkan menu"
                            class="hidden size-7 shrink-0 items-center justify-center rounded-md text-slate-400 hover:bg-slate-100 hover:text-slate-700 lg:flex">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="size-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" /></svg>
                    </button>
                </div>
                <div class="px-2 pb-1.5" :class="rail && 'lg:hidden'">
                    <input type="search" x-model="query" placeholder="Cari menu" aria-label="Cari menu" class="input">
                </div>

                <nav class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-2 pb-2">
                    @php
                        $menu = [
                            ['route' => 'dashboard', 'label' => 'Dashboard', 'group' => 'Menu', 'active' => request()->routeIs('dashboard'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z" />'],
                            ['route' => 'kasir', 'label' => 'Kasir', 'group' => 'Menu', 'active' => request()->routeIs('kasir*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2Z" />'],
                            ['route' => 'kitchen.index', 'label' => 'Dapur', 'group' => 'Menu', 'active' => request()->routeIs('kitchen.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M15.362 5.214A8.252 8.252 0 0 1 12 21 8.25 8.25 0 0 1 6.038 7.047 8.287 8.287 0 0 0 9 9.601a8.983 8.983 0 0 1 3.361-6.867 8.21 8.21 0 0 0 3 2.48Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M12 18a3.75 3.75 0 0 0 .495-7.468 5.99 5.99 0 0 0-1.925 3.547 5.975 5.975 0 0 1-2.133-1.001A3.75 3.75 0 0 0 12 18Z" />'],
                            ['route' => 'reservations.index', 'label' => 'Reservasi', 'group' => 'Menu', 'active' => request()->routeIs('reservations.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />'],
                            ['route' => 'transactions.index', 'label' => 'Transaksi', 'group' => 'Menu', 'active' => request()->routeIs('transactions.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M8.25 6.75h7.5M8.25 12h7.5m-7.5 5.25h7.5M3.75 6.75h.008v.008H3.75V6.75Zm.008 5.25h-.008v.008h.008V12Zm-.008 5.25h.008v.008h-.008v-.008Z" />'],
                            ['route' => 'customers.index', 'label' => 'Pelanggan', 'group' => 'Menu', 'active' => request()->routeIs('customers.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />'],
                            ['route' => 'shifts.index', 'label' => 'Shift Kasir', 'group' => 'Menu', 'active' => request()->routeIs('shifts.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />'],
                            ['route' => 'attendances.index', 'label' => 'Absensi', 'group' => 'Menu', 'active' => request()->routeIs('attendances.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />'],
                            ['route' => 'debts.index', 'label' => 'Kasbon', 'group' => 'Menu', 'active' => request()->routeIs('debts.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M21 12a2.25 2.25 0 0 0-2.25-2.25H15a3 3 0 1 1-6 0H5.25A2.25 2.25 0 0 0 3 12m18 0v6a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 18v-6m18 0V9M3 12V9m18 0a2.25 2.25 0 0 0-2.25-2.25H5.25A2.25 2.25 0 0 0 3 9m18 0V6a2.25 2.25 0 0 0-2.25-2.25H5.25A2.25 2.25 0 0 0 3 6v3" />'],
                            ['route' => 'products.index', 'label' => 'Produk', 'group' => 'Menu', 'active' => request()->routeIs('products.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="m20.25 7.5-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z" />'],
                        ];

                        if (! auth()->user()->isAdmin()) {
                            $menu[] = ['route' => 'stock-counts.index', 'label' => 'Stok Opname', 'group' => 'Menu', 'active' => request()->routeIs('stock-counts.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25Z" />'];
                        }

                        if (! auth()->user()->isAdmin() && \App\Models\Branch::hasSeveral()) {
                            $menu[] = ['route' => 'stock-transfers.index', 'label' => 'Kirim Stok', 'group' => 'Menu', 'active' => request()->routeIs('stock-transfers.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />'];
                        }

                        if (auth()->user()->isAdmin()) {
                            $menu[] = ['route' => 'reports.index', 'label' => 'Laporan', 'group' => 'Keuangan', 'active' => request()->routeIs('reports.index'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" />'];
                            $menu[] = ['route' => 'reports.cash-flow', 'label' => 'Arus Kas', 'group' => 'Keuangan', 'active' => request()->routeIs('reports.cash-flow'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />'];
                            $menu[] = ['route' => 'reports.balance-sheet', 'label' => 'Neraca', 'group' => 'Keuangan', 'active' => request()->routeIs('reports.balance-sheet'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3v18m0-18 7 3m-7-3L5 6m14 0 3 8a3 3 0 0 1-6 0l3-8ZM5 6l3 8a3 3 0 0 1-6 0l3-8Zm3 15h8" />'];
                            $menu[] = ['route' => 'expenses.index', 'label' => 'Beban', 'group' => 'Keuangan', 'active' => request()->routeIs('expenses.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-10.5A.75.75 0 0 1 21 6h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m-18-9.75h.008v.008H2.258V6.75Zm0 3h.008v.008H2.258V9.75Zm0 3h.008v.008H2.258v-.008Zm0 3h.008v.008H2.258v-.008Z" />'];
                            $menu[] = ['route' => 'cash-closings.index', 'label' => 'Tutup Kasir', 'group' => 'Keuangan', 'active' => request()->routeIs('cash-closings.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-10.5A.75.75 0 0 1 21 6h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m-18-9.75h.008v.008H2.258V6.75Zm0 3h.008v.008H2.258V9.75Zm0 3h.008v.008H2.258v-.008Zm0 3h.008v.008H2.258v-.008Z" />'];
                            $menu[] = ['route' => 'categories.index', 'label' => 'Kategori', 'group' => 'Inventori', 'active' => request()->routeIs('categories.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9.568 3H5.25A2.25 2.25 0 0 0 3 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 0 0 5.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 0 0 9.568 3Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M6 6h.008v.008H6V6Z" />'];
                            $menu[] = ['route' => 'modifier-groups.index', 'label' => 'Varian & Tambahan', 'group' => 'Inventori', 'active' => request()->routeIs('modifier-groups.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75" />'];
                            $menu[] = ['route' => 'stock-adjustments.index', 'label' => 'Stok', 'group' => 'Inventori', 'active' => request()->routeIs('stock-adjustments.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5 12 12.75 3.75 7.5m16.5 0-8.25 5.25m8.25-5.25L12 2.25 3.75 7.5m16.5 0v9L12 21.75l-8.25-5.25v-9" />'];
                            $menu[] = ['route' => 'stock-counts.index', 'label' => 'Stok Opname', 'group' => 'Inventori', 'active' => request()->routeIs('stock-counts.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25Z" />'];
                            $menu[] = ['route' => 'stock-transfers.index', 'label' => 'Kirim Stok', 'group' => 'Inventori', 'active' => request()->routeIs('stock-transfers.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />'];
                            $menu[] = ['route' => 'expiry.index', 'label' => 'Kedaluwarsa', 'group' => 'Inventori', 'active' => request()->routeIs('expiry.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />'];
                            $menu[] = ['route' => 'purchases.index', 'label' => 'Pembelian', 'group' => 'Inventori', 'active' => request()->routeIs('purchases.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007ZM8.625 10.5a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm7.5 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />'];
                            $menu[] = ['route' => 'suppliers.index', 'label' => 'Supplier', 'group' => 'Inventori', 'active' => request()->routeIs('suppliers.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 0 0-10.026 0 1.106 1.106 0 0 0-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12" />'];
                            $menu[] = ['route' => 'tables.index', 'label' => 'Meja', 'group' => 'Outlet & Promo', 'active' => request()->routeIs('tables.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z" />'];
                            $menu[] = ['route' => 'promotions.index', 'label' => 'Promo Otomatis', 'group' => 'Outlet & Promo', 'active' => request()->routeIs('promotions.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904 9 18.75l-.813-2.846a4.5 4.5 0 0 0-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 0 0 3.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 0 0 3.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 0 0-3.09 3.09ZM18.259 8.715 18 9.75l-.259-1.035a3.375 3.375 0 0 0-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 0 0 2.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 0 0 2.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 0 0-2.456 2.456Z" />'];
                            $menu[] = ['route' => 'vouchers.index', 'label' => 'Voucher', 'group' => 'Outlet & Promo', 'active' => request()->routeIs('vouchers.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 0 1 0 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 0 1 0-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375Z" />'];
                            $menu[] = ['route' => 'branches.index', 'label' => 'Cabang', 'group' => 'Sistem', 'active' => request()->routeIs('branches.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z" />'];
                            $menu[] = ['route' => 'users.index', 'label' => 'Pengguna', 'group' => 'Sistem', 'active' => request()->routeIs('users.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />'];
                            $menu[] = ['route' => 'backups.index', 'label' => 'Backup', 'group' => 'Sistem', 'active' => request()->routeIs('backups.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="m20.25 7.5-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z" />'];
                            $menu[] = ['route' => 'activity-logs.index', 'label' => 'Audit Log', 'group' => 'Sistem', 'active' => request()->routeIs('activity-logs.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25Z" />'];
                            $menu[] = ['route' => 'settings.edit', 'label' => 'Pengaturan', 'group' => 'Sistem', 'active' => request()->routeIs('settings.*'), 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 0 1 0 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 0 1 0-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />'];
                        }

                        // Hanya superadmin yang mengatur cabang; toko tanpa layanan meja tidak punya dapur, reservasi, dan meja.
                        $servesTables = \App\Models\Branch::servesTables();
                        $menu = array_values(array_filter($menu, fn (array $item) => match ($item['route']) {
                            'dashboard' => auth()->user()->isAdmin(),
                            'branches.index' => auth()->user()->isSuperadmin(),
                            'kitchen.index', 'reservations.index', 'tables.index' => $servesTables,
                            default => true,
                        }));
                    @endphp

                    @foreach (collect($menu)->groupBy('group') as $group => $items)
                        <div x-data="{ open: @js($items->contains('active', true)) }" :class="rail && 'lg:border-t lg:border-slate-100 lg:py-1'">
                            <button type="button" @click="open = !open" :aria-expanded="open || query !== ''"
                                    class="flex w-full items-center justify-between rounded-md px-2 py-1.5 text-[11px] font-semibold text-slate-500 hover:bg-slate-50 hover:text-slate-800"
                                    :class="rail && 'lg:hidden'">
                                {{ $group }}
                                <span class="transition-transform" :class="(open || query !== '') && 'rotate-90'"><x-icon name="arrow-right" class="size-3 text-slate-400" /></span>
                            </button>
                            <div class="flex-col gap-px" :class="[open || query !== '' ? 'flex' : 'hidden', rail && 'lg:!flex']">
                                @foreach ($items as $item)
                                    <a href="{{ route($item['route']) }}" title="{{ $item['label'] }}"
                                       @if ($item['active']) aria-current="page" @endif
                                       x-show="@js(mb_strtolower($item['label'])).includes(query.trim().toLowerCase())"
                                       class="flex items-center gap-2.5 rounded-md px-2 py-2.5 text-sm font-medium lg:py-1.5 lg:text-xs {{ $item['active'] ? 'bg-cyan-600 text-white' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
                                       :class="rail && 'lg:justify-center lg:!px-0'">
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="size-[18px] shrink-0 lg:size-4 {{ $item['active'] ? 'text-white' : 'text-slate-400' }}">
                                            {!! $item['icon'] !!}
                                        </svg>
                                        <span class="truncate" :class="rail && 'lg:hidden'">{{ $item['label'] }}</span>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </nav>

                <div class="border-t border-slate-200 p-2">
                    <div class="flex items-center gap-2" :class="rail && 'lg:flex-col'">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-cyan-50 text-[11px] font-semibold text-cyan-700">
                            {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                        </span>
                        <div class="min-w-0 flex-1 leading-tight" :class="rail && 'lg:hidden'">
                            <p class="truncate text-xs font-medium text-slate-900">{{ auth()->user()->name }}</p>
                            <p class="my-0.5">
                                <span class="rounded bg-cyan-50 px-1 py-0.5 text-[9px] font-semibold uppercase tracking-wide text-cyan-700">
                                    {{ auth()->user()->roleLabel() }}
                                </span>
                            </p>
                            <p class="truncate text-[10px] text-slate-500">{{ auth()->user()->email }}</p>
                        </div>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" title="Keluar"
                                    class="flex h-7 w-7 items-center justify-center rounded-md text-slate-500 transition hover:bg-rose-50 hover:text-rose-600">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-3.5 w-3.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6.75A2.25 2.25 0 0 0 4.5 5.25v13.5A2.25 2.25 0 0 0 6.75 21h6.75a2.25 2.25 0 0 0 2.25-2.25V15m3 0 3-3m0 0-3-3m3 3H9" />
                                </svg>
                            </button>
                        </form>
                    </div>

                    <a href="https://trakteer.id/bali_techsolution" target="_blank" rel="noopener noreferrer"
                       class="mt-2 flex items-center justify-center gap-1.5 rounded-md border border-slate-200 py-1.5 text-[10px] font-medium text-slate-400 transition hover:border-rose-400/30 hover:text-rose-300"
                       title="Dukung pengembangan aplikasi ini" :class="rail && 'lg:hidden'">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="h-3 w-3 text-rose-400">
                            <path d="m11.645 20.91-.007-.003-.022-.012a15.247 15.247 0 0 1-.383-.218 25.18 25.18 0 0 1-4.244-3.17C4.688 15.36 2.25 12.174 2.25 8.25 2.25 5.322 4.714 3 7.688 3A5.5 5.5 0 0 1 12 5.052 5.5 5.5 0 0 1 16.313 3c2.973 0 5.437 2.322 5.437 5.25 0 3.925-2.438 7.111-4.739 9.256a25.175 25.175 0 0 1-4.244 3.17 15.247 15.247 0 0 1-.383.219l-.022.012-.007.004-.003.001a.752.752 0 0 1-.704 0l-.003-.001Z" />
                        </svg>
                        Dukung via Trakteer
                    </a>
                </div>
            </aside>

            {{-- Area konten --}}
            <div class="flex min-w-0 flex-1 flex-col">
                <header class="print:hidden sticky top-0 z-20 flex h-11 shrink-0 items-center justify-between gap-3 border-b border-slate-200 bg-white px-3 md:px-4">
                    <div class="flex min-w-0 items-center gap-2">
                        <button type="button" x-ref="openMenu" @click="menuOpen = true" aria-label="Buka menu" aria-controls="main-menu" :aria-expanded="menuOpen"
                                class="-ml-1.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-lg text-slate-700 hover:bg-slate-100 lg:hidden">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-5 w-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" /></svg>
                        </button>
                        <h1 class="truncate text-sm font-semibold tracking-tight text-slate-900 lg:text-[13px]">{{ $title ?? 'Dashboard' }}</h1>
                    </div>
                    @php($openBranches = \App\Models\Branch::query()->active()->orderBy('id')->get(['id', 'name']))
                    <div class="flex min-w-0 items-center gap-1.5">
                        @if ($openBranches->count() > 1)
                            @if (auth()->user()->isSuperadmin())
                                <form method="POST" x-data class="min-w-0">
                                    @csrf
                                    <select aria-label="Cabang yang dibuka" @change="$root.action = $el.value; $root.submit()"
                                            class="h-7 w-full max-w-36 truncate rounded-full border border-cyan-200 bg-cyan-50 px-2 text-[11px] font-semibold text-cyan-800 outline-none focus:border-cyan-500">
                                        @foreach ($openBranches as $option)
                                            <option value="{{ route('branches.switch', $option) }}" @selected($option->id === \App\Models\Branch::currentId())>{{ $option->name }}</option>
                                        @endforeach
                                    </select>
                                </form>
                            @else
                                <span class="truncate text-[11px] font-medium text-slate-500">{{ $openBranches->firstWhere('id', \App\Models\Branch::currentId())?->name }}</span>
                            @endif
                        @endif
                        <span class="{{ $openBranches->count() > 1 ? 'hidden sm:flex' : 'flex' }} shrink-0 items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-medium text-slate-500">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-3.5 w-3.5 text-cyan-600">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                            </svg>
                            {{ \App\Support\StoreClock::now()->translatedFormat('l, d M Y') }}
                        </span>
                    </div>
                </header>

                <main class="print:overflow-visible print:p-0 animate-fade-in flex-1 overflow-y-auto p-2.5 pb-20 md:p-3 md:pb-3">
                    <div class="mx-auto w-full max-w-[1600px]">
                        <x-flash />
                        {{ $slot }}
                    </div>
                </main>
            </div>

            {{-- Jalan pintas di ponsel; menu lengkapnya ada di sidebar --}}
            <nav aria-label="Jalan pintas" class="fixed inset-x-0 bottom-0 z-30 flex border-t border-slate-200 bg-white pb-[env(safe-area-inset-bottom)] md:hidden print:hidden">
                @foreach ([auth()->user()->isAdmin() ? 'dashboard' : 'shifts.index', 'kasir', 'transactions.index', 'products.index', $servesTables ? 'kitchen.index' : 'customers.index'] as $shortcut)
                    @php($item = collect($menu)->firstWhere('route', $shortcut))
                    <a href="{{ route($shortcut) }}" @if ($item['active']) aria-current="page" @endif
                       class="flex h-14 flex-1 flex-col items-center justify-center gap-0.5 text-[11px] font-medium {{ $item['active'] ? 'text-cyan-700' : 'text-slate-500' }}">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-5 w-5" aria-hidden="true">
                            {!! $item['icon'] !!}
                        </svg>
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </nav>
        </div>
    </body>
</html>
