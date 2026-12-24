<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $table->label() }} — {{ \App\Models\Setting::storeName() }}</title>

        <link rel="icon" href="/favicon.ico" sizes="any">

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-slate-50 font-sans text-[13px] text-slate-900 antialiased">
        <div x-data="selfOrder()" x-cloak class="mx-auto min-h-screen max-w-3xl pb-28">
            {{-- Header + bar status ringkas (sticky) --}}
            <div class="sticky top-0 z-20">
                <header class="border-b border-slate-200 bg-white/90 px-4 py-3 backdrop-blur">
                    <div class="flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <p class="truncate text-[10px] font-semibold uppercase tracking-[0.16em] text-slate-400">{{ \App\Models\Setting::storeName() }}</p>
                            <h1 class="text-[15px] font-semibold tracking-tight text-slate-900">{{ $table->label() }}</h1>
                        </div>
                        <span class="shrink-0 rounded-full bg-cyan-50 px-2.5 py-1 text-[11px] font-semibold text-cyan-700">Pesan mandiri</span>
                    </div>
                </header>

                <div x-show="existingBill" x-cloak
                     class="flex items-center justify-between gap-2 border-b px-4 py-2 backdrop-blur transition-colors"
                     :class="statusBarClass()">
                    <div class="flex min-w-0 items-center gap-2">
                        <span class="h-2 w-2 shrink-0 animate-pulse rounded-full" :class="statusDotClass()"></span>
                        <p class="truncate text-[11px] font-semibold" x-text="existingBill?.status_label"></p>
                        <span class="hidden shrink-0 font-mono text-[10px] text-slate-400 sm:inline" x-text="existingBill?.code"></span>
                    </div>
                    <span class="shrink-0 text-[10px] text-slate-400">Otomatis</span>
                </div>
            </div>

            <div x-show="success" x-cloak class="mx-4 mt-3 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-[11px] font-medium text-emerald-800" x-text="success"></div>

            {{-- Pemberitahuan setelah pesanan dilunasi / tidak aktif --}}
            <div x-show="orderClosed" x-cloak class="mx-4 mt-3 rounded-2xl border px-4 py-3 text-center"
                 :class="closedPaid ? 'border-emerald-200 bg-emerald-50' : 'border-slate-200 bg-white'">
                <p class="text-[13px] font-bold" :class="closedPaid ? 'text-emerald-700' : 'text-slate-700'"
                   x-text="closedPaid ? 'Pesanan sudah dibayar — terima kasih!' : (closedCancelled ? 'Pesanan sudah dibatalkan.' : 'Pesanan sudah tidak aktif.')"></p>
                <p class="mt-0.5 text-[11px]" :class="closedPaid ? 'text-emerald-700/80' : 'text-slate-500'"
                   x-text="closedPaid ? 'Semoga menikmati hidangan di {{ \App\Models\Setting::storeName() }}.' : (closedCancelled ? 'Silakan buat pesanan baru di bawah bila ingin memesan lagi.' : 'Silakan hubungi kasir atau buat pesanan baru di bawah.')"></p>
            </div>

            <main class="space-y-4 px-4 py-4">
                <p class="rounded-xl border border-cyan-100 bg-cyan-50/60 px-3 py-2 text-[11px] leading-relaxed text-cyan-800">
                    Pilih menu lalu kirim pesanan. Pesanan langsung masuk ke dapur; pantau statusnya di halaman ini
                    (<span class="font-semibold">sedang disiapkan</span> / <span class="font-semibold">sudah disajikan</span>).
                    Pembayaran dilakukan di kasir.
                </p>

                {{-- Pelacakan pesanan meja ini --}}
                <section x-show="existingBill" x-cloak class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-2 border-b border-slate-100 px-4 py-2.5">
                        <h2 class="flex items-center gap-1.5 text-[13px] font-semibold tracking-tight text-slate-800">
                            <x-icon name="clipboard" class="h-4 w-4 shrink-0 text-slate-400" /> Pesanan Meja {{ $table->number }}
                        </h2>
                        <span class="font-mono text-[11px] text-slate-500" x-text="existingBill?.code"></span>
                    </div>

                    {{-- Status utama --}}
                    <div class="px-3.5 pt-3.5">
                        <div class="rounded-2xl px-3.5 py-4 text-center ring-1 transition-colors" :class="statusBoxClass()">
                            <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full shadow-sm" :class="statusIconClass()">
                                <template x-if="existingBill?.status_key === 'pending'"><x-icon name="clock" class="h-5 w-5" /></template>
                                <template x-if="existingBill?.status_key === 'cooking'"><x-icon name="fire" class="h-5 w-5" /></template>
                                <template x-if="existingBill?.status_key === 'ready'"><x-icon name="check-badge" class="h-5 w-5" /></template>
                                <template x-if="existingBill?.status_key === 'completed'"><x-icon name="check-circle" class="h-5 w-5" /></template>
                            </span>
                            <p class="mt-2 text-[17px] font-bold tracking-tight" :class="statusTextClass()" x-text="existingBill?.status_label"></p>
                            <p class="mt-1 text-[11px] leading-relaxed text-slate-500" x-text="existingBill?.status_hint"></p>
                            <p x-show="existingBill?.status_key === 'pending' && (existingBill?.queue_ahead || 0) > 0"
                               class="mt-1.5 inline-flex items-center gap-1 rounded-full bg-white/80 px-2.5 py-1 text-[10px] font-semibold text-slate-600 ring-1 ring-slate-200"
                               x-text="existingBill?.queue_ahead + ' pesanan lain di antrian dapur'"></p>
                            <p class="mt-2 inline-flex items-center gap-1.5 text-[10px] text-slate-400">
                                <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-emerald-500"></span>
                                Status diperbarui otomatis<span x-show="existingBill?.status_time"> · <span x-text="existingBill?.status_time"></span></span>
                            </p>
                        </div>
                    </div>

                    {{-- Perjalanan pesanan --}}
                    <div class="px-4 pt-4">
                        <p class="text-[10px] font-semibold uppercase tracking-[0.16em] text-slate-400">Perjalanan pesanan</p>
                        <ol class="mt-2.5">
                            <template x-for="(event, index) in (existingBill?.timeline || [])" :key="event.key">
                                <li class="flex gap-3">
                                    <div class="flex flex-col items-center">
                                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-[10px] font-bold transition"
                                              :class="event.done ? 'bg-emerald-500 text-white' : (index === currentTimelineIndex() ? 'bg-cyan-600 text-white ring-4 ring-cyan-100' : 'bg-slate-100 text-slate-400')">
                                            <template x-if="event.done"><x-icon name="check" class="h-3 w-3" /></template>
                                            <template x-if="!event.done"><span x-text="index + 1"></span></template>
                                        </span>
                                        <span class="my-0.5 w-px flex-1" :class="nextEventDone(index) ? 'bg-emerald-200' : 'bg-slate-200'"
                                              x-show="index < (existingBill?.timeline?.length || 0) - 1"></span>
                                    </div>
                                    <div class="flex flex-1 items-start justify-between gap-2 pb-3">
                                        <div class="min-w-0">
                                            <p class="text-xs font-semibold"
                                               :class="event.done ? 'text-slate-800' : (index === currentTimelineIndex() ? 'text-cyan-700' : 'text-slate-400')"
                                               x-text="event.label"></p>
                                            <p class="text-[10px]" :class="event.done ? 'text-slate-500' : 'text-slate-400'" x-text="event.description"></p>
                                        </div>
                                        <span class="shrink-0 rounded-md px-1.5 py-0.5 font-mono text-[10px] tabular-nums"
                                              :class="event.done ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-50 text-slate-400'"
                                              x-text="event.at || '—'"></span>
                                    </div>
                                </li>
                            </template>
                        </ol>
                    </div>

                    {{-- Rincian pesanan --}}
                    <div class="border-t border-slate-100 px-3.5 py-3">
                        <div class="flex items-center justify-between">
                            <p class="text-[10px] font-semibold uppercase tracking-[0.16em] text-slate-400">Rincian pesanan</p>
                            <span class="text-[10px] text-slate-400" x-text="(existingBill?.items_count || 0) + ' item'"></span>
                        </div>
                        <div class="mt-2 space-y-1.5">
                            <template x-for="item in (existingBill?.items || [])" :key="item.id">
                                <div class="flex items-start justify-between gap-2 text-xs">
                                    <div class="min-w-0">
                                        <p class="font-medium text-slate-700" x-text="item.qty + '× ' + item.name"></p>
                                        <p x-show="item.modifiers" class="text-[10px] text-cyan-700" x-text="item.modifiers"></p>
                                        <p x-show="item.note" class="text-[10px] text-slate-400" x-text="'Catatan: ' + item.note"></p>
                                    </div>
                                    <p class="shrink-0 font-medium text-slate-600 tabular-nums" x-text="format(item.price * item.qty - item.discount)"></p>
                                </div>
                            </template>
                        </div>
                        <div class="mt-2.5 flex items-center justify-between border-t border-slate-100 pt-2 text-xs font-semibold">
                            <span class="text-slate-500">Total belum dibayar</span>
                            <span class="text-slate-900 tabular-nums" x-text="format(existingBill?.total || 0)"></span>
                        </div>
                        <p class="mt-1 text-[10px] leading-relaxed text-slate-400">
                            Pembayaran dilakukan di kasir. Status di atas mengikuti layar dapur secara otomatis.
                        </p>
                        <div x-show="existingBill?.status_key === 'pending'" class="mt-2.5 border-t border-slate-100 pt-2.5">
                            <p x-show="cancelError" x-cloak x-text="cancelError" class="mb-2 rounded-lg bg-rose-50 px-2.5 py-1.5 text-[11px] text-rose-700"></p>
                            <button type="button" @click="cancelOrder()" :disabled="cancelling"
                                    class="flex h-9 w-full items-center justify-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 text-[11px] font-semibold text-rose-700 transition hover:bg-rose-100 disabled:cursor-not-allowed disabled:opacity-50">
                                <x-icon name="x-circle" class="h-4 w-4" />
                                <span x-text="cancelling ? 'Membatalkan...' : 'Batalkan Pesanan'"></span>
                            </button>
                            <p class="mt-1.5 text-center text-[10px] text-slate-400">Pesanan hanya bisa dibatalkan sebelum dapur mulai memasak.</p>
                        </div>
                    </div>
                </section>

                {{-- Pencarian & kategori --}}
                <div class="space-y-2">
                    <div class="relative">
                        <x-icon name="search" class="pointer-events-none absolute top-1/2 left-2.5 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input type="search" x-model="keyword" placeholder="Cari menu..." aria-label="Cari menu" class="input h-10 pl-8" />
                    </div>
                    <div class="flex gap-1.5 overflow-x-auto pb-1">
                        <button type="button" @click="activeCategory = 'all'"
                                class="shrink-0 rounded-full border px-3 py-1 text-[11px] font-semibold transition"
                                :class="activeCategory === 'all' ? 'border-cyan-600 bg-cyan-600 text-white' : 'border-slate-200 bg-white text-slate-600'">Semua</button>
                        <template x-for="category in categories()" :key="category">
                            <button type="button" @click="activeCategory = category"
                                    class="shrink-0 rounded-full border px-3 py-1 text-[11px] font-semibold transition"
                                    :class="activeCategory === category ? 'border-cyan-600 bg-cyan-600 text-white' : 'border-slate-200 bg-white text-slate-600'"
                                    x-text="category"></button>
                        </template>
                    </div>
                </div>

                {{-- Daftar menu --}}
                <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                    <template x-for="product in filteredProducts()" :key="product.id">
                        <div @click="addToCart(product)" role="button" tabindex="0"
                             @keydown.enter.prevent="addToCart(product)" @keydown.space.prevent="addToCart(product)"
                             :class="cartQty(product.id) > 0 ? 'border-cyan-500 ring-2 ring-cyan-100' : 'border-slate-200'"
                             class="flex cursor-pointer flex-col justify-between rounded-xl border bg-white p-2.5 shadow-sm transition hover:border-cyan-400 active:scale-[0.98]">
                            <div>
                                <p class="text-xs font-semibold leading-snug text-slate-800" x-text="product.name"></p>
                                <p class="mt-0.5 text-[10px] text-slate-400" x-text="product.category || 'Lainnya'"></p>
                            </div>
                            <div class="mt-2">
                                <p class="text-xs font-semibold text-cyan-700 tabular-nums" x-text="format(product.price)"></p>
                                <p class="mt-0.5 text-[10px]" :class="product.stock > 0 ? 'text-slate-400' : 'text-rose-500'"
                                   x-text="product.stock > 0 ? 'Stok ' + product.stock : 'Habis'"></p>
                                <button type="button" @click.stop="addToCart(product)"
                                        :disabled="product.stock <= 0 || cartQty(product.id) >= product.stock"
                                        class="mt-1.5 h-8 w-full rounded-lg bg-cyan-600 text-[11px] font-semibold text-white transition hover:bg-cyan-700 disabled:cursor-not-allowed disabled:opacity-40"
                                        x-text="cartQty(product.id) > 0 ? 'Tambah (' + cartQty(product.id) + ')' : 'Tambah'"></button>
                            </div>
                        </div>
                    </template>
                </div>

                <p x-show="filteredProducts().length === 0" class="py-8 text-center text-xs text-slate-400">
                    <x-icon name="search" class="mx-auto mb-1.5 block h-6 w-6 text-slate-300" />
                    Menu tidak ditemukan.
                </p>
            </main>

            {{-- Pilih varian / tambahan --}}
            <div x-show="modifierProduct" x-cloak class="fixed inset-0 z-40 flex items-end justify-center bg-slate-900/40 sm:items-center sm:p-4"
                 @keydown.escape.window="modifierProduct = null">
                <div class="flex max-h-[85vh] w-full max-w-md flex-col overflow-hidden rounded-t-2xl bg-white shadow-xl sm:rounded-2xl" @click.outside="modifierProduct = null">
                    <div class="border-b border-slate-100 px-4 py-3">
                        <p class="text-sm font-semibold text-slate-900" x-text="modifierProduct?.name"></p>
                        <p class="text-[11px] text-slate-500 tabular-nums" x-text="'Mulai ' + format(modifierProduct?.price || 0)"></p>
                    </div>
                    <div class="min-h-0 flex-1 space-y-3 overflow-y-auto px-4 py-3">
                        <template x-for="group in (modifierProduct?.modifier_groups || [])" :key="group.id">
                            <div>
                                <div class="mb-1 flex items-center justify-between">
                                    <p class="text-xs font-semibold text-slate-700" x-text="group.name"></p>
                                    <span class="text-[10px] font-medium"
                                          :class="group.is_required && !(modifierSelection[group.id] || []).length ? 'text-rose-600' : 'text-slate-400'"
                                          x-text="(group.is_multiple ? 'Pilih beberapa' : 'Pilih satu') + (group.is_required ? ' · wajib' : ' · opsional')"></span>
                                </div>
                                <div class="space-y-1">
                                    <template x-for="option in group.options" :key="option.id">
                                        <button type="button" @click="toggleModifier(group, option)"
                                                class="flex w-full items-center justify-between rounded-xl border px-3 py-2.5 text-left text-xs transition"
                                                :class="(modifierSelection[group.id] || []).includes(option.id) ? 'border-cyan-500 bg-cyan-50 text-cyan-800' : 'border-slate-200 text-slate-700'">
                                            <span class="font-medium" x-text="option.name"></span>
                                            <span class="tabular-nums text-slate-500" x-text="option.price > 0 ? '+' + format(option.price) : 'Gratis'"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                    <div class="flex gap-2 border-t border-slate-100 px-4 py-3">
                        <button type="button" @click="modifierProduct = null" class="btn btn-ghost h-10 flex-1">Batal</button>
                        <button type="button" @click="confirmModifiers()" :disabled="!modifierSelectionValid()"
                                class="btn btn-primary h-10 flex-1 disabled:cursor-not-allowed disabled:opacity-40">
                            <span x-text="'Tambah · ' + format((modifierProduct?.price || 0) + modifierSelectionExtra())"></span>
                        </button>
                    </div>
                </div>
            </div>

            {{-- Bar keranjang bawah --}}
            <div class="fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white/95 px-4 py-3 backdrop-blur">
                <div class="mx-auto flex max-w-3xl items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-[11px] text-slate-500" x-text="itemsCount() + ' item di keranjang'"></p>
                        <p class="text-sm font-semibold text-slate-900 tabular-nums" x-text="format(subtotal())"></p>
                    </div>
                    <button type="button" @click="cartOpen = true" :disabled="itemsCount() === 0"
                            class="btn btn-primary h-10 px-4 disabled:cursor-not-allowed disabled:opacity-40">
                        <x-icon name="shopping-cart" /> Lihat Keranjang
                    </button>
                </div>
            </div>

            {{-- Modal keranjang --}}
            <div x-show="cartOpen" x-cloak class="fixed inset-0 z-40 flex items-end justify-center bg-slate-900/40 backdrop-blur-sm sm:items-center sm:p-4"
                 @click.self="cartOpen = false">
                <div class="flex max-h-[90vh] w-full max-w-lg flex-col overflow-hidden rounded-t-2xl bg-white shadow-xl sm:rounded-2xl">
                    <div class="flex items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
                        <div>
                            <h2 class="text-[13px] font-semibold text-slate-900">Keranjang</h2>
                            <p class="mt-0.5 text-[11px] text-slate-400">{{ $table->label() }} · pesanan dikirim ke dapur</p>
                        </div>
                        <button type="button" @click="cartOpen = false" title="Tutup"
                                class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-100 hover:text-slate-600">
                            <x-icon name="x-mark" class="h-4 w-4" />
                        </button>
                    </div>

                    <div class="flex-1 space-y-2 overflow-y-auto p-3">
                        <p x-show="cart.length === 0" class="py-8 text-center text-xs text-slate-400">
                            <x-icon name="shopping-cart" class="mx-auto mb-1.5 block h-6 w-6 text-slate-300" />
                            Keranjang masih kosong.
                        </p>
                        <template x-for="line in cart" :key="line.lineId">
                            <div class="rounded-xl border border-slate-200 p-2.5">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="text-xs font-semibold text-slate-800" x-text="line.name"></p>
                                        <p x-show="line.modifierLabel" class="text-[11px] text-cyan-700" x-text="line.modifierLabel"></p>
                                        <p class="text-[11px] text-slate-500 tabular-nums" x-text="format(line.price) + ' × ' + line.qty"></p>
                                    </div>
                                    <div class="flex shrink-0 items-center gap-1">
                                        <button type="button" @click="changeQty(line, -1)" title="Kurangi"
                                                class="flex h-7 w-7 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-100 hover:text-slate-600">
                                            <x-icon name="minus" class="h-3 w-3" />
                                        </button>
                                        <span class="w-6 text-center text-xs font-semibold text-slate-700 tabular-nums" x-text="line.qty"></span>
                                        <button type="button" @click="changeQty(line, 1)" title="Tambah"
                                                class="flex h-7 w-7 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-100 hover:text-slate-600">
                                            <x-icon name="plus" class="h-3 w-3" />
                                        </button>
                                        <button type="button" @click="removeLine(line)" title="Hapus item"
                                                class="flex h-7 w-7 items-center justify-center rounded-md text-slate-400 transition hover:bg-rose-50 hover:text-rose-600">
                                            <x-icon name="trash" class="h-3.5 w-3.5" />
                                        </button>
                                    </div>
                                </div>
                                <input type="text" x-model="line.note" maxlength="255" placeholder="Catatan (mis. tanpa es)" aria-label="Catatan item"
                                       class="input mt-2 h-8" />
                            </div>
                        </template>
                    </div>

                    <div class="space-y-2 border-t border-slate-100 p-3">
                        <p x-show="error" x-text="error" class="rounded-lg bg-rose-50 px-2.5 py-1.5 text-[11px] text-rose-700"></p>
                        <div class="grid gap-2 sm:grid-cols-2">
                            <div>
                                <label for="customer-name" class="label">Nama (opsional)</label>
                                <input id="customer-name" type="text" x-model="customerName" maxlength="100" placeholder="mis. Budi" class="input h-9" />
                            </div>
                            <div>
                                <label for="order-note" class="label">Catatan pesanan</label>
                                <input id="order-note" type="text" x-model="note" maxlength="255" placeholder="mis. tanpa sambal" class="input h-9" />
                            </div>
                        </div>
                        <div class="flex items-center justify-between text-sm font-semibold">
                            <span class="text-slate-500">Total</span>
                            <span class="text-slate-900 tabular-nums" x-text="format(subtotal())"></span>
                        </div>
                        <button type="button" @click="submit()" :disabled="submitting || cart.length === 0"
                                class="btn btn-primary h-10 w-full disabled:cursor-not-allowed disabled:opacity-40">
                            <x-icon name="arrow-right-end" />
                            <span x-text="submitting ? 'Mengirim...' : 'Kirim Pesanan'"></span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <script>
            function selfOrder() {
                return {
                    products: @json($products),
                    existingBill: @json($existingBill),
                    statusUrl: @json($statusUrl),
                    cancelUrl: @json($cancelUrl),
                    keyword: '',
                    activeCategory: 'all',
                    cart: [],
                    lineSeq: 0,
                    modifierProduct: null,
                    modifierSelection: {},
                    customerName: '',
                    note: '',
                    cartOpen: false,
                    submitting: false,
                    success: null,
                    error: null,
                    polling: false,
                    poller: null,
                    orderClosed: false,
                    closedPaid: false,
                    closedCancelled: false,
                    cancelling: false,
                    cancelError: null,

                    init() {
                        this.poller = window.setInterval(() => {
                            if (! document.hidden) {
                                this.pollStatus();
                            }
                        }, 5000);
                    },

                    destroy() {
                        if (this.poller) {
                            window.clearInterval(this.poller);
                        }
                    },

                    format(value) {
                        return 'Rp ' + Math.round(Number(value) || 0).toLocaleString('id-ID');
                    },

                    statusKey() {
                        return this.existingBill?.status_key || 'pending';
                    },

                    statusBarClass() {
                        switch (this.statusKey()) {
                            case 'cooking': return 'border-cyan-100 bg-cyan-50/90 text-cyan-800';
                            case 'ready': return 'border-amber-100 bg-amber-50/90 text-amber-800';
                            case 'completed': return 'border-emerald-100 bg-emerald-50/90 text-emerald-800';
                            default: return 'border-slate-200 bg-white/90 text-slate-600';
                        }
                    },

                    statusDotClass() {
                        switch (this.statusKey()) {
                            case 'cooking': return 'bg-cyan-500';
                            case 'ready': return 'bg-amber-500';
                            case 'completed': return 'bg-emerald-500';
                            default: return 'bg-slate-400';
                        }
                    },

                    statusBoxClass() {
                        switch (this.statusKey()) {
                            case 'cooking': return 'bg-cyan-50/70 ring-cyan-100';
                            case 'ready': return 'bg-amber-50/70 ring-amber-100';
                            case 'completed': return 'bg-emerald-50/70 ring-emerald-100';
                            default: return 'bg-slate-50 ring-slate-100';
                        }
                    },

                    statusIconClass() {
                        switch (this.statusKey()) {
                            case 'cooking': return 'bg-cyan-600 text-white';
                            case 'ready': return 'bg-amber-500 text-white';
                            case 'completed': return 'bg-emerald-500 text-white';
                            default: return 'bg-slate-200 text-slate-600';
                        }
                    },

                    statusTextClass() {
                        switch (this.statusKey()) {
                            case 'cooking': return 'text-cyan-800';
                            case 'ready': return 'text-amber-800';
                            case 'completed': return 'text-emerald-800';
                            default: return 'text-slate-800';
                        }
                    },

                    currentTimelineIndex() {
                        const timeline = this.existingBill?.timeline || [];
                        const index = timeline.findIndex(event => !event.done);

                        return index === -1 ? timeline.length : index;
                    },

                    nextEventDone(index) {
                        return Boolean(this.existingBill?.timeline?.[index + 1]?.done);
                    },

                    categories() {
                        return [...new Set(this.products.map(p => (p.category || '').trim()).filter(Boolean))].sort();
                    },

                    filteredProducts() {
                        const q = this.keyword.toLowerCase().trim();
                        const category = this.activeCategory;

                        return this.products.filter(p =>
                            (category === 'all' || (p.category || '') === category) &&
                            (!q ||
                                p.name.toLowerCase().includes(q) ||
                                (p.category || '').toLowerCase().includes(q))
                        );
                    },

                    cartQty(productId) {
                        return this.cart.filter(line => line.id === productId).reduce((sum, line) => sum + line.qty, 0);
                    },

                    addToCart(product) {
                        if (product.stock <= 0 || this.cartQty(product.id) >= product.stock) return;

                        this.success = null;

                        if ((product.modifier_groups || []).length > 0) {
                            this.modifierProduct = product;
                            this.modifierSelection = {};
                            return;
                        }

                        this.pushLine(product, [], '', 0);
                    },

                    pushLine(product, modifierIds, modifierLabel, extra) {
                        const key = modifierIds.join(',');
                        const line = this.cart.find(item => item.id === product.id && !item.note && (item.modifierIds || []).join(',') === key);
                        if (line) {
                            line.qty++;
                            return;
                        }

                        this.cart.push({
                            lineId: ++this.lineSeq,
                            id: product.id,
                            name: product.name,
                            price: product.price + extra,
                            stock: product.stock,
                            qty: 1,
                            note: '',
                            modifierIds,
                            modifierLabel,
                        });
                    },

                    toggleModifier(group, option) {
                        const current = this.modifierSelection[group.id] || [];
                        let next;
                        if (group.is_multiple) {
                            next = current.includes(option.id) ? current.filter(id => id !== option.id) : [...current, option.id];
                        } else {
                            next = current.includes(option.id) && !group.is_required ? [] : [option.id];
                        }
                        this.modifierSelection = { ...this.modifierSelection, [group.id]: next };
                    },

                    selectedModifierOptions() {
                        return (this.modifierProduct?.modifier_groups || []).flatMap(group =>
                            group.options.filter(option => (this.modifierSelection[group.id] || []).includes(option.id))
                        );
                    },

                    modifierSelectionExtra() {
                        return this.selectedModifierOptions().reduce((sum, option) => sum + option.price, 0);
                    },

                    modifierSelectionValid() {
                        return (this.modifierProduct?.modifier_groups || []).every(group =>
                            !group.is_required || (this.modifierSelection[group.id] || []).length > 0
                        );
                    },

                    confirmModifiers() {
                        if (!this.modifierProduct || !this.modifierSelectionValid()) return;
                        const options = this.selectedModifierOptions();
                        this.pushLine(
                            this.modifierProduct,
                            options.map(option => option.id).sort((a, b) => a - b),
                            options.map(option => option.name).join(', '),
                            this.modifierSelectionExtra(),
                        );
                        this.modifierProduct = null;
                    },

                    changeQty(line, delta) {
                        const others = this.cart.filter(item => item.id === line.id && item !== line).reduce((sum, item) => sum + item.qty, 0);
                        const max = Math.max(0, line.stock - others);
                        line.qty = Math.min(max, line.qty + delta);

                        if (line.qty <= 0) {
                            this.removeLine(line);
                        }
                    },

                    removeLine(line) {
                        this.cart = this.cart.filter(item => item !== line);
                    },

                    itemsCount() {
                        return this.cart.reduce((sum, line) => sum + line.qty, 0);
                    },

                    subtotal() {
                        return this.cart.reduce((sum, line) => sum + line.price * line.qty, 0);
                    },

                    async pollStatus() {
                        if (! this.existingBill || this.polling) return;

                        this.polling = true;

                        try {
                            const response = await fetch(this.statusUrl, { headers: { 'Accept': 'application/json' } });

                            if (! response.ok) return;

                            const data = await response.json();

                            if (data.open_bill) {
                                this.existingBill = data.open_bill;
                                return;
                            }

                            // Pesanan sudah dilunasi (atau dihapus) di kasir.
                            this.existingBill = null;
                            this.cartOpen = false;
                            this.closedPaid = Boolean(data.paid);
                            this.closedCancelled = false;
                            this.orderClosed = true;
                        } catch (error) {
                            // Koneksi terputus sementara: coba lagi di putaran berikutnya.
                        } finally {
                            this.polling = false;
                        }
                    },

                    async submit() {
                        if (this.submitting || this.cart.length === 0) return;

                        this.submitting = true;
                        this.error = null;

                        try {
                            const response = await fetch(@json($storeUrl), {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                                    'Accept': 'application/json',
                                },
                                body: JSON.stringify({
                                    customer_name: this.customerName || null,
                                    note: this.note || null,
                                    items: this.cart.map(line => ({
                                        product_id: line.id,
                                        qty: line.qty,
                                        note: line.note || null,
                                        modifier_ids: line.modifierIds || [],
                                    })),
                                }),
                            });

                            const data = await response.json();

                            if (!response.ok) {
                                this.error = data.message || 'Pesanan gagal dikirim. Coba lagi.';
                                return;
                            }

                            this.existingBill = data.open_bill;
                            this.success = data.message;
                            this.orderClosed = false;
                            this.closedPaid = false;
                            this.closedCancelled = false;
                            this.cart = [];
                            this.cartOpen = false;

                            window.setTimeout(() => { this.success = null; }, 8000);
                        } catch (error) {
                            this.error = 'Tidak dapat terhubung ke server.';
                        } finally {
                            this.submitting = false;
                        }
                    },

                    async cancelOrder() {
                        if (! this.existingBill || this.cancelling) return;

                        if (! window.confirm('Batalkan pesanan meja ini? Pesanan akan dihapus dari dapur.')) return;

                        this.cancelling = true;
                        this.cancelError = null;

                        try {
                            const response = await fetch(this.cancelUrl, {
                                method: 'POST',
                                headers: {
                                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                                    'Accept': 'application/json',
                                },
                            });

                            const data = await response.json();

                            if (! response.ok) {
                                this.cancelError = data.message || 'Pesanan gagal dibatalkan.';
                                return;
                            }

                            this.existingBill = null;
                            this.orderClosed = true;
                            this.closedPaid = false;
                            this.closedCancelled = true;
                            this.success = data.message;
                            window.setTimeout(() => { this.success = null; }, 8000);
                        } catch (error) {
                            this.cancelError = 'Tidak dapat terhubung ke server.';
                        } finally {
                            this.cancelling = false;
                        }
                    },
                };
            }
        </script>
    </body>
</html>
