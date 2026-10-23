<x-filament-panels::page>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-3 lg:gap-4" x-data="{ searchFocus: true }">
        {{-- Left: Search & Cart --}}
        <div class="lg:col-span-2 space-y-3">
            {{-- Header Bar --}}
            <div class="pos-card p-3">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                    <div>
                        <label class="block text-[10px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500 mb-1">Gudang</label>
                        <select wire:model.live="warehouse_id" class="pos-select">
                            @foreach($warehouses as $wh)
                                <option value="{{ $wh->id }}">{{ $wh->code }} - {{ $wh->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500 mb-1">Customer</label>
                        <select wire:model.live="customer_id" class="pos-select">
                            @foreach($customers as $c)
                                <option value="{{ $c->id }}">{{ $c->code }} - {{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="relative sm:col-span-2 lg:col-span-1">
                        <label class="block text-[10px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500 mb-1">Scan / Cari Produk</label>
                        <div class="relative">
                            <input wire:model.live.debounce.300ms="search" type="text" autofocus
                                placeholder="Barcode / nama / SKU..."
                                class="pos-input pl-8" />
                            <span class="absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                </svg>
                            </span>
                        </div>
                        @if(!empty($this->searchResults))
                            <div class="pos-search-dropdown">
                                @foreach($this->searchResults as $p)
                                    <button wire:click="addToCart({{ $p['id'] }})" class="pos-search-item">
                                        <div>
                                            <div class="font-medium text-xs text-gray-900 dark:text-white">{{ $p['name'] }}</div>
                                            <div class="text-[10px] text-gray-500">{{ $p['sku'] }} @if($p['barcode']) &middot; {{ $p['barcode'] }} @endif</div>
                                        </div>
                                        <div class="font-bold text-xs" style="color: rgb(var(--primary-600))">Rp {{ number_format($p['sell_price'],0,',','.') }}</div>
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Cart Table --}}
            <div class="pos-card overflow-hidden">
                <div class="px-3 py-2 border-b border-gray-100 dark:border-gray-800 flex justify-between items-center">
                    <div class="flex items-center gap-2">
                        <div class="flex items-center justify-center w-6 h-6 rounded bg-amber-100 dark:bg-amber-900/30 text-amber-600 dark:text-amber-400">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 100 4 2 2 0 000-4z"/>
                            </svg>
                        </div>
                        <h3 class="font-semibold text-xs text-gray-900 dark:text-white">Keranjang <span class="font-normal text-gray-500">({{ count($this->cart) }})</span></h3>
                    </div>
                    <button wire:click="clearCart" class="text-[10px] font-medium text-rose-500 hover:text-rose-600 px-2 py-1 rounded hover:bg-rose-50 dark:hover:bg-rose-950/30 transition-colors">
                        Kosongkan
                    </button>
                </div>
                <div class="overflow-x-auto max-h-[360px] lg:max-h-[420px]">
                    <table class="w-full text-xs">
                        <thead class="bg-gray-50 dark:bg-gray-800/50 text-[9px] uppercase tracking-wider text-gray-500 dark:text-gray-400 sticky top-0 z-10">
                            <tr>
                                <th class="px-2.5 py-1.5 text-left font-semibold">Produk</th>
                                <th class="px-2 py-1.5 text-center font-semibold">Qty</th>
                                <th class="px-2 py-1.5 text-right font-semibold hidden sm:table-cell">Harga</th>
                                <th class="px-2 py-1.5 text-right font-semibold hidden md:table-cell">Diskon</th>
                                <th class="px-2 py-1.5 text-right font-semibold">Subtotal</th>
                                <th class="px-1.5 py-1.5 w-7"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse($this->cart as $key => $item)
                                <tr class="hover:bg-gray-50/50 dark:hover:bg-gray-800/30">
                                    <td class="px-2.5 py-1.5">
                                        <div class="font-medium text-gray-900 dark:text-white leading-tight">{{ $item['name'] }}</div>
                                        <div class="text-[10px] text-gray-500">{{ $item['sku'] }}</div>
                                    </td>
                                    <td class="px-2 py-1.5">
                                        <div class="flex items-center justify-center gap-1">
                                            <button wire:click="updateQty('{{ $key }}', {{ $item['qty'] -1 }})" class="pos-qty-btn pos-qty-btn-minus">-</button>
                                            <input type="number" value="{{ $item['qty'] }}" wire:change="updateQty('{{ $key }}', $event.target.value)" class="w-9 text-center rounded border border-gray-200 dark:border-gray-700 dark:bg-gray-800 text-xs py-1 font-medium" min="1">
                                            <button wire:click="updateQty('{{ $key }}', {{ $item['qty'] +1 }})" class="pos-qty-btn pos-qty-btn-plus">+</button>
                                        </div>
                                    </td>
                                    <td class="px-2 py-1.5 text-right text-gray-600 dark:text-gray-400 hidden sm:table-cell">Rp {{ number_format($item['price'],0,',','.') }}</td>
                                    <td class="px-2 py-1.5 text-right hidden md:table-cell">
                                        <input type="number" value="{{ $item['discount'] }}" wire:change="updateDiscount('{{ $key }}', $event.target.value)" class="w-16 text-right rounded border border-gray-200 dark:border-gray-700 dark:bg-gray-800 text-xs py-1" placeholder="0">
                                    </td>
                                    <td class="px-2 py-1.5 text-right font-bold text-gray-900 dark:text-white">Rp {{ number_format($item['subtotal'],0,',','.') }}</td>
                                    <td class="px-1.5 py-1.5 text-center">
                                        <button wire:click="removeItem('{{ $key }}')" class="w-5 h-5 rounded flex items-center justify-center text-rose-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/30">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                            </svg>
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-4 py-10 text-center">
                                        <div class="flex flex-col items-center gap-2">
                                            <div class="w-10 h-10 rounded-xl bg-gray-100 dark:bg-gray-800 flex items-center justify-center text-gray-400">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 100 4 2 2 0 000-4z"/>
                                                </svg>
                                            </div>
                                            <p class="text-xs text-gray-500 dark:text-gray-400">Keranjang kosong</p>
                                            <p class="text-[10px] text-gray-400">Scan barcode atau cari produk</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Right: Summary & Payment --}}
        <div class="space-y-3">
            <div class="pos-card p-3 space-y-2.5">
                {{-- Summary header --}}
                <div class="flex items-center gap-2 pb-2 border-b border-gray-100 dark:border-gray-800">
                    <div class="flex items-center justify-center w-6 h-6 rounded bg-emerald-100 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                        </svg>
                    </div>
                    <h3 class="font-semibold text-xs text-gray-900 dark:text-white">Ringkasan</h3>
                </div>

                <div class="space-y-1.5 text-xs">
                    <div class="flex justify-between items-center">
                        <span class="text-gray-500">Subtotal</span>
                        <span class="font-medium text-gray-900 dark:text-white">Rp {{ number_format($this->subtotal,0,',','.') }}</span>
                    </div>
                    <div class="flex justify-between items-center">
                        <span class="text-gray-500">Diskon</span>
                        <input type="number" wire:model.live="discount" class="w-24 text-right rounded border border-gray-200 dark:border-gray-700 dark:bg-gray-800 text-xs py-1" placeholder="0">
                    </div>
                    <div class="flex justify-between items-center">
                        <span class="text-gray-500">Pajak</span>
                        <input type="number" wire:model.live="tax" class="w-24 text-right rounded border border-gray-200 dark:border-gray-700 dark:bg-gray-800 text-xs py-1" placeholder="0">
                    </div>
                    <div class="flex justify-between items-center text-sm font-bold pt-2 border-t border-gray-100 dark:border-gray-800">
                        <span class="text-gray-900 dark:text-white">Total</span>
                        <span style="color: rgb(var(--primary-600))">Rp {{ number_format($this->total,0,',','.') }}</span>
                    </div>
                </div>

                {{-- Payment --}}
                <div class="space-y-2 pt-2 border-t border-gray-100 dark:border-gray-800">
                    <div>
                        <label class="block text-[10px] font-semibold uppercase tracking-wider text-gray-400 mb-1">Metode Bayar</label>
                        <select wire:model.live="payment_method" class="pos-select">
                            <option value="cash">Cash</option>
                            <option value="transfer">Transfer</option>
                            <option value="qris">QRIS</option>
                            <option value="credit">Credit</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold uppercase tracking-wider text-gray-400 mb-1">Bayar</label>
                        <input type="number" wire:model.live="paid_amount" placeholder="Jumlah bayar"
                            class="pos-input font-bold">
                        <div class="flex gap-1.5 mt-1.5">
                            @foreach([50000,100000,200000,500000] as $nom)
                                <button type="button" wire:click="$set('paid_amount', {{ $nom }})"
                                    class="pos-quick-btn bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700">
                                    {{ number_format($nom/1000,0) }}k
                                </button>
                            @endforeach
                            <button type="button" wire:click="$set('paid_amount', {{ $this->total }})"
                                class="pos-quick-btn font-bold" style="background-color: rgb(var(--primary-100)); color: rgb(var(--primary-700))">
                                Pas
                            </button>
                        </div>
                    </div>
                    <div class="flex justify-between items-center text-xs bg-emerald-50 dark:bg-emerald-950/20 rounded-lg px-3 py-2">
                        <span class="text-emerald-700 dark:text-emerald-400 font-medium">Kembalian</span>
                        <span class="font-bold text-emerald-600 dark:text-emerald-400 text-sm">Rp {{ number_format($this->change,0,',','.') }}</span>
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold uppercase tracking-wider text-gray-400 mb-1">Catatan</label>
                        <textarea wire:model.live="notes" rows="1" placeholder="Catatan..."
                            class="pos-input resize-none"></textarea>
                    </div>
                </div>

                {{-- Pay Button --}}
                <button wire:click="pay" wire:loading.attr="disabled"
                    class="w-full py-2.5 pos-btn-primary text-sm disabled:opacity-50 disabled:cursor-not-allowed">
                    <span wire:loading.remove class="flex items-center justify-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                        </svg>
                        Bayar & Cetak
                    </span>
                    <span wire:loading class="flex items-center justify-center gap-1.5">
                        <svg class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        Proses...
                    </span>
                </button>

                <div class="text-[10px] text-center text-gray-400 flex items-center justify-center gap-1.5">
                    <kbd class="px-1 py-0.5 rounded bg-gray-100 dark:bg-gray-800 text-[9px] font-mono">Enter</kbd> scan
                    <span>&middot;</span>
                    <kbd class="px-1 py-0.5 rounded bg-gray-100 dark:bg-gray-800 text-[9px] font-mono">F2</kbd> clear
                    <span>&middot;</span>
                    <kbd class="px-1 py-0.5 rounded bg-gray-100 dark:bg-gray-800 text-[9px] font-mono">F9</kbd> bayar
                </div>
            </div>

            {{-- Tips - hidden on mobile --}}
            <div class="hidden lg:block pos-card p-3" style="background-color: rgba(var(--primary-50), 0.5)">
                <div class="flex items-start gap-2">
                    <div class="flex-shrink-0 w-6 h-6 rounded flex items-center justify-center" style="background-color: rgb(var(--primary-100)); color: rgb(var(--primary-600))">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    <div>
                        <div class="font-semibold text-[11px]" style="color: rgb(var(--primary-800))">Tips Kasir</div>
                        <ul class="text-[10px] mt-1 space-y-0.5" style="color: rgb(var(--primary-700))">
                            <li>Scan barcode = auto tambah keranjang</li>
                            <li>Diskon per item & global terpisah</li>
                            <li>Stok otomatis berkurang saat paid</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Mobile sticky pay bar --}}
    @if(count($this->cart) > 0)
        <div class="lg:hidden fixed bottom-0 inset-x-0 z-30 bg-white/95 dark:bg-gray-900/95 backdrop-blur border-t border-gray-200 dark:border-gray-800 px-3 py-2 flex items-center gap-3 shadow-[0_-4px_12px_rgba(0,0,0,0.06)]">
            <div class="flex-1 min-w-0">
                <div class="text-[10px] uppercase tracking-wider text-gray-400">{{ count($this->cart) }} item &middot; Total</div>
                <div class="text-base font-bold truncate" style="color: rgb(var(--primary-600))">Rp {{ number_format($this->total,0,',','.') }}</div>
            </div>
            <button wire:click="pay" wire:loading.attr="disabled" class="pos-btn-primary px-5 py-2.5 text-sm disabled:opacity-50">
                <span wire:loading.remove wire:target="pay">Bayar</span>
                <span wire:loading wire:target="pay">...</span>
            </button>
        </div>
        <div class="lg:hidden h-14"></div>
    @endif

    @script
    <script>
        $wire.on('pos-paid', (event) => {
            const inv = event.invoice || event[0]?.invoice || 'unknown';
            if(confirm('Transaksi '+inv+' berhasil! Cetak struk?')) {
                window.print();
            }
        });
        document.addEventListener('keydown', (e) => {
            if(e.key === 'F2') { e.preventDefault(); $wire.clearCart(); }
            if(e.key === 'F9') { e.preventDefault(); $wire.pay(); }
        });
    </script>
    @endscript
</x-filament-panels::page>
