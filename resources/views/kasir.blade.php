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
                        <button type="button" @click="billModalOpen = true" title="Pesanan terbuka"
                                class="flex h-7 items-center gap-1 rounded-md border border-slate-200 bg-white px-2 text-[10px] font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700">
                            <x-icon name="clipboard" class="h-3 w-3" />
                            <span>Pesanan</span>
                            <span class="rounded-full bg-cyan-600 px-1.5 text-[9px] font-bold leading-4 text-white" x-text="openBills.length"></span>
                        </button>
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

                {{-- Tipe pesanan & identitas pelanggan --}}
                <div class="border-b border-slate-100 px-3.5 py-2.5">
                    <div class="grid grid-cols-3 gap-1 rounded-lg bg-slate-100 p-1">
                        <template x-for="type in orderTypeList" :key="type.value">
                            <button type="button" @click="orderType = type.value"
                                    class="rounded-md px-1 py-1 text-[10px] font-semibold transition"
                                    :class="orderType === type.value ? 'bg-white text-cyan-700 shadow-sm' : 'text-slate-500 hover:text-slate-700'"
                                    x-text="type.label"></button>
                        </template>
                    </div>
                    {{-- Pilihan meja dari master meja (bila sudah diatur admin) --}}
                    <div x-show="orderType === 'dine_in' && tables.length > 0" class="mt-1.5">
                        <div class="flex items-center justify-between">
                            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Pilih meja</p>
                            <p class="text-[10px] font-medium" :class="tableNumber ? 'text-cyan-700' : 'text-slate-400'"
                               x-text="tableNumber ? 'Terpilih: Meja ' + tableNumber : 'Belum dipilih'"></p>
                        </div>
                        <div class="mt-1 grid max-h-24 grid-cols-5 gap-1 overflow-y-auto pr-0.5">
                            <template x-for="table in tables" :key="table.number">
                                <button type="button" @click="tableNumber = table.number"
                                        :title="(isTableOccupied(table.number) ? 'Terisi' : 'Kosong') + (table.capacity ? ' · ' + table.capacity + ' kursi' : '')"
                                        class="rounded-md border px-1 py-1 text-[11px] font-semibold tabular-nums transition"
                                        :class="tableNumber === table.number
                                            ? 'border-cyan-500 bg-cyan-50 text-cyan-700'
                                            : (isTableOccupied(table.number) ? 'border-amber-200 bg-amber-50 text-amber-700 hover:border-amber-300' : 'border-slate-200 bg-white text-slate-600 hover:border-cyan-300')"
                                        x-text="table.number"></button>
                            </template>
                        </div>
                    </div>

                    <div class="mt-1.5 grid gap-1.5" :class="(orderType === 'dine_in' && tables.length === 0) ? 'grid-cols-2' : 'grid-cols-1'">
                        <input x-show="orderType === 'dine_in' && tables.length === 0" type="text" x-model="tableNumber" maxlength="20"
                               placeholder="No. meja"
                               class="h-7 w-full rounded-md border border-slate-200 bg-white px-2 text-[11px] text-slate-700 outline-none focus:border-cyan-500" />
                        <input type="text" x-model="customerName" maxlength="100"
                               :placeholder="orderType === 'delivery' ? 'Nama penerima' : 'Nama pelanggan'"
                               class="h-7 w-full rounded-md border border-slate-200 bg-white px-2 text-[11px] text-slate-700 outline-none focus:border-cyan-500" />
                    </div>
                    <input type="text" x-model="orderNote" maxlength="255" placeholder="Catatan pesanan (mis. tanpa sambal)"
                           class="mt-1.5 h-7 w-full rounded-md border border-slate-200 bg-white px-2 text-[11px] text-slate-700 outline-none focus:border-cyan-500" />

                    {{-- Pelanggan / member --}}
                    <div class="mt-1.5">
                        <template x-if="customer">
                            <div class="flex items-center justify-between gap-2 rounded-md border border-cyan-200 bg-cyan-50/70 px-2 py-1">
                                <div class="min-w-0 text-[11px] leading-tight">
                                    <p class="truncate font-semibold text-cyan-800" x-text="customer.name"></p>
                                    <p class="text-[10px] text-cyan-700" x-text="(customer.phone || 'Tanpa no. HP') + ' · ' + customer.points + ' poin'"></p>
                                </div>
                                <button type="button" @click="clearCustomer()" title="Lepas pelanggan"
                                        class="flex h-6 w-6 shrink-0 items-center justify-center rounded text-cyan-700 hover:bg-cyan-100">
                                    <x-icon name="x-mark" class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </template>
                        <div x-show="!customer" class="relative">
                            <input type="text" x-model="customerQuery" @input.debounce.300ms="searchCustomers()" @focus="searchCustomers()"
                                   @keydown.escape="customerResults = []" placeholder="Cari member (nama / no. HP)"
                                   class="h-7 w-full rounded-md border border-slate-200 bg-white px-2 text-[11px] text-slate-700 outline-none focus:border-cyan-500" />
                            <div x-show="customerQuery.trim() !== '' && (customerResults.length > 0 || !customerSearching)" x-cloak
                                 @click.outside="customerResults = []"
                                 class="absolute inset-x-0 top-full z-20 mt-1 max-h-56 overflow-y-auto rounded-md border border-slate-200 bg-white shadow-lg">
                                <template x-for="result in customerResults" :key="result.id">
                                    <button type="button" @click="selectCustomer(result)"
                                            class="flex w-full items-center justify-between gap-2 px-2 py-1.5 text-left text-[11px] hover:bg-slate-50">
                                        <span class="min-w-0">
                                            <span class="block truncate font-medium text-slate-800" x-text="result.name"></span>
                                            <span class="block text-[10px] text-slate-400" x-text="result.phone || 'Tanpa no. HP'"></span>
                                        </span>
                                        <span class="shrink-0 text-[10px] font-semibold text-cyan-700" x-text="result.points + ' poin'"></span>
                                    </button>
                                </template>
                                <button type="button" @click="quickAddCustomer()" :disabled="customerSaving"
                                        class="flex w-full items-center gap-1 border-t border-slate-100 px-2 py-1.5 text-left text-[11px] font-semibold text-cyan-700 hover:bg-cyan-50">
                                    <x-icon name="plus" class="h-3 w-3" />
                                    <span x-text="'Tambah pelanggan baru: ' + customerQuery.trim()"></span>
                                </button>
                            </div>
                        </div>
                    </div>
                    <p x-show="activeBill" x-cloak
                       class="mt-1.5 flex items-center justify-between rounded-md border border-amber-200 bg-amber-50 px-2 py-1 text-[10px] font-medium text-amber-800">
                        <span>Mengedit pesanan <span class="font-mono" x-text="activeBill?.code"></span></span>
                        <button type="button" @click="releaseBill()" class="font-semibold text-amber-700 underline hover:text-amber-900">Lepas</button>
                    </p>
                    <p x-show="flash" x-cloak x-text="flash"
                       class="mt-1.5 rounded-md border border-emerald-200 bg-emerald-50 px-2 py-1 text-[10px] font-medium text-emerald-700"></p>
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
                    <template x-for="item in cart" :key="item.lineId">
                        <div class="rounded-lg border border-slate-100 bg-slate-50/70 p-1.5">
                            <div class="flex items-center gap-2">
                                <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md border border-slate-200 bg-white text-[11px] font-semibold text-slate-600"
                                     x-text="item.name.charAt(0).toUpperCase()"></div>
                                <div class="min-w-0 flex-1 leading-tight">
                                    <p class="truncate text-xs font-medium text-slate-800" x-text="item.name"></p>
                                    <p x-show="item.modifierLabel" class="truncate text-[10px] text-cyan-700" x-text="item.modifierLabel" :title="item.modifierLabel"></p>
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
                            <div class="mt-1 pl-9">
                                <input type="text" :value="item.note" @input="item.note = $event.target.value" maxlength="255"
                                       placeholder="Catatan item (mis. tanpa es)"
                                       class="h-6 w-full rounded-md border border-slate-200 bg-white px-1.5 text-[10px] text-slate-600 outline-none focus:border-cyan-500" />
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
                        <div class="pt-1">
                            <template x-if="!voucher">
                                <div class="flex gap-1">
                                    <input type="text" x-model="voucherCode" @keydown.enter.prevent="applyVoucher()" maxlength="32" placeholder="Kode voucher"
                                           class="h-7 min-w-0 flex-1 rounded-md border border-slate-200 bg-white px-2 font-mono text-[11px] uppercase text-slate-700 outline-none focus:border-cyan-500" />
                                    <button type="button" @click="applyVoucher()" :disabled="!voucherCode.trim() || voucherChecking || cart.length === 0"
                                            class="h-7 rounded-md border border-slate-200 bg-white px-2 text-[11px] font-semibold text-slate-600 transition hover:border-cyan-400 hover:text-cyan-700 disabled:opacity-40">Pakai</button>
                                </div>
                            </template>
                            <template x-if="voucher">
                                <div class="flex items-center justify-between gap-2 text-[11px] font-medium text-violet-700">
                                    <span class="flex min-w-0 items-center gap-1">
                                        <span class="truncate font-mono" x-text="voucher.code"></span>
                                        <button type="button" @click="removeVoucher()" title="Lepas voucher" class="text-slate-400 hover:text-rose-600"><x-icon name="x-mark" class="h-3 w-3" /></button>
                                    </span>
                                    <span class="tabular-nums" x-text="voucherDiscount() > 0 ? '- ' + priceFormat(voucherDiscount()) : 'min. ' + priceFormat(voucher.min_spend)"></span>
                                </div>
                            </template>
                            <p x-show="voucherError" x-cloak class="mt-0.5 text-[10px] text-rose-600" x-text="voucherError"></p>
                        </div>
                        <div x-show="customer && loyalty.point_value > 0 && customer.points > 0" x-cloak class="flex items-center justify-between gap-2 text-[11px] font-medium text-cyan-700">
                            <span class="flex items-center gap-1">
                                Tukar poin
                                <input type="text" inputmode="numeric" placeholder="0"
                                       :value="redeemPoints || ''"
                                       @input="redeemPoints = Math.min(parseNumber($event.target.value) || 0, maxRedeemablePoints()); $event.target.value = redeemPoints || ''"
                                       class="h-6 w-14 rounded-md border border-cyan-200 bg-white px-1 text-right text-[10px] text-slate-700 outline-none focus:border-cyan-500 tabular-nums" />
                                <span class="text-[10px] text-slate-400" x-text="'maks ' + maxRedeemablePoints()"></span>
                            </span>
                            <span class="tabular-nums" x-show="pointsDiscount() > 0" x-text="'- ' + priceFormat(pointsDiscount())"></span>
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

                    <button type="button" x-show="cart.length > 0" @click="saveBill()" :disabled="savingBill"
                            class="mt-2.5 flex h-9 w-full items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white text-[12px] font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700 disabled:opacity-50">
                        <x-icon name="clipboard" class="h-3.5 w-3.5" />
                        <span x-show="!savingBill">Simpan Pesanan (belum bayar)</span>
                        <span x-show="savingBill">Menyimpan...</span>
                    </button>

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

        {{-- Modal pesanan terbuka --}}
        <div x-show="billModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 backdrop-blur-sm"
             @click.self="billModalOpen = false">
            <div class="w-full max-w-lg overflow-hidden rounded-xl bg-white shadow-xl">
                <div class="flex items-start justify-between gap-2 border-b border-slate-100 px-4 py-3">
                    <div>
                        <h2 class="text-[13px] font-semibold text-slate-900">Pesanan terbuka</h2>
                        <p class="mt-0.5 text-[11px] text-slate-400">Pesanan yang belum dibayar. Buka untuk menambah item atau melunasi.</p>
                    </div>
                    <button type="button" @click="billModalOpen = false" title="Tutup"
                            class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-100 hover:text-slate-600">
                        <x-icon name="x-mark" class="h-4 w-4" />
                    </button>
                </div>
                <div class="max-h-[60vh] overflow-y-auto p-3">
                    <p x-show="openBills.length === 0" class="py-8 text-center text-xs text-slate-400">
                        <x-icon name="inbox" class="mx-auto mb-1.5 block h-6 w-6 text-slate-300" />
                        Belum ada pesanan terbuka.
                    </p>
                    <div class="space-y-2">
                        <template x-for="bill in openBills" :key="bill.id">
                            <div class="rounded-xl border border-slate-200 p-2.5">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="text-xs font-semibold text-slate-800">
                                            <span class="font-mono text-[11px] text-slate-500" x-text="bill.code"></span>
                                            <span> · </span>
                                            <span x-text="bill.label"></span>
                                            <span x-show="bill.source === 'qr'" class="ml-1 rounded bg-cyan-50 px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wide text-cyan-700"
                                                  title="Dipesan sendiri oleh pelanggan lewat QR meja">QR</span>
                                        </p>
                                        <p class="mt-0.5 text-[11px] text-slate-500"
                                           x-text="bill.items_count + ' item · ' + priceFormat(bill.total) + (bill.updated_at ? ' · ' + bill.updated_at : '')"></p>
                                    </div>
                                    <div class="flex shrink-0 items-center gap-1">
                                        <button type="button" @click="openBill(bill)"
                                                class="h-7 rounded-md bg-cyan-600 px-2.5 text-[11px] font-semibold text-white transition hover:bg-cyan-700">Buka</button>
                                        <button type="button" x-show="tables.length > 0" @click="movingBillId = movingBillId === bill.id ? null : bill.id"
                                                title="Pindah meja"
                                                class="flex h-7 w-7 items-center justify-center rounded-md text-slate-400 transition hover:bg-cyan-50 hover:text-cyan-700">
                                            <x-icon name="arrows-right-left" class="h-3.5 w-3.5" />
                                        </button>
                                        <button type="button" x-show="openBills.length > 1" @click="toggleMerge(bill)" title="Gabung pesanan"
                                                class="flex h-7 w-7 items-center justify-center rounded-md text-slate-400 transition hover:bg-amber-50 hover:text-amber-700">
                                            <x-icon name="arrows-pointing-in" class="h-3.5 w-3.5" />
                                        </button>
                                        <button type="button" x-show="bill.items_count > 1" @click="toggleSplit(bill)" title="Pisah pesanan"
                                                class="flex h-7 w-7 items-center justify-center rounded-md text-slate-400 transition hover:bg-violet-50 hover:text-violet-700">
                                            <x-icon name="scissors" class="h-3.5 w-3.5" />
                                        </button>
                                        <button type="button" @click="deleteBill(bill)" title="Hapus pesanan"
                                                class="flex h-7 w-7 items-center justify-center rounded-md text-slate-400 transition hover:bg-rose-50 hover:text-rose-600">
                                            <x-icon name="trash" class="h-3.5 w-3.5" />
                                        </button>
                                    </div>
                                </div>
                                <div x-show="movingBillId === bill.id" x-cloak class="mt-2 rounded-lg border border-cyan-200 bg-cyan-50/60 p-1.5">
                                    <p class="mb-1 text-[10px] font-semibold uppercase tracking-wide text-cyan-700">Pindah ke meja</p>
                                    <div class="flex flex-wrap gap-1">
                                        <template x-for="table in tables" :key="table.number">
                                            <button type="button" x-show="table.number !== bill.table_number && !isTableOccupied(table.number)"
                                                    @click="moveBill(bill, table.number)"
                                                    class="rounded-md border border-slate-200 bg-white px-2 py-1 text-[11px] font-semibold text-slate-600 tabular-nums transition hover:border-cyan-400 hover:text-cyan-700"
                                                    x-text="'Meja ' + table.number"></button>
                                        </template>
                                    </div>
                                    <p class="mt-1 text-[10px] text-slate-400">Hanya meja kosong yang ditampilkan.</p>
                                </div>
                                <div x-show="mergingBillId === bill.id" x-cloak class="mt-2 rounded-lg border border-amber-200 bg-amber-50/60 p-1.5">
                                    <p class="mb-1 text-[10px] font-semibold uppercase tracking-wide text-amber-700">Gabung pesanan lain ke pesanan ini</p>
                                    <div class="flex flex-wrap gap-1">
                                        <template x-for="other in openBills.filter(b => b.id !== bill.id)" :key="other.id">
                                            <button type="button" @click="mergeBill(bill, other)"
                                                    class="rounded-md border border-slate-200 bg-white px-2 py-1 text-[11px] font-semibold text-slate-600 transition hover:border-amber-400 hover:text-amber-700"
                                                    x-text="other.code + ' · ' + other.label + ' · ' + priceFormat(other.total)"></button>
                                        </template>
                                    </div>
                                    <p class="mt-1 text-[10px] text-slate-400">Pesanan yang dipilih akan digabung ke pesanan ini lalu dihapus.</p>
                                </div>
                                <div x-show="splittingBillId === bill.id" x-cloak class="mt-2 rounded-lg border border-violet-200 bg-violet-50/60 p-1.5">
                                    <p class="mb-1 text-[10px] font-semibold uppercase tracking-wide text-violet-700">Pisah item ke pesanan baru</p>
                                    <div class="space-y-1">
                                        <template x-for="item in bill.items" :key="item.id">
                                            <div class="flex items-center justify-between gap-2 rounded-md bg-white px-2 py-1">
                                                <div class="min-w-0">
                                                    <p class="truncate text-[11px] font-semibold text-slate-700" x-text="item.name + (item.modifiers ? ' [' + item.modifiers + ']' : '') + (item.note ? ' (' + item.note + ')' : '')"></p>
                                                    <p class="text-[10px] text-slate-400" x-text="'Qty ' + item.qty + ' · ' + priceFormat(item.price)"></p>
                                                </div>
                                                <div class="flex shrink-0 items-center gap-1">
                                                    <button type="button" @click="changeSplitQty(item, -1)" title="Kurangi"
                                                            class="flex h-6 w-6 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-100 hover:text-slate-600">
                                                        <x-icon name="minus" class="h-3 w-3" />
                                                    </button>
                                                    <span class="w-6 text-center text-[11px] font-semibold text-slate-700 tabular-nums" x-text="splitQty(item)"></span>
                                                    <button type="button" @click="changeSplitQty(item, 1)" title="Tambah"
                                                            class="flex h-6 w-6 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-100 hover:text-slate-600">
                                                        <x-icon name="plus" class="h-3 w-3" />
                                                    </button>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                    <div class="mt-1.5 flex items-center justify-between gap-2">
                                        <p class="text-[10px] text-slate-400">Sisakan minimal 1 item di pesanan asal.</p>
                                        <button type="button" @click="splitBill(bill)" :disabled="splitSelectedCount() === 0 || splittingBusy"
                                                class="h-7 shrink-0 rounded-md bg-violet-600 px-2.5 text-[11px] font-semibold text-white transition hover:bg-violet-700 disabled:cursor-not-allowed disabled:opacity-40">
                                            <span x-text="splittingBusy ? 'Memisah...' : 'Pisah (' + splitSelectedCount() + ')'"></span>
                                        </button>
                                    </div>
                                </div>
                                <p class="mt-1 truncate text-[10px] text-slate-400"
                                   x-text="bill.items.map(i => i.qty + 'x ' + i.name + (i.modifiers ? ' [' + i.modifiers + ']' : '') + (i.note ? ' (' + i.note + ')' : '')).join(', ')"></p>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        {{-- Modal pilih varian / tambahan --}}
        <div x-show="modifierProduct" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 backdrop-blur-sm"
             @keydown.escape.window="modifierProduct = null">
            <div class="flex max-h-[90vh] w-full max-w-sm flex-col overflow-hidden rounded-xl bg-white shadow-xl" @click.outside="modifierProduct = null">
                <div class="border-b border-slate-100 px-4 py-3">
                    <h2 class="text-[13px] font-semibold tracking-tight text-slate-900" x-text="modifierProduct?.name"></h2>
                    <p class="text-[11px] text-slate-400" x-text="'Harga dasar ' + priceFormat(modifierProduct?.price || 0)"></p>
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
                                            class="flex w-full items-center justify-between rounded-lg border px-2.5 py-2 text-left text-xs transition"
                                            :class="(modifierSelection[group.id] || []).includes(option.id) ? 'border-cyan-500 bg-cyan-50 text-cyan-800' : 'border-slate-200 text-slate-700 hover:border-cyan-300'">
                                        <span class="font-medium" x-text="option.name"></span>
                                        <span class="tabular-nums text-slate-500" x-text="option.price > 0 ? '+' + priceFormat(option.price) : 'Gratis'"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
                <div class="flex items-center gap-2 border-t border-slate-100 px-4 py-3">
                    <button type="button" @click="modifierProduct = null" class="btn btn-ghost h-9 flex-1">Batal</button>
                    <button type="button" @click="confirmModifiers()" :disabled="!modifierSelectionValid()"
                            class="btn btn-primary h-9 flex-1 disabled:cursor-not-allowed disabled:opacity-40">
                        <span x-text="'Tambah · ' + priceFormat((modifierProduct?.price || 0) + modifierSelectionExtra())"></span>
                    </button>
                </div>
            </div>
        </div>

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
                    <div x-show="receipt?.order_label" class="mt-1 font-mono text-[10px] text-slate-500" x-text="receipt?.order_label"></div>
                    <div x-show="receipt?.order_note" class="mt-0.5 font-mono text-[10px] text-slate-400" x-text="'Catatan: ' + (receipt?.order_note || '')"></div>
                    <hr class="my-2 border-dashed border-slate-200">

                    <table class="w-full text-[11px]">
                        <tbody class="text-slate-600">
                            <template x-for="(item, index) in (receipt?.items || [])" :key="index">
                                <tr class="align-top">
                                    <td class="py-1">
                                        <span class="font-medium text-slate-800" x-text="item.name"></span><br>
                                        <small class="text-slate-400 tabular-nums" x-text="priceFormat(item.price) + ' x ' + item.qty"></small>
                                        <template x-if="(item.discount || 0) > 0">
                                            <div>
                                                <small class="text-rose-500 tabular-nums" x-text="'Diskon - ' + priceFormat(item.discount)"></small>
                                            </div>
                                        </template>
                                        <template x-if="item.modifiers">
                                            <div><small class="text-cyan-700" x-text="'+ ' + item.modifiers"></small></div>
                                        </template>
                                        <template x-if="item.note">
                                            <div><small class="text-slate-400" x-text="'Catatan: ' + item.note"></small></div>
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
 <div x-show="(receipt?.voucher_discount || 0) > 0" class="flex justify-between text-[10px] text-violet-700"><span x-text="'termasuk voucher ' + (receipt?.voucher_code || '')"></span><span class="tabular-nums" x-text="priceFormat(receipt?.voucher_discount || 0)"></span></div>
                        <div x-show="(receipt?.points_discount || 0) > 0" class="flex justify-between text-[10px] text-cyan-700"><span x-text="'termasuk tukar ' + (receipt?.points_redeemed || 0) + ' poin'"></span><span class="tabular-nums" x-text="priceFormat(receipt?.points_discount || 0)"></span></div>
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
                        <div x-show="receipt?.customer" class="mt-1 rounded-md bg-cyan-50 px-2 py-1 text-[10px] text-cyan-800">
                            <span x-text="(receipt?.customer?.name || '') + ((receipt?.points_earned || 0) > 0 ? ' · +' + receipt.points_earned + ' poin' : '')"></span>
                            <span class="block" x-text="'Saldo poin: ' + (receipt?.customer?.points ?? 0)"></span>
                        </div>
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
                lineSeq: 0,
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
                orderType: 'dine_in',
                orderTypeList: @json(collect($orderTypes)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()),
                tableNumber: '',
                customerName: '',
                orderNote: '',
                tables: @json($tables),
                prefill: @json($prefill),
                openBills: @json($openBills),
                activeBill: null,
                movingBillId: null,
                mergingBillId: null,
                splittingBillId: null,
                splitSelection: {},
                splittingBusy: false,
                billModalOpen: false,
                savingBill: false,
                flash: null,
                submitting: false,
                receipt: null,
                mobileCartOpen: false,
                modifierProduct: null,
                modifierSelection: {},
                loyalty: @json($loyalty),
                customer: null,
                customerQuery: '',
                customerResults: [],
                customerSearching: false,
                customerSaving: false,
                redeemPoints: null,
                voucher: null,
                voucherCode: '',
                voucherChecking: false,
                voucherError: null,

                init() {
                    if (this.prefill?.table_number) {
                        this.orderType = 'dine_in';
                        this.tableNumber = this.prefill.table_number;
                    }

                    if (this.prefill?.customer_name) {
                        this.customerName = this.prefill.customer_name;
                    }
                },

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
                    return this.cart.filter(i => i.id === productId).reduce((sum, i) => sum + i.qty, 0);
                },

                addToCart(product) {
                    if (this.cartQty(product.id) >= product.stock) return;

                    if ((product.modifier_groups || []).length > 0) {
                        this.modifierProduct = product;
                        this.modifierSelection = {};
                        return;
                    }

                    this.pushCartLine(product, [], '', 0);
                },

                pushCartLine(product, modifierIds, modifierLabel, extra) {
                    const key = modifierIds.join(',');
                    // Produk sama dengan pilihan sama & tanpa catatan digabung ke baris yang ada.
                    const item = this.cart.find(i => i.id === product.id && !i.note && (i.modifierIds || []).join(',') === key);
                    if (item) {
                        item.qty++;
                        return;
                    }
                    this.cart.push({
                        lineId: ++this.lineSeq, id: product.id, name: product.name, price: product.price + extra,
                        stock: product.stock, qty: 1, discountValue: null, discountMode: 'nominal', note: '',
                        modifierIds, modifierLabel,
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
                    const ids = options.map(option => option.id).sort((a, b) => a - b);
                    const label = options.map(option => option.name).join(', ');
                    this.pushCartLine(this.modifierProduct, ids, label, this.modifierSelectionExtra());
                    this.modifierProduct = null;
                },

                changeQty(item, delta) {
                    const others = this.cart.filter(i => i.id === item.id && i !== item).reduce((sum, i) => sum + i.qty, 0);
                    const max = Math.max(0, item.stock - others);
                    item.qty = Math.min(max, item.qty + delta);
                    if (item.qty <= 0) this.cart = this.cart.filter(i => i !== item);
                },

                clearCart() {
                    this.cart = [];
                    this.payments = [{ method: 'cash', amount: null }];
                    this.discountValue = null;
                },

                resetOrderFields() {
                    this.orderType = 'dine_in';
                    this.tableNumber = '';
                    this.customerName = '';
                    this.orderNote = '';
                },

                orderPayload() {
                    return {
                        order_type: this.orderType,
                        table_number: this.orderType === 'dine_in' ? (this.tableNumber || null) : null,
                        customer_name: this.customerName || null,
                        order_note: this.orderNote || null,
                    };
                },

                async saveBill() {
                    if (this.cart.length === 0 || this.savingBill) return;

                    if (this.needsTable()) {
                        alert('Pilih meja dulu untuk pesanan dine-in.');
                        return;
                    }

                    this.savingBill = true;

                    try {
                        const response = await fetch('{{ route('kasir.open-bills.store') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                                'Accept': 'application/json',
                            },
                            body: JSON.stringify({
                                open_bill_id: this.activeBill?.id || null,
                                ...this.orderPayload(),
                                note: this.orderNote || null,
                                items: this.cart.map(i => ({
                                    product_id: i.id,
                                    qty: i.qty,
                                    discount: this.itemDiscountAmount(i),
                                    note: i.note || null,
                                    modifier_ids: i.modifierIds || [],
                                })),
                            }),
                        });

                        const data = await response.json();

                        if (!response.ok) {
                            alert(data.message || 'Terjadi kesalahan.');
                            return;
                        }

                        const bill = data.open_bill;
                        const index = this.openBills.findIndex(b => b.id === bill.id);
                        if (index >= 0) this.openBills.splice(index, 1, bill);
                        else this.openBills.unshift(bill);

                        this.activeBill = null;
                        this.resetOrderFields();
                        this.clearCart();
                        this.flash = 'Pesanan ' + bill.code + ' disimpan (belum dibayar).';
                        setTimeout(() => { this.flash = null; }, 4000);
                    } catch (error) {
                        alert('Tidak dapat terhubung ke server.');
                    } finally {
                        this.savingBill = false;
                    }
                },

                openBill(bill) {
                    this.cart = bill.items.map(item => {
                        const product = this.products.find(p => p.id === item.product_id);

                        return {
                            lineId: ++this.lineSeq,
                            id: item.product_id,
                            name: product?.name || item.name,
                            // Harga baris dengan modifier sudah termasuk harga tambahan.
                            price: (item.modifier_ids || []).length ? item.price : (product?.price ?? item.price),
                            stock: product?.stock ?? item.qty,
                            qty: item.qty,
                            discountValue: item.discount || null,
                            discountMode: 'nominal',
                            note: item.note || '',
                            modifierIds: item.modifier_ids || [],
                            modifierLabel: item.modifiers || '',
                        };
                    });
                    this.orderType = bill.order_type || 'dine_in';
                    this.tableNumber = bill.table_number || '';
                    this.customerName = bill.customer_name || '';
                    this.orderNote = bill.note || '';
                    this.activeBill = { id: bill.id, code: bill.code };
                    this.billModalOpen = false;
                    this.payments = [{ method: 'cash', amount: null }];
                    this.discountValue = null;
                },

                releaseBill() {
                    this.activeBill = null;
                },

                isTableOccupied(number) {
                    return this.openBills.some(b => b.table_number === number);
                },

                needsTable() {
                    return this.orderType === 'dine_in' && this.tables.length > 0 && !this.tableNumber;
                },

                async moveBill(bill, tableNumber) {
                    try {
                        const response = await fetch(@json(route('kasir.open-bills.move', ['openBill' => 'ID'])).replace('ID', bill.id), {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                                'Accept': 'application/json',
                            },
                            body: JSON.stringify({ table_number: tableNumber }),
                        });

                        const data = await response.json();

                        if (!response.ok) {
                            alert(data.message || 'Gagal memindahkan meja.');
                            return;
                        }

                        const index = this.openBills.findIndex(b => b.id === bill.id);
                        if (index >= 0) this.openBills.splice(index, 1, data.open_bill);
                        if (this.activeBill?.id === bill.id) this.tableNumber = data.open_bill.table_number || '';
                        this.movingBillId = null;
                    } catch (error) {
                        alert('Tidak dapat terhubung ke server.');
                    }
                },

                replaceBill(bill) {
                    const index = this.openBills.findIndex(b => b.id === bill.id);
                    if (index >= 0) this.openBills.splice(index, 1, bill);
                    else this.openBills.unshift(bill);
                },

                toggleMerge(bill) {
                    this.splittingBillId = null;
                    this.movingBillId = null;
                    this.mergingBillId = this.mergingBillId === bill.id ? null : bill.id;
                },

                toggleSplit(bill) {
                    this.mergingBillId = null;
                    this.movingBillId = null;

                    if (this.splittingBillId === bill.id) {
                        this.splittingBillId = null;
                        return;
                    }

                    this.splittingBillId = bill.id;
                    this.splitSelection = {};
                },

                splitQty(item) {
                    return this.splitSelection[item.id] || 0;
                },

                changeSplitQty(item, delta) {
                    const current = this.splitSelection[item.id] || 0;
                    const next = Math.min(item.qty, Math.max(0, current + delta));
                    this.splitSelection = { ...this.splitSelection, [item.id]: next };
                },

                splitSelectedCount() {
                    return Object.values(this.splitSelection).reduce((sum, qty) => sum + (Number(qty) || 0), 0);
                },

                async mergeBill(target, source) {
                    if (!confirm('Gabungkan ' + source.code + ' ke ' + target.code + '? Pesanan ' + source.code + ' akan dihapus.')) return;

                    try {
                        const response = await fetch(@json(route('kasir.open-bills.merge', ['openBill' => 'ID'])).replace('ID', target.id), {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                                'Accept': 'application/json',
                            },
                            body: JSON.stringify({ source_bill_id: source.id }),
                        });

                        const data = await response.json();

                        if (!response.ok) {
                            alert(data.message || 'Gagal menggabungkan pesanan.');
                            return;
                        }

                        this.replaceBill(data.open_bill);
                        this.openBills = this.openBills.filter(b => b.id !== source.id);
                        this.mergingBillId = null;

                        if (this.activeBill?.id === target.id || this.activeBill?.id === source.id) {
                            this.openBill(data.open_bill);
                        }

                        this.flash = 'Pesanan ' + source.code + ' digabung ke ' + data.open_bill.code + '.';
                        setTimeout(() => { this.flash = null; }, 4000);
                    } catch (error) {
                        alert('Tidak dapat terhubung ke server.');
                    }
                },

                async splitBill(bill) {
                    const items = Object.entries(this.splitSelection)
                        .map(([itemId, qty]) => ({ open_bill_item_id: Number(itemId), qty: Number(qty) || 0 }))
                        .filter(row => row.qty > 0);

                    if (items.length === 0 || this.splittingBusy) return;

                    this.splittingBusy = true;

                    try {
                        const response = await fetch(@json(route('kasir.open-bills.split', ['openBill' => 'ID'])).replace('ID', bill.id), {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                                'Accept': 'application/json',
                            },
                            body: JSON.stringify({ items }),
                        });

                        const data = await response.json();

                        if (!response.ok) {
                            alert(data.message || 'Gagal memisah pesanan.');
                            return;
                        }

                        this.replaceBill(data.open_bill);
                        this.openBills.unshift(data.split_bill);
                        this.splittingBillId = null;
                        this.splitSelection = {};

                        if (this.activeBill?.id === bill.id) {
                            this.openBill(data.open_bill);
                        }

                        this.flash = 'Pesanan dipisah ke ' + data.split_bill.code + '.';
                        setTimeout(() => { this.flash = null; }, 4000);
                    } catch (error) {
                        alert('Tidak dapat terhubung ke server.');
                    } finally {
                        this.splittingBusy = false;
                    }
                },

                async deleteBill(bill) {
                    if (!confirm('Hapus pesanan ' + bill.code + '?')) return;

                    try {
                        const response = await fetch(@json(route('kasir.open-bills.destroy', ['openBill' => 'ID'])).replace('ID', bill.id), {
                            method: 'DELETE',
                            headers: {
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                                'Accept': 'application/json',
                            },
                        });

                        if (!response.ok) {
                            alert('Gagal menghapus pesanan.');
                            return;
                        }

                        this.openBills = this.openBills.filter(b => b.id !== bill.id);
                        if (this.activeBill?.id === bill.id) this.activeBill = null;
                    } catch (error) {
                        alert('Tidak dapat terhubung ke server.');
                    }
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

                voucherDiscount() {
                    if (!this.voucher) return 0;
                    const base = Math.max(0, this.netSubtotalPrice() - this.discountAmount());
                    if (base < (this.voucher.min_spend || 0)) return 0;
                    let amount = this.voucher.type === 'percent'
                        ? Math.round(base * Math.min(this.voucher.value, 100) / 100)
                        : this.voucher.value;
                    if (this.voucher.type === 'percent' && this.voucher.max_discount) amount = Math.min(amount, this.voucher.max_discount);
                    return Math.max(0, Math.min(base, amount));
                },

                async applyVoucher() {
                    const code = this.voucherCode.trim();
                    if (!code || this.voucherChecking) return;
                    this.voucherChecking = true;
                    this.voucherError = null;
                    try {
                        const spend = Math.max(0, this.netSubtotalPrice() - this.discountAmount());
                        const response = await fetch(@json(route('vouchers.check')) + '?code=' + encodeURIComponent(code) + '&spend=' + spend, {
                            headers: { 'Accept': 'application/json' },
                        });
                        const data = await response.json();
                        if (!response.ok) {
                            this.voucherError = data.message || 'Voucher tidak bisa dipakai.';
                            return;
                        }
                        this.voucher = data;
                        this.voucherCode = '';
                    } catch (error) {
                        this.voucherError = 'Tidak dapat terhubung ke server.';
                    } finally {
                        this.voucherChecking = false;
                    }
                },

                removeVoucher() {
                    this.voucher = null;
                    this.voucherCode = '';
                    this.voucherError = null;
                },

                maxRedeemablePoints() {
                    if (!this.customer || this.loyalty.point_value <= 0) return 0;
                    const remaining = Math.max(0, this.netSubtotalPrice() - this.discountAmount() - this.voucherDiscount());
                    return Math.min(this.customer.points, Math.floor(remaining / this.loyalty.point_value));
                },

                pointsDiscount() {
                    const points = Math.min(Number(this.redeemPoints) || 0, this.maxRedeemablePoints());
                    return points * this.loyalty.point_value;
                },

                taxAmount() {
                    const rate = Math.max(0, Math.min(100, Number(this.taxRate) || 0));
                    return Math.round((this.netSubtotalPrice() - this.discountAmount() - this.voucherDiscount() - this.pointsDiscount()) * rate / 100);
                },

                grandTotal() {
                    return this.netSubtotalPrice() - this.discountAmount() - this.voucherDiscount() - this.pointsDiscount() + this.taxAmount();
                },

                async searchCustomers() {
                    const query = this.customerQuery.trim();
                    if (query === '') {
                        this.customerResults = [];
                        return;
                    }
                    this.customerSearching = true;
                    try {
                        const response = await fetch(@json(route('customers.search')) + '?q=' + encodeURIComponent(query), {
                            headers: { 'Accept': 'application/json' },
                        });
                        const data = await response.json();
                        if (query === this.customerQuery.trim()) this.customerResults = data.customers || [];
                    } catch (error) {
                        this.customerResults = [];
                    } finally {
                        this.customerSearching = false;
                    }
                },

                selectCustomer(customer) {
                    this.customer = customer;
                    this.customerQuery = '';
                    this.customerResults = [];
                    this.redeemPoints = null;
                    if (!this.customerName) this.customerName = customer.name;
                },

                clearCustomer() {
                    this.customer = null;
                    this.redeemPoints = null;
                },

                async quickAddCustomer() {
                    const query = this.customerQuery.trim();
                    if (query === '' || this.customerSaving) return;
                    // Input berupa angka dianggap no. HP, selain itu nama.
                    const isPhone = /^[0-9+\s-]{6,}$/.test(query);
                    const name = isPhone ? (this.customerName || 'Pelanggan') : query;
                    this.customerSaving = true;
                    try {
                        const response = await fetch(@json(route('customers.store')), {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                                'Accept': 'application/json',
                            },
                            body: JSON.stringify({ name, phone: isPhone ? query : null }),
                        });
                        const data = await response.json();
                        if (!response.ok) {
                            alert(data.message || 'Gagal menambah pelanggan.');
                            return;
                        }
                        this.selectCustomer(data.customer);
                    } catch (error) {
                        alert('Tidak dapat terhubung ke server.');
                    } finally {
                        this.customerSaving = false;
                    }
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

                    if (this.needsTable()) {
                        alert('Pilih meja dulu untuk pesanan dine-in.');
                        return;
                    }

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
                                    note: i.note || null,
                                    modifier_ids: i.modifierIds || [],
                                })),
                                payments: this.payments.map(p => ({ method: p.method, amount: Number(p.amount) || 0 })),
                                discount: this.discountAmount(),
                                tax_rate: Number(this.taxRate) || 0,
                                ...this.orderPayload(),
                                open_bill_id: this.activeBill?.id || null,
                                customer_id: this.customer?.id || null,
                                voucher_code: this.voucher && this.voucherDiscount() > 0 ? this.voucher.code : null,
                                redeem_points: this.pointsDiscount() > 0 ? Math.min(Number(this.redeemPoints) || 0, this.maxRedeemablePoints()) : 0,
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

                        if (this.activeBill) {
                            this.openBills = this.openBills.filter(b => b.id !== this.activeBill.id);
                            this.activeBill = null;
                        }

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
                    this.activeBill = null;
                    this.flash = null;
                    this.resetOrderFields();
                    this.clearCart();
                    this.clearCustomer();
                    this.removeVoucher();
                },
            };
        }
    </script>
</x-app-layout>
