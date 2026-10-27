<x-filament-panels::page>
    <div class="pos-wrapper relative h-[calc(100dvh-5.5rem)] overflow-hidden">
        <div class="grid grid-cols-1 lg:grid-cols-[1fr_380px] gap-4 h-full">
            {{-- Left: Product List + Search --}}
            <div class="space-y-4 h-full flex flex-col overflow-hidden">
                {{-- Header Bar --}}
                <div class="pos-card p-4">
                    <div class="flex items-center gap-3 mb-4">
                        <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-amber-400 to-orange-500 flex items-center justify-center shadow-lg shadow-amber-500/20">
                            <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 100 4 2 2 0 000-4z"/>
                            </svg>
                        </div>
                        <div>
                            <h1 class="text-lg font-bold text-gray-900 dark:text-white">Kasir POS</h1>
                            <p class="text-xs text-gray-500 dark:text-gray-400">Scan barcode atau cari produk</p>
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-[10px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500 mb-1.5">Gudang</label>
                            <select wire:model.live="warehouse_id" class="pos-select">
                                @foreach($warehouses as $wh)
                                    <option value="{{ $wh->id }}">{{ $wh->code }} - {{ $wh->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500 mb-1.5">Customer</label>
                            <select wire:model.live="customer_id" class="pos-select">
                                @foreach($customers as $c)
                                    <option value="{{ $c->id }}">{{ $c->code }} - {{ $c->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="relative sm:col-span-2 lg:col-span-1">
                            <label class="block text-[10px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500 mb-1.5">Scan / Cari Produk</label>
                            <div class="relative">
                                <input wire:model.live.debounce.300ms="search" type="text" autofocus
                                    placeholder="Barcode / nama / SKU..."
                                    class="pos-input pl-10" />
                                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                    </svg>
                                </span>
                            </div>
                            @if(!empty($this->searchResults))
                                <div class="pos-search-dropdown">
                                    @foreach($this->searchResults as $p)
                                        <button wire:click="addToCart({{ $p['id'] }})" class="pos-search-item">
                                            <div>
                                                <div class="font-medium text-sm text-gray-900 dark:text-white">{{ $p['name'] }}</div>
                                                <div class="text-[11px] text-gray-500">{{ $p['sku'] }} @if($p['barcode']) &middot; {{ $p['barcode'] }} @endif</div>
                                            </div>
                                            <div class="font-bold text-sm" style="color: rgb(var(--primary-600))">Rp {{ number_format($p['sell_price'],0,',','.') }}</div>
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Category Filter + Product Grid --}}
                <div class="pos-card overflow-hidden flex-1 min-h-0 flex flex-col">
                    <div class="px-4 py-3 border-b border-gray-100 dark:border-gray-800 flex items-center gap-2 overflow-x-auto flex-shrink-0">
                        <button wire:click="setCategory(null)" class="px-3 py-1.5 text-xs font-medium rounded-lg whitespace-nowrap transition-colors {{ is_null($this->activeCategory) ? 'bg-gradient-to-r from-amber-400 to-orange-500 text-white' : 'bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700' }}">
                            Semua
                        </button>
                        @foreach($categories as $cat)
                            <button wire:click="setCategory({{ $cat->id }})" class="px-3 py-1.5 text-xs font-medium rounded-lg whitespace-nowrap transition-colors {{ $this->activeCategory == $cat->id ? 'bg-gradient-to-r from-amber-400 to-orange-500 text-white' : 'bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700' }}">
                                {{ $cat->name }}
                            </button>
                        @endforeach
                    </div>
                    <div class="p-4 flex-1 overflow-y-auto min-h-0">
                        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-5 gap-3">
                            @forelse($products as $product)
                                <button wire:click="addToCart({{ $product['id'] }})" class="text-left pos-card p-3 hover:shadow-lg hover:scale-[1.02] transition-all group relative {{ $product['stock'] <= 0 ? 'opacity-60' : '' }}">
                                    <div class="aspect-square rounded-lg bg-gray-100 dark:bg-gray-800 mb-2 flex items-center justify-center overflow-hidden">
                                        @if($product['image'])
                                            <img src="{{ $product['image'] }}" alt="{{ $product['name'] }}" class="w-full h-full object-cover">
                                        @else
                                            <svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                                            </svg>
                                        @endif
                                    </div>
                                    <div class="font-medium text-xs text-gray-900 dark:text-white line-clamp-2 min-h-[32px]">{{ $product['name'] }}</div>
                                    <div class="mt-1 flex items-center justify-between">
                                        <div class="font-bold text-sm" style="color: rgb(var(--primary-600))">Rp {{ number_format($product['sell_price'],0,',','.') }}</div>
                                        <div class="text-[10px] {{ $product['stock'] > 10 ? 'text-emerald-600' : ($product['stock'] > 0 ? 'text-amber-600' : 'text-rose-600') }}">
                                            Stok: {{ $product['stock'] }}
                                        </div>
                                    </div>
                                    @if($product['stock'] <= 0)
                                        <div class="absolute inset-0 bg-gray-900/10 dark:bg-gray-900/30 rounded-xl flex items-center justify-center">
                                            <span class="bg-rose-500 text-white text-[10px] px-2 py-1 rounded-lg font-medium">Habis</span>
                                        </div>
                                    @endif
                                </button>
                            @empty
                                <div class="col-span-full py-12 text-center">
                                    <p class="text-sm text-gray-500 dark:text-gray-400">Tidak ada produk</p>
                                </div>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>

            {{-- Right: Cart & Summary & Payment --}}
            <div class="space-y-4 h-full flex flex-col overflow-hidden">
                {{-- Cart Items --}}
                <div class="pos-card overflow-hidden flex-1 min-h-0 flex flex-col">
                    <div class="px-4 py-3 border-b border-gray-100 dark:border-gray-800 flex justify-between items-center bg-gradient-to-r from-gray-50 to-white dark:from-gray-900 dark:to-gray-900/50 flex-shrink-0">
                        <div class="flex items-center gap-3">
                            <div class="flex items-center justify-center w-8 h-8 rounded-lg bg-gradient-to-br from-amber-400 to-orange-500 text-white shadow-md">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 100 4 2 2 0 000-4z"/>
                                </svg>
                            </div>
                            <div>
                                <h3 class="font-semibold text-sm text-gray-900 dark:text-white">Keranjang</h3>
                                <p class="text-xs text-gray-500 dark:text-gray-400">{{ count($this->cart) }} item</p>
                            </div>
                        </div>
                        @if(count($this->cart) > 0)
                            <button wire:click="clearCart" class="text-xs font-medium text-rose-500 hover:text-rose-600 px-2 py-1 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/30 transition-colors">
                                Kosongkan
                            </button>
                        @endif
                    </div>
                    <div class="flex-1 overflow-y-auto divide-y divide-gray-100 dark:divide-gray-800 min-h-0">
                        @forelse($this->cart as $key => $item)
                            <div class="p-3 hover:bg-gray-50/50 dark:hover:bg-gray-800/30 transition-colors">
                                <div class="flex items-start justify-between gap-2 mb-2">
                                    <div class="flex-1 min-w-0">
                                        <div class="font-medium text-xs text-gray-900 dark:text-white line-clamp-2">{{ $item['name'] }}</div>
                                        <div class="text-[10px] text-gray-500">{{ $item['sku'] }}</div>
                                    </div>
                                    <button wire:click="removeItem('{{ $key }}')" class="w-6 h-6 rounded-lg flex items-center justify-center text-rose-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/30 transition-colors flex-shrink-0">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                        </svg>
                                    </button>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-1">
                                        <button wire:click="updateQty('{{ $key }}', {{ $item['qty'] - 1 }})" class="w-6 h-6 rounded-lg bg-gray-100 dark:bg-gray-800 flex items-center justify-center text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700">-</button>
                                        <input type="number" value="{{ $item['qty'] }}" wire:change="updateQty('{{ $key }}', $event.target.value)" class="w-10 text-center rounded-lg border border-gray-200 dark:border-gray-700 dark:bg-gray-800 text-xs py-1" min="1">
                                        <button wire:click="updateQty('{{ $key }}', {{ $item['qty'] + 1 }})" class="w-6 h-6 rounded-lg bg-gray-100 dark:bg-gray-800 flex items-center justify-center text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700">+</button>
                                    </div>
                                    <div class="text-right">
                                        <div class="text-[10px] text-gray-500">Rp {{ number_format($item['price'],0,',','.') }}</div>
                                        <div class="font-bold text-xs text-gray-900 dark:text-white">Rp {{ number_format($item['subtotal'],0,',','.') }}</div>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div class="p-6 text-center">
                                <div class="w-12 h-12 rounded-xl bg-gray-100 dark:bg-gray-800 flex items-center justify-center text-gray-400 mx-auto mb-2">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 100 4 2 2 0 000-4z"/>
                                    </svg>
                                </div>
                                <p class="text-xs text-gray-500 dark:text-gray-400">Keranjang kosong</p>
                            </div>
                        @endforelse
                    </div>
                </div>

                <div class="pos-card p-4 space-y-4 flex-shrink-0">
                    <div class="flex items-center gap-3 pb-3 border-b border-gray-100 dark:border-gray-800">
                        <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-emerald-400 to-teal-500 flex items-center justify-center shadow-lg shadow-emerald-500/20">
                            <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                            </svg>
                        </div>
                        <div class="flex-1 min-w-0">
                            <h3 class="font-semibold text-sm text-gray-900 dark:text-white">Ringkasan</h3>
                            <p class="text-xs text-gray-500 dark:text-gray-400 truncate">Kasir: {{ auth()->user()?->name }}</p>
                        </div>
                    </div>

                    <div class="space-y-2 text-sm">
                        <div class="flex justify-between items-center">
                            <span class="text-gray-500 dark:text-gray-400">Subtotal</span>
                            <span class="font-medium text-gray-900 dark:text-white">Rp {{ number_format($this->subtotal,0,',','.') }}</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-gray-500 dark:text-gray-400">Diskon</span>
                            <input type="number" wire:model.live="discount" class="w-28 text-right rounded-lg border border-gray-200 dark:border-gray-700 dark:bg-gray-800 text-sm py-1.5" placeholder="0">
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-gray-500 dark:text-gray-400">Pajak</span>
                            <input type="number" wire:model.live="tax" class="w-28 text-right rounded-lg border border-gray-200 dark:border-gray-700 dark:bg-gray-800 text-sm py-1.5" placeholder="0">
                        </div>
                        <div class="flex justify-between items-center pt-3 border-t border-gray-100 dark:border-gray-800">
                            <span class="text-gray-900 dark:text-white font-semibold">Total</span>
                            <span class="text-xl font-bold" style="color: rgb(var(--primary-600))">Rp {{ number_format($this->total,0,',','.') }}</span>
                        </div>
                    </div>

                    <div class="space-y-3 pt-3 border-t border-gray-100 dark:border-gray-800">
                        <div>
                            <label class="block text-[10px] font-semibold uppercase tracking-wider text-gray-400 mb-1.5">Metode Bayar</label>
                            <select wire:model.live="payment_method" class="pos-select">
                                <option value="cash">💵 Cash</option>
                                <option value="transfer">🏦 Transfer</option>
                                <option value="qris">📱 QRIS</option>
                                <option value="debit">💳 Debit</option>
                                <option value="credit">💳 Credit</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold uppercase tracking-wider text-gray-400 mb-1.5">Jumlah Bayar</label>
                            <input type="number" wire:model.live="paid_amount" placeholder="Masukkan jumlah bayar"
                                class="pos-input font-bold text-base">
                            <div class="flex flex-wrap gap-1.5 mt-2">
                                @foreach([10000,20000,50000,100000,200000,500000] as $nom)
                                    <button type="button" wire:click="$set('paid_amount', {{ $nom }})"
                                        class="px-2.5 py-1 text-xs rounded-lg bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700 transition-colors">
                                        {{ number_format($nom/1000,0) }}k
                                    </button>
                                @endforeach
                                <button type="button" wire:click="$set('paid_amount', {{ $this->total }})"
                                    class="px-2.5 py-1 text-xs rounded-lg font-bold" style="background: linear-gradient(135deg, rgb(var(--primary-500)) 0%, rgb(var(--primary-600)) 100%); color: white">
                                    Pas
                                </button>
                            </div>
                        </div>
                        <div class="flex justify-between items-center text-sm bg-gradient-to-r from-emerald-50 to-teal-50 dark:from-emerald-950/20 dark:to-teal-950/20 rounded-xl px-4 py-3 border border-emerald-100 dark:border-emerald-900/30">
                            <span class="text-emerald-700 dark:text-emerald-400 font-medium">Kembalian</span>
                            <span class="font-bold text-emerald-600 dark:text-emerald-400 text-lg">Rp {{ number_format($this->change,0,',','.') }}</span>
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold uppercase tracking-wider text-gray-400 mb-1.5">Catatan</label>
                            <textarea wire:model.live="notes" rows="2" placeholder="Catatan opsional..."
                                class="pos-input resize-none"></textarea>
                        </div>
                    </div>

                    <button wire:click="pay" wire:loading.attr="disabled"
                        class="w-full py-3.5 pos-btn-primary text-base disabled:opacity-50 disabled:cursor-not-allowed shadow-xl">
                        <span wire:loading.remove class="flex items-center justify-center gap-2">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                            </svg>
                            Bayar & Cetak Struk
                        </span>
                        <span wire:loading class="flex items-center justify-center gap-2">
                            <svg class="animate-spin w-5 h-5" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            Memproses...
                        </span>
                    </button>

                    <div class="text-[10px] text-center text-gray-400 flex items-center justify-center gap-2">
                        <kbd class="px-2 py-1 rounded-lg bg-gray-100 dark:bg-gray-800 text-[10px] font-mono">Enter</kbd> scan
                        <span>&middot;</span>
                        <kbd class="px-2 py-1 rounded-lg bg-gray-100 dark:bg-gray-800 text-[10px] font-mono">F2</kbd> clear
                        <span>&middot;</span>
                        <kbd class="px-2 py-1 rounded-lg bg-gray-100 dark:bg-gray-800 text-[10px] font-mono">F9</kbd> bayar
                    </div>
                </div>
            </div>
        </div>

        @if(count($this->cart) > 0)
            <div class="lg:hidden fixed bottom-0 inset-x-0 z-30 bg-white/95 dark:bg-gray-900/95 backdrop-blur-lg border-t border-gray-200 dark:border-gray-800 px-4 py-3 flex items-center gap-4 shadow-[0_-8px_32px_rgba(0,0,0,0.1)]">
                <div class="flex-1 min-w-0">
                    <div class="text-[10px] uppercase tracking-wider text-gray-400">{{ count($this->cart) }} item</div>
                    <div class="text-xl font-bold truncate" style="color: rgb(var(--primary-600))">Rp {{ number_format($this->total,0,',','.') }}</div>
                </div>
                <button wire:click="pay" wire:loading.attr="disabled" class="pos-btn-primary px-6 py-3 text-base disabled:opacity-50 shadow-lg">
                    <span wire:loading.remove wire:target="pay">Bayar</span>
                    <span wire:loading wire:target="pay">...</span>
                </button>
            </div>
            <div class="lg:hidden h-20"></div>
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
    </div>
</x-filament-panels::page>

                    {{-- Recent Transactions --}}
                    @php
                        $recentSales = \App\Models\Sale::where('status','paid')->latest('sold_at')->with(['user'])->limit(5)->get();
                    @endphp
                    @if($recentSales->count() > 0)
                        <div class="pt-3 border-t border-gray-100 dark:border-gray-800">
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-[10px] font-semibold uppercase tracking-wider text-gray-400">Transaksi Terakhir</span>
                                <a href="{{ \App\Filament\Resources\SaleResource::getUrl('index') }}" class="text-[10px] text-primary-600 hover:text-primary-700">Lihat semua</a>
                            </div>
                            <div class="space-y-1.5">
                                @foreach($recentSales as $rs)
                                    <div class="flex items-center justify-between text-xs">
                                        <div class="min-w-0">
                                            <div class="font-medium text-gray-900 dark:text-white truncate">{{ $rs->invoice_no }}</div>
                                            <div class="text-[10px] text-gray-500">{{ $rs->sold_at->format('H:i') }} · {{ $rs->user?->name }}</div>
                                        </div>
                                        <div class="font-bold text-gray-900 dark:text-white">Rp {{ number_format($rs->total,0,',','.') }}</div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
