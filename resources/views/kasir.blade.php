<x-app-layout title="Kasir">
    @php
        $kasirConfig = [
            'products' => $products,
            'promotions' => $promotions,
            'qrisEnabled' => $qrisEnabled,
            'sessionKey' => $sessionKey,
            'servesTables' => $servesTables,
            'defaultTaxRate' => $defaultTaxRate,
            'orderTypeList' => collect($orderTypes)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'tables' => $tables,
            'prefill' => $prefill,
            'openBills' => $openBills,
            'loyalty' => $loyalty,
            'cashRounding' => $cashRounding,
            'maxDiscount' => $maxDiscount,
            'routes' => [
                'store' => route('kasir.store'),
                'openBillsStore' => route('kasir.open-bills.store'),
                'openBillsMove' => route('kasir.open-bills.move', ['openBill' => 'ID']),
                'openBillsMerge' => route('kasir.open-bills.merge', ['openBill' => 'ID']),
                'openBillsSplit' => route('kasir.open-bills.split', ['openBill' => 'ID']),
                'openBillsDestroy' => route('kasir.open-bills.destroy', ['openBill' => 'ID']),
                'vouchersCheck' => route('vouchers.check'),
                'customersSearch' => route('customers.search'),
                'customersStore' => route('customers.store'),
                'qrisCharges' => route('qris-charges.store'),
                'customerDisplay' => route('customer-display'),
            ],
        ];
    @endphp
    <div x-data="kasir(@js($kasirConfig))" x-cloak class="grid gap-3 max-lg:pb-16 lg:h-[calc(100dvh-5.5rem)] lg:grid-cols-[minmax(0,1fr)_336px]"
         @keydown.window="focusSearch($event)"
         @keydown.escape.window="mobileCartOpen = false">
        {{-- Katalog produk --}}
        <div class="flex min-h-0 flex-col">
            @if ($incomingTransfers > 0)
                <a href="{{ route('stock-transfers.index') }}" class="mb-2 block rounded-lg border border-cyan-200 bg-cyan-50 px-3 py-2 text-xs font-medium text-cyan-800 transition hover:bg-cyan-100">{{ $incomingTransfers }} kiriman stok menunggu diterima</a>
            @endif
            @if ($needsShift)
                <a href="{{ route('shifts.index') }}" class="mb-2 block rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800 transition hover:bg-amber-100">
                    Shift Anda belum dibuka. <span class="font-semibold underline">Buka shift</span> dulu agar bisa mencatat penjualan.
                </a>
            @endif
            <div x-show="!online || queued.length > 0" x-cloak class="mb-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900" role="status">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="font-medium" x-text="(online ? '' : 'Tidak ada jaringan. ') + (queued.length > 0 ? queued.length + ' penjualan menunggu dikirim.' : 'Penjualan akan disimpan di perangkat ini dulu.')"></p>
                    <div class="flex gap-1.5" x-show="queued.length > 0">
                        <button type="button" @click="queueOpen = !queueOpen" class="btn btn-sm btn-ghost" x-text="queueOpen ? 'Tutup' : 'Lihat'"></button>
                        <button type="button" @click="syncQueue(true)" :disabled="syncing" class="btn btn-sm btn-primary" x-text="syncing ? 'Mengirim...' : 'Kirim sekarang'"></button>
                    </div>
                </div>
                <ul x-show="queueOpen && queued.length > 0" class="mt-2 max-h-48 divide-y divide-amber-200/70 overflow-y-auto border-t border-amber-200/70">
                    <template x-for="entry in queued" :key="entry.sale.client_id">
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                            <div class="min-w-0">
                                <p><span class="font-mono" x-text="entry.receiptNo"></span> · <span x-text="entry.date"></span> · <span class="font-semibold tabular-nums" x-text="priceFormat(entry.sale.expected_total)"></span></p>
                                <p x-show="entry.error" class="text-[11px] text-rose-700" x-text="entry.error"></p>
                            </div>
                            <div class="flex gap-1.5">
                                <button type="button" @click="reopenQueued(entry)" class="btn btn-sm btn-ghost">Perbaiki</button>
                                <button type="button" @click="deleteQueued(entry)" class="btn btn-sm btn-danger">Hapus</button>
                            </div>
                        </li>
                    </template>
                </ul>
            </div>
            <div class="mb-2 hidden justify-end lg:flex">
                <button type="button" @click="openCustomerDisplay()" class="btn btn-ghost btn-sm"><x-icon name="eye" /> Buka layar pelanggan</button>
            </div>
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
                    @keydown.enter.prevent="submitSearch()"
                    placeholder="Pindai barcode atau cari produk..."
                    class="input pl-8 pr-10"
                />
                <kbd class="pointer-events-none absolute right-2 top-1/2 hidden -translate-y-1/2 rounded border border-slate-200 bg-slate-50 px-1.5 py-0.5 text-[10px] font-medium text-slate-400 sm:block">/</kbd>
            </div>

            <p x-show="scanError" x-cloak x-text="scanError" role="alert" class="mt-1.5 text-[11px] font-medium text-rose-600"></p>

            {{-- Filter kategori --}}
            <div class="mt-2 flex items-center gap-1.5 overflow-x-auto pb-0.5">
                <button type="button" @click="activeCategory = 'all'"
                        class="shrink-0 rounded-full border px-2.5 py-1 text-[11px] font-medium transition max-lg:px-3.5 max-lg:py-2 max-lg:text-xs"
                        :class="activeCategory === 'all' ? 'border-cyan-500 bg-cyan-50 text-cyan-700' : 'border-slate-200 bg-white text-slate-500 hover:border-slate-300 hover:text-slate-700'">
                    Semua
                </button>
                <template x-for="category in categories()" :key="category">
                    <button type="button" @click="activeCategory = category"
                            class="shrink-0 rounded-full border px-2.5 py-1 text-[11px] font-medium transition max-lg:px-3.5 max-lg:py-2 max-lg:text-xs"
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
                                      x-text="product.stock > 0 ? 'Stok ' + numberFormat(product.stock) : 'Habis'"></span>

                                <template x-if="product.image">
                                    <img :src="product.image" alt="" loading="lazy" class="aspect-[4/3] w-full rounded-xl object-cover" />
                                </template>
                                <div x-show="!product.image" class="flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-br from-cyan-50 to-cyan-100 text-sm font-semibold text-cyan-700"
                                     x-text="product.name.charAt(0).toUpperCase()"></div>

                                <p class="mt-2.5 truncate text-[13px] font-medium text-slate-800" x-text="product.name" :title="product.name"></p>
                                <p class="truncate text-[10px] text-slate-400" x-text="product.category || product.sku"></p>
                                <p x-show="product.has_expired" class="truncate text-[10px] font-semibold text-rose-700">Cek tanggal: ada yang lewat</p>

                                <div class="mt-1.5 flex items-center justify-between gap-2">
                                    <p class="text-sm font-semibold text-slate-900 tabular-nums" x-text="priceFormat(product.price)"></p>
                                    <span class="flex h-6 min-w-6 items-center justify-center rounded-lg px-1 text-[11px] font-bold transition"
                                          :class="cartQty(product.id) > 0
                                              ? 'bg-cyan-600 text-white shadow-[0_4px_10px_-4px_rgba(8,145,178,0.8)]'
                                              : (product.stock === 0 ? 'border border-slate-200 bg-white text-slate-300' : 'border border-slate-200 bg-white text-slate-400 group-hover:border-cyan-400 group-hover:text-cyan-600')"
                                          x-text="cartQty(product.id) > 0 ? cartQty(product.id) : '+'"></span>
                                </div>
                                <div x-show="product.units.length > 0" class="mt-1.5 flex flex-wrap gap-1">
                                    <template x-for="unit in product.units" :key="unit.id">
                                        <button type="button" @click.stop="addUnit(product, unit)" @keydown.enter.stop :disabled="product.stock - cartQty(product.id) < unit.qty"
                                                class="rounded-md border border-slate-200 bg-white px-1.5 py-1 text-[10px] font-semibold text-slate-600 transition hover:border-cyan-400 hover:text-cyan-700 disabled:cursor-not-allowed disabled:opacity-40"
                                                x-text="'+ ' + unit.name + ' (' + unit.qty + ') ' + priceFormat(unit.price)"></button>
                                    </template>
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
        <div class="fixed inset-y-0 right-0 z-40 w-full max-w-md bg-slate-50 p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] transition-transform duration-300 lg:static lg:z-auto lg:w-auto lg:max-w-none lg:bg-transparent lg:p-0 lg:transition-none"
             :class="mobileCartOpen ? 'translate-x-0' : 'translate-x-full lg:translate-x-0'">
            <div class="card flex h-full w-full flex-col max-lg:overflow-y-auto lg:overflow-hidden">
                <div class="sticky top-0 z-10 flex shrink-0 items-center justify-between border-b border-slate-100 bg-white px-3.5 py-2.5">
                    <div class="flex items-center gap-3">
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
                        <button type="button" x-show="servesTables" @click="billModalOpen = true" title="Pesanan terbuka"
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
                    <div x-show="servesTables" class="grid grid-cols-3 gap-1 rounded-lg bg-slate-100 p-1">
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
                                    <p class="text-[10px] text-cyan-700" x-text="(customer.phone || 'Tanpa no. HP') + ' · ' + customer.points + ' poin' + (customer.debt > 0 ? ' · kasbon ' + priceFormat(customer.debt) : '')"></p>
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
                <div x-show="cart.length > 0" class="grow space-y-1.5 px-2.5 py-2 lg:min-h-0 lg:flex-1 lg:overflow-y-auto">
                    <template x-for="item in cart" :key="item.lineId">
                        <div class="rounded-lg border border-slate-100 bg-slate-50/70 p-1.5">
                            <div class="flex items-center gap-2">
                                <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md border border-slate-200 bg-white text-[11px] font-semibold text-slate-600"
                                     x-text="item.name.charAt(0).toUpperCase()"></div>
                                <div class="min-w-0 flex-1 leading-tight">
                                    <p class="truncate text-xs font-medium text-slate-800" x-text="item.name"></p>
                                    <p x-show="item.modifierLabel" class="truncate text-[10px] text-cyan-700" x-text="item.modifierLabel" :title="item.modifierLabel"></p>
                                    <p class="text-[10px] text-slate-400 tabular-nums">
                                        <span x-text="priceFormat(unitPrice(item))"></span>
                                        <span x-show="isWholesale(item)" class="font-semibold text-emerald-700">harga grosir</span>
                                    </p>
                                    <p x-show="promotionFor(item)" class="truncate text-[10px] font-semibold text-emerald-700" x-text="(promotionFor(item)?.name || '') + ' - ' + priceFormat(promotionFor(item)?.amount)"></p>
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
                                    <input type="text" inputmode="numeric" x-number placeholder="0"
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
                        <div x-show="itemDiscountTotal() + promotionTotal() > 0" class="flex items-center justify-between">
                            <span class="text-[10px] font-medium text-slate-400">Setelah diskon item & promo</span>
                            <span class="text-[11px] font-semibold text-slate-600 tabular-nums" x-text="priceFormat(netSubtotalPrice())"></span>
                        </div>

                        <div class="grid grid-cols-2 gap-2 pt-1 transition" :class="cart.length === 0 ? 'pointer-events-none opacity-50' : ''">
                            <div>
                                <label class="mb-0.5 block text-[10px] font-medium text-slate-500">Diskon transaksi</label>
                                <div class="flex gap-1">
                                    <input type="text" inputmode="numeric" x-number placeholder="0" x-model.number="discountValue"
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
                        <div x-show="promotionTotal() > 0" class="flex justify-between text-[11px] font-medium text-emerald-700">
                            <span>Promo</span>
                            <span class="tabular-nums" x-text="'- ' + priceFormat(promotionTotal())"></span>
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
                        <div x-show="rounding() > 0" x-cloak class="flex justify-between text-[11px] font-medium text-slate-500">
                            <span>Pembulatan</span>
                            <span class="tabular-nums" x-text="'- ' + priceFormat(rounding())"></span>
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
                                    <select x-model="payment.method" :disabled="Boolean(payment.chargeId)"
                                            class="h-7 min-w-0 flex-1 rounded-md border border-slate-200 bg-white px-1.5 text-[11px] font-medium text-slate-700 outline-none focus:border-cyan-500">
                                        <template x-for="method in paymentMethods" :key="method.value">
                                            <option :value="method.value" x-text="method.label"></option>
                                        </template>
                                    </select>
                                    <div class="flex items-center gap-1">
                                        <span class="text-[10px] font-medium text-slate-400">Rp</span>
                                        <input type="text" inputmode="numeric" x-number placeholder="0"
                                               :value="payment.amount || ''" :readonly="Boolean(payment.chargeId)"
                                               @input="payment.amount = parseNumber($event.target.value); $event.target.value = payment.amount || ''"
                                               class="h-7 w-24 rounded-md border border-slate-200 bg-white px-2 text-right text-[12px] font-semibold text-slate-900 outline-none transition focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/15 tabular-nums" />
                                    </div>
                                    <button type="button" x-show="payments.length > 1 && !payment.chargeId" @click="removePayment(index)"
                                            title="Hapus metode pembayaran"
                                            class="flex h-7 w-6 shrink-0 items-center justify-center rounded-md text-slate-400 transition hover:bg-white hover:text-rose-600">&times;</button>
                                </div>

                                <p x-show="payment.chargeId" class="mt-1.5 text-[10px] font-medium text-emerald-700">Sudah dibayar pelanggan dari meja.</p>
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

                                <div x-show="payments.length === 1 && payment.method !== 'cash' && !usesQrisCode()" class="mt-1.5 flex items-center justify-between gap-2 text-[10px] text-slate-500">
                                    <span x-text="payment.method === 'credit' ? 'Dicatat sebagai utang pelanggan.' : 'Non-tunai: uang pas.'"></span>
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
                        <span class="text-[11px] font-semibold uppercase tracking-wide text-emerald-700" x-text="change() > 0 ? 'Kembalian' : (creditTotal() > 0 ? 'Jadi kasbon' : 'Uang pas')"></span>
                        <span class="text-[13px] font-semibold text-emerald-700 tabular-nums" x-text="priceFormat(change() > 0 ? change() : creditTotal())"></span>
                    </div>
                    <p x-show="cart.length > 0 && discountOverLimit()" x-cloak class="text-[11px] font-semibold text-rose-700">Diskon manual kasir paling banyak {{ $maxDiscount }}% dari subtotal. Minta admin untuk diskon lebih besar.</p>
                    <p x-show="cart.length > 0 && creditOverLimit()" x-cloak class="text-[11px] font-semibold text-rose-700"
                       x-text="'Kasbon ' + customer?.name + ' melewati batas ' + priceFormat(customer?.credit_limit) + ' (utang sekarang ' + priceFormat(customer?.debt) + ')'"></p>
                    <div x-show="cart.length > 0 && needsCustomer()" x-cloak
                         class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-2 text-center text-[11px] font-semibold text-amber-800">
                        Pilih pelanggan di atas dulu untuk mencatat kasbon.
                    </div>
                    <div x-show="cart.length > 0 && paidTotal() > 0 && paidTotal() < grandTotal()"
                         class="mt-2 rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-2 text-center text-[11px] font-semibold text-rose-700"
                         x-text="'Kurang ' + priceFormat(grandTotal() - paidTotal())"></div>
                    <div x-show="cart.length > 0 && nonCashTotal() > grandTotal()"
                         class="mt-2 rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-2 text-center text-[11px] font-semibold text-rose-700">
                        Pembayaran non-tunai melebihi total belanja.
                    </div>

                    <button type="button" x-show="cart.length > 0 && servesTables" @click="saveBill()" :disabled="savingBill"
                            class="mt-2.5 flex h-9 w-full items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white text-[12px] font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700 disabled:opacity-50">
                        <x-icon name="clipboard" class="h-3.5 w-3.5" />
                        <span x-show="!savingBill">Simpan Pesanan (belum bayar)</span>
                        <span x-show="savingBill">Menyimpan...</span>
                    </button>

                    <div x-show="cart.length > 0 && usesQrisCode()" x-cloak class="mt-2.5 rounded-xl border border-slate-200 p-2.5 text-center">
                        <template x-if="qris && qris.amount === grandTotal()">
                            <div>
                                <div class="mx-auto w-44 [&>svg]:h-auto [&>svg]:w-full" x-html="qris.qr_svg"></div>
                                <p class="mt-1 text-[11px] font-medium text-slate-600"
                                   x-text="{ pending: 'Menunggu pelanggan membayar…', paid: 'Lunas. Menyimpan transaksi…', failed: 'QRIS kedaluwarsa atau dibatalkan.' }[qris.status]"></p>
                            </div>
                        </template>
                        <p x-show="qris?.status === 'paid' && qris.amount !== grandTotal()" class="mb-1.5 text-[11px] font-semibold text-amber-700"
                           x-text="'QRIS ' + priceFormat(qris?.amount) + ' sudah dibayar, tetapi total belanja berubah.'"></p>
                        <button type="button" x-show="!qris || qris.amount !== grandTotal() || qris.status === 'failed'" @click="startQris()" :disabled="qrisBusy || grandTotal() <= 0"
                                class="h-9 w-full rounded-lg bg-slate-900 text-xs font-semibold text-white transition hover:bg-slate-800 disabled:opacity-40"
                                x-text="qrisBusy ? 'Membuat QRIS...' : 'Tampilkan QRIS ' + priceFormat(grandTotal())"></button>
                        <p x-show="qrisError" class="mt-1 text-[11px] text-rose-600" x-text="qrisError"></p>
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

        {{-- Bilah keranjang (ponsel dan tablet) --}}
        <button type="button" @click="mobileCartOpen = true"
                class="fixed inset-x-3 bottom-[calc(4rem+env(safe-area-inset-bottom))] z-20 flex h-12 items-center gap-3 rounded-xl px-4 text-sm font-semibold shadow-lg md:bottom-3 lg:hidden"
                :class="itemsCount() > 0 ? 'bg-cyan-700 text-white shadow-cyan-900/20' : 'border border-slate-200 bg-white text-slate-600 shadow-slate-900/10'">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-5 w-5" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13 5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4Zm-8 2a2 2 0 1 1-4 0 2 2 0 0 1 4 0Z" />
            </svg>
            <span x-text="itemsCount() > 0 ? itemsCount() + ' barang' : 'Keranjang kosong'"></span>
            <span x-show="itemsCount() > 0" class="ml-auto tabular-nums" x-text="priceFormat(grandTotal())"></span>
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
                                            <span x-show="bill.qris_paid" class="ml-1 rounded bg-emerald-50 px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wide text-emerald-700" title="Uang QRIS sudah masuk; selesaikan pesanannya">Dibayar</span>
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
                <div class="p-4" x-ref="receiptBody">
                    <div class="text-center">
                        <span class="mx-auto flex h-9 w-9 items-center justify-center rounded-full bg-emerald-50 text-emerald-600">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-4.5 w-4.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                            </svg>
                        </span>
                        <h2 class="mt-2 text-[13px] font-semibold tracking-tight text-slate-900">Transaksi Berhasil</h2>
                        <p x-show="receipt?.offline" class="mt-1 rounded-md bg-amber-50 px-2 py-1 text-[10px] text-amber-800">Tersimpan di perangkat ini. Nomor resminya keluar setelah terkirim ke server.</p>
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
                                                <small class="text-rose-500 tabular-nums" x-text="(item.promotion ? 'Promo ' + item.promotion : 'Diskon') + ' - ' + priceFormat(item.discount)"></small>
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
 <div x-show="(receipt?.adjustment || 0) > 0" class="flex justify-between"><span>Pembulatan</span><span class="tabular-nums" x-text="'- ' + priceFormat(receipt?.adjustment || 0)"></span></div>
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
                            <span x-show="(receipt?.customer?.debt || 0) > 0" class="block font-semibold" x-text="'Sisa kasbon: ' + priceFormat(receipt?.customer?.debt || 0)"></span>
                        </div>
                    </div>
                </div>

                <a x-show="!receipt?.offline" :href="receipt?.whatsapp_url || '#'" target="_blank" rel="noopener"
                   class="mx-4 mb-2 flex h-9 items-center justify-center rounded-xl border border-emerald-200 bg-emerald-50 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-100">
                    Kirim struk lewat WhatsApp
                </a>
                <a x-show="!receipt?.offline" :href="receipt?.labels_url || '#'" target="_blank" rel="noopener"
                   class="mx-4 mb-2 flex h-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-600 transition hover:border-cyan-300 hover:text-cyan-700">
                    Cetak label gelas
                </a>
                <div class="flex gap-2 p-4 pt-0">
                    <button type="button" x-show="receipt?.offline" @click="printOfflineReceipt()" class="btn btn-ghost h-9 flex-1">Cetak Struk</button>
                    <a x-show="!receipt?.offline" :href="receipt?.receipt_url || '#'" target="_blank" rel="noopener" class="btn btn-ghost h-9 flex-1">
                        Cetak Struk
                    </a>
                    <button @click="newSale(); mobileCartOpen = false" class="btn btn-primary h-9 flex-1">
                        Transaksi Baru
                    </button>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
