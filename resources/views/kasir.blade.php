<x-app-layout title="Kasir">
    <div x-data="kasir()" x-cloak class="grid gap-3 lg:h-[calc(100vh-5.5rem)] lg:grid-cols-[minmax(0,1fr)_336px]"
         @keydown.window="if ($event.key === '/' && !['INPUT', 'TEXTAREA'].includes(document.activeElement.tagName)) { $event.preventDefault(); $refs.search.focus(); }"
         @keydown.escape.window="mobileCartOpen = false">
        {{-- Katalog produk --}}
        <div class="flex min-h-0 flex-col">
            <div class="relative">
                <div class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                    </svg>
                </div>
                <input
                    x-ref="search"
                    type="text"
                    x-model="keyword"
                    @keydown.enter.prevent="if (filteredProducts().length === 1) addToCart(filteredProducts()[0])"
                    placeholder="Cari produk, SKU, atau kategori..."
                    class="input pl-8 pr-10"
                />
                <kbd class="pointer-events-none absolute right-2 top-1/2 hidden -translate-y-1/2 rounded border border-slate-200 bg-slate-50 px-1.5 py-0.5 text-[10px] font-medium text-slate-400 sm:block">/</kbd>
            </div>

            {{-- Filter kategori --}}
            <div class="mt-2 flex items-center gap-1.5 overflow-x-auto pb-0.5">
                <button type="button" @click="activeCategory = 'all'"
                        class="shrink-0 rounded-full border px-2.5 py-1 text-[11px] font-medium transition"
                        :class="activeCategory === 'all' ? 'border-cyan-500 bg-cyan-50 text-cyan-700' : 'border-slate-200 bg-white text-slate-500 hover:border-slate-300 hover:text-slate-700'">
                    Semua
                </button>
                <template x-for="category in categories()" :key="category">
                    <button type="button" @click="activeCategory = category"
                            class="shrink-0 rounded-full border px-2.5 py-1 text-[11px] font-medium transition"
                            :class="activeCategory === category ? 'border-cyan-500 bg-cyan-50 text-cyan-700' : 'border-slate-200 bg-white text-slate-500 hover:border-slate-300 hover:text-slate-700'"
                            x-text="category"></button>
                </template>
            </div>

            <div class="mt-2.5 min-h-0 flex-1 overflow-y-auto pr-0.5">
                @if ($products->isEmpty())
                    <div class="flex h-full items-center justify-center rounded-xl border border-dashed border-slate-300 bg-white/60 p-8">
                        <div class="text-center">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="mx-auto h-10 w-10 text-slate-300">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4m0 5c0 2.21-3.582 4-8 4s-8-1.79-8-4" />
                            </svg>
                            <x-icon name="archive-box" class="mx-auto mb-2 block h-7 w-7 text-slate-300" /><p class="mt-2 text-xs font-medium text-slate-600">Belum ada produk aktif</p>
                            @if (auth()->user()->isAdmin())
                                <a href="{{ route('products.create') }}" class="mt-1 inline-block text-xs font-semibold text-cyan-600 hover:text-cyan-700">Tambah produk &rarr;</a>
                            @else
                                <p class="mt-1 text-[11px] text-slate-400">Minta admin menambahkan produk.</p>
                            @endif
                        </div>
                    </div>
                @else
                    <div class="grid grid-cols-2 gap-2.5 pb-1 sm:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5">
                        <template x-for="product in filteredProducts()" :key="product.id">
                            <div
                                role="button"
                                tabindex="0"
                                @keydown.enter="product.stock > 0 && addToCart(product)"
                                class="card group relative cursor-pointer select-none p-3 transition duration-150 hover:-translate-y-0.5 hover:border-cyan-300 hover:shadow-[0_2px_4px_rgba(15,23,42,0.04),0_16px_30px_-18px_rgba(8,145,178,0.35)]"
                                :class="product.stock === 0 ? 'cursor-not-allowed border-dashed bg-slate-50/70 opacity-70 hover:translate-y-0 hover:border-slate-200 hover:shadow-none' : ''"
                                @click="product.stock > 0 && addToCart(product)"
                            >
                                <span class="absolute right-2.5 top-2.5 rounded-full px-1.5 py-0.5 text-[10px] font-semibold leading-none"
                                      :class="product.stock <= 0 ? 'bg-rose-50 text-rose-700 ring-1 ring-rose-200' : (product.stock <= 5 ? 'bg-amber-50 text-amber-700 ring-1 ring-amber-200' : 'bg-slate-100 text-slate-500')"
                                      x-text="product.stock > 0 ? 'Stok ' + product.stock : 'Habis'"></span>

                                <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-br from-cyan-50 to-cyan-100 text-sm font-semibold text-cyan-700"
                                     x-text="product.name.charAt(0).toUpperCase()"></div>

                                <p class="mt-2.5 truncate text-[13px] font-medium text-slate-800" x-text="product.name" :title="product.name"></p>
                                <p class="truncate text-[10px] text-slate-400" x-text="product.category || product.sku"></p>

                                <div class="mt-1.5 flex items-center justify-between gap-2">
                                    <p class="text-sm font-semibold text-slate-900 tabular-nums" x-text="priceFormat(product.price)"></p>
                                    <span class="flex h-6 min-w-6 items-center justify-center rounded-lg px-1 text-[11px] font-bold transition"
                                          :class="cartQty(product.id) > 0
                                              ? 'bg-cyan-600 text-white shadow-[0_4px_10px_-4px_rgba(8,145,178,0.8)]'
                                              : (product.stock === 0 ? 'border border-slate-200 bg-white text-slate-300' : 'border border-slate-200 bg-white text-slate-400 group-hover:border-cyan-400 group-hover:text-cyan-600')"
                                          x-text="cartQty(product.id) > 0 ? cartQty(product.id) : '+'"></span>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div x-show="filteredProducts().length === 0" class="flex h-full items-center justify-center rounded-xl border border-dashed border-slate-300 bg-white/60 p-8">
                        <div class="text-center">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="mx-auto h-8 w-8 text-slate-300">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                            </svg>
                            <x-icon name="search" class="mx-auto mb-2 block h-7 w-7 text-slate-300" /><p class="mt-2 text-xs font-medium text-slate-600">Tidak ada produk yang cocok</p>
                            <p class="mt-0.5 text-[11px] text-slate-400">Coba kata kunci lain, mis. "<span x-text="keyword"></span>"</p>
                        </div>
                    </div>
                @endif
            </div>
        </div>

        {{-- Overlay keranjang mobile --}}
        <div x-show="mobileCartOpen" x-cloak x-transition.opacity
             class="fixed inset-0 z-30 bg-slate-900/40 backdrop-blur-sm lg:hidden"
             @click="mobileCartOpen = false"></div>

        {{-- Panel keranjang --}}
        <div class="fixed inset-y-0 right-0 z-40 w-[88%] max-w-sm bg-slate-50 p-3 transition-transform duration-300 lg:static lg:z-auto lg:w-auto lg:max-w-none lg:bg-transparent lg:p-0 lg:transition-none"
             :class="mobileCartOpen ? 'translate-x-0' : 'translate-x-full lg:translate-x-0'">
            <div class="card flex h-full w-full flex-col overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-100 px-3.5 py-2.5">
                    <div class="flex items-center gap-2">
                        <span class="relative text-slate-600">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-4 w-4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13 5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4Zm-8 2a2 2 0 1 1-4 0 2 2 0 0 1 4 0Z" />
                            </svg>
                            <span x-show="itemsCount() > 0"
                                  class="absolute -right-2 -top-1.5 flex h-3.5 min-w-3.5 items-center justify-center rounded-full bg-cyan-600 px-1 text-[9px] font-bold leading-none text-white"
                                  x-text="itemsCount()"></span>
                        </span>
                        <span class="text-[13px] font-semibold text-slate-800">Keranjang</span>
                    </div>

                    <div class="flex items-center gap-1">
                        <button x-show="cart.length > 0" @click="clearCart()" title="Kosongkan keranjang"
                                class="flex h-7 w-7 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-100 hover:text-rose-600">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-3.5 w-3.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                            </svg>
                        </button>
                        <button class="flex h-7 w-7 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 lg:hidden" title="Tutup" @click="mobileCartOpen = false">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                </div>

                {{-- Keranjang kosong --}}
                <div x-show="cart.length === 0" class="flex flex-1 flex-col items-center justify-center gap-1.5 p-6 text-center">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.3" stroke="currentColor" class="h-8 w-8 text-slate-300">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13 5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4Zm-8 2a2 2 0 1 1-4 0 2 2 0 0 1 4 0Z" />
                    </svg>
                    <p class="text-xs font-medium text-slate-400">Pilih produk untuk mulai transaksi</p>
                </div>

                {{-- Item keranjang --}}
                <div x-show="cart.length > 0" class="min-h-0 flex-1 space-y-1.5 overflow-y-auto px-2.5 py-2">
                    <template x-for="item in cart" :key="item.id">
                        <div class="rounded-lg border border-slate-100 bg-slate-50/70 p-1.5">
                            <div class="flex items-center gap-2">
                                <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md border border-slate-200 bg-white text-[11px] font-semibold text-slate-600"
                                     x-text="item.name.charAt(0).toUpperCase()"></div>
                                <div class="min-w-0 flex-1 leading-tight">
                                    <p class="truncate text-xs font-medium text-slate-800" x-text="item.name"></p>
                                    <p class="text-[10px] text-slate-400 tabular-nums" x-text="priceFormat(item.price)"></p>
                                </div>
                                <div class="flex shrink-0 items-center gap-1">
                                    <button @click="changeQty(item, -1)" class="flex h-6 w-6 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-100 hover:text-slate-700">
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor" class="h-3 w-3"><path stroke-linecap="round" d="M5 12h14"/></svg>
                                    </button>
                                    <span class="w-5 text-center text-xs font-semibold text-slate-800 tabular-nums" x-text="item.qty"></span>
                                    <button @click="changeQty(item, 1)" class="flex h-6 w-6 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-100 hover:text-slate-700">
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor" class="h-3 w-3"><path stroke-linecap="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                                    </button>
                                </div>
                            </div>
                            <div class="mt-1 flex items-center justify-between gap-1.5 pl-9">
                                <span class="text-[10px] text-slate-400 tabular-nums">
                                    Netto <span class="font-medium text-slate-600" x-text="priceFormat(itemNet(item))"></span>
                                </span>
                                <div class="flex items-center gap-1">
                                    <span class="text-[10px] text-slate-400">Diskon</span>
                                    <input type="text" inputmode="numeric" placeholder="0"
                                           :value="item.discountValue || ''"
                                           @input="item.discountValue = parseNumber($event.target.value); $event.target.value = item.discountValue || ''"
                                           class="h-6 w-12 rounded-md border border-slate-200 bg-white px-1 text-right text-[10px] font-medium text-slate-700 outline-none focus:border-cyan-500 tabular-nums" />
                                    <button type="button" @click="toggleItemDiscount(item)" title="Ganti mode diskon item (Rp / %)"
                                            class="h-6 min-w-6 rounded-md border border-slate-200 bg-slate-50 px-1 text-[9px] font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                                            x-text="item.discountMode === 'nominal' ? 'Rp' : '%'"></button>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- Pembayaran --}}
                <div class="border-t border-slate-100 px-3.5 py-3">
                    <div class="space-y-1 border-b border-slate-100 pb-2.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Subtotal</span>
                            <span class="text-xs font-semibold text-slate-700 tabular-nums" x-text="priceFormat(subtotalPrice())"></span>
                        </div>
                        <div x-show="itemDiscountTotal() > 0" class="flex items-center justify-between">
                            <span class="text-[10px] font-medium text-slate-400">Setelah diskon item</span>
                            <span class="text-[11px] font-semibold text-slate-600 tabular-nums" x-text="priceFormat(netSubtotalPrice())"></span>
                        </div>

                        <div class="grid grid-cols-2 gap-2 pt-1 transition" :class="cart.length === 0 ? 'pointer-events-none opacity-50' : ''">
                            <div>
                                <label class="mb-0.5 block text-[10px] font-medium text-slate-500">Diskon transaksi</label>
                                <div class="flex gap-1">
                                    <input type="text" inputmode="numeric" placeholder="0" x-model.number="discountValue"
                                           @input="discountValue = parseNumber($event.target.value); $event.target.value = discountValue || ''"
                                           class="h-7 w-full rounded-md border border-slate-200 bg-white px-1.5 text-right text-[11px] font-medium text-slate-800 outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15 tabular-nums" />
                                    <button type="button" @click="toggleDiscountMode()" title="Ganti mode diskon (Rp / %)"
                                            class="h-7 min-w-8 rounded-md border border-slate-200 bg-slate-50 px-1.5 text-[10px] font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                                            x-text="discountMode === 'nominal' ? 'Rp' : '%'"></button>
                                </div>
                            </div>
                            <div>
                                <label class="mb-0.5 block text-[10px] font-medium text-slate-500">PPN (%)</label>
                                <input type="number" min="0" max="100" step="0.1" x-model.number="taxRate"
                                       class="h-7 w-full rounded-md border border-slate-200 bg-white px-1.5 text-right text-[11px] font-medium text-slate-800 outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15 tabular-nums" />
                            </div>
                        </div>

                        <div x-show="itemDiscountTotal() > 0" class="flex justify-between text-[11px] font-medium text-rose-600">
                            <span>Diskon item</span>
                            <span class="tabular-nums" x-text="'- ' + priceFormat(itemDiscountTotal())"></span>
                        </div>
                        <div x-show="discountAmount() > 0" class="flex justify-between text-[11px] font-medium text-rose-600">
                            <span>Diskon<span x-show="discountMode === 'percent'"> (<span x-text="discountValue || 0"></span>%)</span></span>
                            <span class="tabular-nums" x-text="'- ' + priceFormat(discountAmount())"></span>
                        </div>
                        <div x-show="taxAmount() > 0" class="flex justify-between text-[11px] font-medium text-slate-500">
                            <span>PPN <span x-text="taxRate"></span>%</span>
                            <span class="tabular-nums" x-text="priceFormat(taxAmount())"></span>
                        </div>
                    </div>

                    <div class="mt-2 flex items-center justify-between">
                        <span class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Total</span>
                        <span class="text-base font-semibold text-slate-900 tabular-nums" x-text="priceFormat(grandTotal())"></span>
                    </div>

                    <div class="mt-2 space-y-1.5 transition" :class="cart.length === 0 ? 'pointer-events-none opacity-50' : ''">
                        <template x-for="(payment, index) in payments" :key="index">
                            <div class="rounded-lg border border-slate-200 bg-slate-50/70 p-2">
                                <div class="flex items-center gap-1.5">
                                    <select x-model="payment.method"
                                            class="h-7 min-w-0 flex-1 rounded-md border border-slate-200 bg-white px-1.5 text-[11px] font-medium text-slate-700 outline-none focus:border-cyan-500">
                                        <template x-for="method in paymentMethods" :key="method.value">
                                            <option :value="method.value" x-text="method.label"></option>
                                        </template>
                                    </select>
                                    <div class="flex items-center gap-1">
                                        <span class="text-[10px] font-medium text-slate-400">Rp</span>
                                        <input type="text" inputmode="numeric" placeholder="0"
                                               :value="payment.amount || ''"
                                               @input="payment.amount = parseNumber($event.target.value); $event.target.value = payment.amount || ''"
                                               class="h-7 w-24 rounded-md border border-slate-200 bg-white px-2 text-right text-[12px] font-semibold text-slate-900 outline-none transition focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15 tabular-nums" />
                                    </div>
                                    <button type="button" x-show="payments.length > 1" @click="removePayment(index)"
                                            title="Hapus metode pembayaran"
                                            class="flex h-7 w-6 shrink-0 items-center justify-center rounded-md text-slate-400 transition hover:bg-white hover:text-rose-600">&times;</button>
                                </div>

                                <div x-show="payments.length === 1 && payment.method === 'cash'" class="mt-1.5 grid grid-cols-5 gap-1">
                                    <button type="button" @click="payment.amount = grandTotal()" :disabled="cart.length === 0"
                                            class="h-7 rounded-md border border-cyan-600 bg-cyan-600 px-0.5 text-[10px] font-semibold text-white transition hover:bg-cyan-700 disabled:cursor-not-allowed disabled:opacity-40">
                                        Pas
                                    </button>
                                    <template x-for="money in [5000, 10000, 20000, 50000]" :key="money">
                                        <button type="button" @click="payment.amount = (Number(payment.amount) || 0) + money"
                                                class="h-7 rounded-md border border-slate-200 bg-white px-0.5 text-[10px] font-medium text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700"
                                                x-text="'+' + numberFormat(money)"></button>
                                    </template>
                                </div>

                                <div x-show="payments.length === 1 && payment.method !== 'cash'" class="mt-1.5 flex items-center justify-between gap-2 text-[10px] text-slate-500">
                                    <span>Non-tunai: uang pas.</span>
                                    <button type="button" @click="payment.amount = grandTotal()"
                                            class="font-semibold text-cyan-600 hover:text-cyan-700">
                                        Isi pas Rp <span x-text="numberFormat(grandTotal())"></span>
                                    </button>
                                </div>
                            </div>
                        </template>

                        <button type="button" @click="addPayment()"
                                class="h-7 w-full rounded-md border border-dashed border-slate-300 bg-white text-[10px] font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700">
                            + Tambah pembayaran (split)
                        </button>
                    </div>

                    <div x-show="cart.length > 0 && paidTotal() >= grandTotal() && nonCashTotal() <= grandTotal()"
                         class="mt-2 flex items-center justify-between rounded-lg border border-emerald-200 bg-emerald-50 px-2.5 py-2">
                        <span class="text-[11px] font-semibold uppercase tracking-wide text-emerald-700" x-text="change() > 0 ? 'Kembalian' : 'Uang pas'"></span>
                        <span class="text-[13px] font-semibold text-emerald-700 tabular-nums" x-text="priceFormat(change())"></span>
                    </div>
                    <div x-show="cart.length > 0 && paidTotal() > 0 && paidTotal() < grandTotal()"
                         class="mt-2 rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-2 text-center text-[11px] font-semibold text-rose-700"
                         x-text="'Kurang ' + priceFormat(grandTotal() - paidTotal())"></div>
                    <div x-show="cart.length > 0 && nonCashTotal() > grandTotal()"
                         class="mt-2 rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-2 text-center text-[11px] font-semibold text-rose-700">
                        Pembayaran non-tunai melebihi total belanja.
                    </div>

                    <button
                        @click="submit()"
                        :disabled="!canSubmit() || submitting"
                        class="mt-2.5 flex h-10 w-full items-center justify-center gap-2 rounded-xl text-[13px] font-semibold text-white transition"
                        :class="canSubmit() && !submitting ? 'bg-cyan-600 shadow-[0_2px_4px_rgba(8,145,178,0.25),0_12px_20px_-12px_rgba(8,145,178,0.6)] hover:bg-cyan-700' : 'cursor-not-allowed bg-slate-200 text-slate-400'">
                        <span x-show="!submitting">Bayar</span>
                        <span x-show="submitting" class="inline-flex items-center gap-2">
                            <x-spinner class="h-3.5 w-3.5" light />
                            Memproses...
                        </span>
                    </button>
                </div>
            </div>
        </div>

        {{-- Tombol keranjang (mobile) --}}
        <button class="fixed bottom-16 right-3 z-20 flex h-11 w-11 items-center justify-center rounded-full bg-cyan-600 text-white shadow-lg shadow-cyan-600/25 lg:hidden"
                @click="mobileCartOpen = true">
            <span class="relative">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-5 w-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13 5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4Zm-8 2a2 2 0 1 1-4 0 2 2 0 0 1 4 0Z" />
                </svg>
                <span x-show="itemsCount() > 0" class="absolute -right-2 -top-1.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-white px-1 text-[10px] font-bold text-cyan-600"
                      x-text="itemsCount()"></span>
            </span>
        </button>

        {{-- Modal struk --}}
        <div x-show="receipt" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 backdrop-blur-sm">
            <div class="w-full max-w-[320px] overflow-hidden rounded-xl bg-white shadow-xl">
                <div class="p-4">
                    <div class="text-center">
                        <span class="mx-auto flex h-9 w-9 items-center justify-center rounded-full bg-emerald-50 text-emerald-600">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-4.5 w-4.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                            </svg>
                        </span>
                        <h2 class="mt-2 text-[13px] font-semibold tracking-tight text-slate-900">Transaksi Berhasil</h2>
                        <p class="mt-0.5 text-[11px] text-slate-400">Struk pembayaran</p>
                    </div>

                    <div class="mt-3 flex justify-between font-mono text-[10px] text-slate-400">
                        <span x-text="'No: ' + (receipt?.receipt_no || '')"></span>
                        <span x-text="receipt?.date || ''"></span>
                    </div>
                    <hr class="my-2 border-dashed border-slate-200">

                    <table class="w-full text-[11px]">
                        <tbody class="text-slate-600">
                            <template x-for="item in (receipt?.items || [])" :key="item.name">
                                <tr class="align-top">
                                    <td class="py-1">
                                        <span class="font-medium text-slate-800" x-text="item.name"></span><br>
                                        <small class="text-slate-400 tabular-nums" x-text="priceFormat(item.price) + ' x ' + item.qty"></small>
                                        <template x-if="(item.discount || 0) > 0">
                                            <div>
                                                <small class="text-rose-500 tabular-nums" x-text="'Diskon - ' + priceFormat(item.discount)"></small>
                                            </div>
                                        </template>
                                    </td>
                                    <td class="whitespace-nowrap py-1 text-right tabular-nums" x-text="priceFormat(item.net_subtotal ?? item.subtotal)"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                    <hr class="my-2 border-dashed border-slate-200">

                    <div class="space-y-1 text-[11px] font-medium text-slate-600">
                        <div class="flex justify-between"><span>Subtotal</span><span class="tabular-nums" x-text="priceFormat(receipt?.subtotal || 0)"></span></div>
                        <div x-show="(receipt?.discount || 0) > 0" class="flex justify-between text-rose-600"><span>Total diskon</span><span class="tabular-nums" x-text="'- ' + priceFormat(receipt?.discount || 0)"></span></div>
                        <div x-show="(receipt?.tax || 0) > 0" class="flex justify-between"><span>PPN <span x-text="receipt?.tax_rate || 0"></span>%</span><span class="tabular-nums" x-text="priceFormat(receipt?.tax || 0)"></span></div>
                        <div class="flex justify-between border-t border-dashed border-slate-200 pt-1"><span>Total</span><span class="tabular-nums" x-text="priceFormat(receipt?.total || 0)"></span></div>
                        <template x-if="(receipt?.payments?.length || 0) > 1">
                            <div class="space-y-0.5">
                                <template x-for="p in (receipt?.payments || [])" :key="p.method + '-' + p.amount">
                                    <div class="flex justify-between"><span x-text="p.method_label"></span><span class="tabular-nums" x-text="priceFormat(p.amount)"></span></div>
                                </template>
                            </div>
                        </template>
                        <template x-if="(receipt?.payments?.length || 0) <= 1">
                            <div class="flex justify-between"><span x-text="receipt?.payment_method_label || ''"></span><span class="tabular-nums" x-text="priceFormat(receipt?.cash || 0)"></span></div>
                        </template>
                        <div x-show="(receipt?.change || 0) > 0" class="flex justify-between text-xs font-semibold text-emerald-700"><span>Kembalian</span><span class="tabular-nums" x-text="priceFormat(receipt?.change || 0)"></span></div>
                    </div>
                </div>

                <div class="flex gap-2 p-4 pt-0">
                    <a :href="receipt?.receipt_url || '#'" target="_blank" rel="noopener" class="btn btn-ghost h-9 flex-1">
                        Cetak Struk
                    </a>
                    <button @click="newSale(); mobileCartOpen = false" class="btn btn-primary h-9 flex-1">
                        Transaksi Baru
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        function kasir() {
            return {
                products: @json($products),
                defaultTaxRate: @json($defaultTaxRate),
                keyword: '',
                activeCategory: 'all',
                cart: [],
                discountValue: null,
                discountMode: 'nominal',
                taxRate: @json($defaultTaxRate),
                payments: [{ method: 'cash', amount: null }],
                paymentMethods: [
                    { value: 'cash', label: 'Tunai' },
                    { value: 'qris', label: 'QRIS' },
                    { value: 'transfer', label: 'Transfer' },
                    { value: 'card', label: 'Kartu' },
                ],
                submitting: false,
                receipt: null,
                mobileCartOpen: false,

                filteredProducts() {
                    const q = this.keyword.toLowerCase().trim();
                    const category = this.activeCategory;
                    return this.products.filter(p =>
                        (category === 'all' || (p.category || '') === category) &&
                        (!q ||
                            p.name.toLowerCase().includes(q) ||
                            (p.category || '').toLowerCase().includes(q) ||
                            p.sku.toLowerCase().includes(q))
                    );
                },

                categories() {
                    return [...new Set(this.products.map(p => (p.category || '').trim()).filter(Boolean))].sort();
                },

                cartQty(productId) {
                    const item = this.cart.find(i => i.id === productId);
                    return item ? item.qty : 0;
                },

                addToCart(product) {
                    const item = this.cart.find(i => i.id === product.id);
                    if (item) {
                        if (item.qty >= product.stock) return;
                        item.qty++;
                    } else {
                        this.cart.push({
                            id: product.id, name: product.name, price: product.price, stock: product.stock, qty: 1,
                            discountValue: null, discountMode: 'nominal',
                        });
                    }
                },

                changeQty(item, delta) {
                    item.qty += delta;
                    if (item.qty <= 0) this.cart = this.cart.filter(i => i !== item);
                    if (item.qty > item.stock) item.qty = item.stock;
                },

                clearCart() {
                    this.cart = [];
                    this.payments = [{ method: 'cash', amount: null }];
                    this.discountValue = null;
                },

                itemsCount() {
                    return this.cart.reduce((sum, i) => sum + i.qty, 0);
                },

                subtotalPrice() {
                    return this.cart.reduce((sum, i) => sum + i.price * i.qty, 0);
                },

                // Diskon nominal satu baris keranjang (mode Rp atau %).
                itemDiscountAmount(item) {
                    const gross = item.price * item.qty;
                    const value = Number(item.discountValue) || 0;
                    if (value <= 0 || gross <= 0) return 0;
                    const amount = item.discountMode === 'percent'
                        ? Math.round(gross * Math.min(value, 100) / 100)
                        : Math.round(value);
                    return Math.min(gross, Math.max(0, amount));
                },

                itemDiscountTotal() {
                    return this.cart.reduce((sum, item) => sum + this.itemDiscountAmount(item), 0);
                },

                itemNet(item) {
                    return item.price * item.qty - this.itemDiscountAmount(item);
                },

                netSubtotalPrice() {
                    return this.subtotalPrice() - this.itemDiscountTotal();
                },

                discountAmount() {
                    const subtotal = this.netSubtotalPrice();
                    const value = Number(this.discountValue) || 0;
                    if (value <= 0 || subtotal <= 0) return 0;
                    const amount = this.discountMode === 'percent'
                        ? Math.round(subtotal * Math.min(value, 100) / 100)
                        : Math.round(value);
                    return Math.min(subtotal, Math.max(0, amount));
                },

                taxAmount() {
                    const rate = Math.max(0, Math.min(100, Number(this.taxRate) || 0));
                    return Math.round((this.netSubtotalPrice() - this.discountAmount()) * rate / 100);
                },

                grandTotal() {
                    return this.netSubtotalPrice() - this.discountAmount() + this.taxAmount();
                },

                toggleDiscountMode() {
                    this.discountMode = this.discountMode === 'nominal' ? 'percent' : 'nominal';
                    this.discountValue = null;
                },

                toggleItemDiscount(item) {
                    item.discountMode = item.discountMode === 'nominal' ? 'percent' : 'nominal';
                    item.discountValue = null;
                },

                paidTotal() {
                    return this.payments.reduce((sum, p) => sum + (Number(p.amount) || 0), 0);
                },

                nonCashTotal() {
                    return this.payments.reduce((sum, p) => sum + (p.method !== 'cash' ? (Number(p.amount) || 0) : 0), 0);
                },

                change() {
                    return Math.max(0, this.paidTotal() - this.grandTotal());
                },

                addPayment() {
                    const remaining = Math.max(0, this.grandTotal() - this.paidTotal());
                    this.payments.push({ method: 'qris', amount: remaining > 0 ? remaining : null });
                },

                removePayment(index) {
                    if (this.payments.length > 1) this.payments.splice(index, 1);
                },

                canSubmit() {
                    return this.cart.length > 0
                        && this.payments.length > 0
                        && this.payments.every(p => Number(p.amount) > 0)
                        && this.paidTotal() >= this.grandTotal()
                        && this.nonCashTotal() <= this.grandTotal();
                },

                priceFormat(value) {
                    return 'Rp ' + this.numberFormat(value);
                },

                numberFormat(value) {
                    return Number(value || 0).toLocaleString('id-ID');
                },

                parseNumber(value) {
                    const digits = String(value).replace(/\D/g, '');
                    return digits ? parseInt(digits, 10) : null;
                },

                async submit() {
                    if (!this.canSubmit() || this.submitting) return;
                    this.submitting = true;

                    try {
                        const response = await fetch('{{ route('kasir.store') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                                'Accept': 'application/json',
                            },
                            body: JSON.stringify({
                                items: this.cart.map(i => ({
                                    product_id: i.id,
                                    qty: i.qty,
                                    discount: this.itemDiscountAmount(i),
                                })),
                                payments: this.payments.map(p => ({ method: p.method, amount: Number(p.amount) || 0 })),
                                discount: this.discountAmount(),
                                tax_rate: Number(this.taxRate) || 0,
                            }),
                        });

                        const data = await response.json();

                        if (!response.ok) {
                            alert(data.message || 'Terjadi kesalahan.');
                            return;
                        }

                        // Kurangi stok lokal agar tampilan ikut berkurang.
                        this.cart.forEach(item => {
                            const product = this.products.find(p => p.id === item.id);
                            if (product) product.stock -= item.qty;
                        });

                        this.receipt = data;
                    } catch (error) {
                        alert('Tidak dapat terhubung ke server.');
                    } finally {
                        this.submitting = false;
                    }
                },

                newSale() {
                    this.receipt = null;
                    this.taxRate = this.defaultTaxRate;
                    this.discountMode = 'nominal';
                    this.clearCart();
                },
            };
        }
    </script>
</x-app-layout>
