<x-filament-panels::page>
    <div class="pos-wrapper">
        <div class="pos-topbar">
            <div class="flex items-center gap-3 min-w-0">
                <a href="{{ \App\Filament\Pages\Dashboard::getUrl() }}" class="pos-icon-btn" aria-label="Kembali ke dashboard">
                    <x-filament::icon icon="heroicon-m-arrow-left" class="h-4 w-4" />
                </a>
                <div class="min-w-0">
                    <div class="flex items-center gap-2"><span class="pos-eyebrow">OPERASIONAL</span><span class="pos-live-dot"></span></div>
                    <h1 class="pos-title">Kasir</h1>
                </div>
            </div>
            <div class="hidden sm:flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
                <span class="pos-status-chip"><x-filament::icon icon="heroicon-m-user" class="h-3.5 w-3.5" /> {{ auth()->user()?->name }}</span>
                <span class="pos-status-chip"><x-filament::icon icon="heroicon-m-clock" class="h-3.5 w-3.5" /> {{ now()->format('H:i') }}</span>
            </div>
        </div>

        <div class="pos-layout">
            <section class="pos-catalog">
                <div class="pos-toolbar pos-card">
                    <div class="pos-toolbar-heading">
                        <div><p class="pos-eyebrow text-primary-600 dark:text-primary-400">BUAT TRANSAKSI</p><h2 class="mt-1 text-lg font-semibold tracking-tight text-gray-950 dark:text-white">Pilih produk</h2></div>
                        <div class="hidden md:flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400"><kbd class="pos-kbd">F2</kbd> kosongkan <kbd class="pos-kbd">F9</kbd> bayar</div>
                    </div>
                    <div class="pos-context-grid">
                        <label class="pos-field"><span>Gudang aktif</span><select wire:model.live="warehouse_id" class="pos-select">@foreach($warehouses as $wh)<option value="{{ $wh->id }}">{{ $wh->code }} · {{ $wh->name }}</option>@endforeach</select></label>
                        <label class="pos-field"><span>Pelanggan</span><select wire:model.live="customer_id" class="pos-select">@foreach($customers as $c)<option value="{{ $c->id }}">{{ $c->code }} · {{ $c->name }}</option>@endforeach</select></label>
                        <label class="pos-field md:col-span-2 xl:col-span-1">
                            <span>Scan barcode / cari produk</span>
                            <div class="pos-search-wrap"><x-filament::icon icon="heroicon-m-magnifying-glass" class="pos-search-icon" /><input wire:model.live.debounce.250ms="search" type="text" autofocus autocomplete="off" placeholder="Nama, SKU, atau barcode" class="pos-input pos-search-input" /><span class="pos-search-hint">⌘ K</span></div>
                            @if(!empty($this->searchResults))<div class="pos-search-dropdown">@foreach($this->searchResults as $p)<button wire:click="addToCart({{ $p['id'] }})" class="pos-search-item"><div class="min-w-0 text-left"><div class="truncate font-medium text-sm text-gray-900 dark:text-white">{{ $p['name'] }}</div><div class="text-[11px] text-gray-500">{{ $p['sku'] }} @if($p['barcode']) · {{ $p['barcode'] }} @endif</div></div><span class="shrink-0 font-semibold text-sm text-primary-600 dark:text-primary-400">Rp {{ number_format($p['sell_price'],0,',','.') }}</span></button>@endforeach</div>@elseif(strlen($search) >= 2)<div class="pos-search-dropdown px-4 py-3 text-sm text-gray-500">Produk tidak ditemukan.</div>@endif
                        </label>
                    </div>
                </div>

                <div class="pos-card pos-product-panel">
                    <div class="pos-panel-header"><div><p class="text-sm font-semibold text-gray-950 dark:text-white">Katalog produk</p><p class="text-xs text-gray-500 dark:text-gray-400">Stok mengikuti gudang aktif</p></div><div class="pos-category-list"><button wire:click="setCategory(null)" class="pos-category {{ is_null($this->activeCategory) ? 'is-active' : '' }}">Semua</button>@foreach($categories as $cat)<button wire:click="setCategory({{ $cat->id }})" class="pos-category {{ $this->activeCategory == $cat->id ? 'is-active' : '' }}">{{ $cat->name }}</button>@endforeach</div></div>
                    <div class="pos-product-scroll"><div class="pos-product-grid">
                        @forelse($products as $product)
                            <button wire:click="addToCart({{ $product['id'] }})" class="pos-product-card {{ $product['stock'] <= 0 ? 'is-empty' : '' }}" @disabled($product['stock'] <= 0)>
                                <div class="pos-product-thumb">@if($product['image'])<img src="{{ $product['image'] }}" alt="{{ $product['name'] }}" class="h-full w-full object-cover">@else<span>{{ strtoupper(mb_substr($product['name'], 0, 1)) }}</span>@endif</div>
                                <div class="mt-3 min-w-0 text-left"><div class="truncate text-sm font-medium text-gray-950 dark:text-white">{{ $product['name'] }}</div><div class="mt-0.5 text-[11px] text-gray-500">{{ $product['sku'] }}</div></div>
                                <div class="mt-3 flex items-end justify-between gap-2 text-left"><span class="text-sm font-bold text-primary-600 dark:text-primary-400">Rp {{ number_format($product['sell_price'],0,',','.') }}</span><span class="text-[11px] font-medium {{ $product['stock'] <= 0 ? 'text-rose-600' : ($product['stock'] <= 10 ? 'text-amber-600' : 'text-emerald-600') }}">{{ $product['stock'] <= 0 ? 'Habis' : $product['stock'].' pcs' }}</span></div>
                            </button>
                        @empty
                            <div class="pos-empty-state col-span-full"><x-filament::icon icon="heroicon-o-cube" class="h-8 w-8" /><p>Produk tidak ditemukan</p><span>Coba kata kunci atau kategori lain.</span></div>
                        @endforelse
                    </div></div>
                </div>
            </section>

            <aside class="pos-checkout">
                <div class="pos-card pos-cart-panel">
                    <div class="pos-panel-header"><div class="flex items-center gap-3"><div class="pos-cart-icon"><x-filament::icon icon="heroicon-m-shopping-bag" class="h-4 w-4" /></div><div><p class="text-sm font-semibold text-gray-950 dark:text-white">Keranjang</p><p class="text-xs text-gray-500 dark:text-gray-400">{{ count($this->cart) }} jenis produk</p></div></div>@if(count($this->cart) > 0)<button wire:click="clearCart" class="pos-clear-btn">Kosongkan</button>@endif</div>
                    <div class="pos-cart-scroll">
                        @forelse($this->cart as $key => $item)
                            <div class="pos-cart-item"><div class="min-w-0 flex-1"><div class="truncate text-sm font-medium text-gray-950 dark:text-white">{{ $item['name'] }}</div><div class="mt-0.5 text-[11px] text-gray-500">{{ $item['sku'] }} · Rp {{ number_format($item['price'],0,',','.') }}</div></div><button wire:click="removeItem('{{ $key }}')" class="pos-remove-btn" aria-label="Hapus {{ $item['name'] }}"><x-filament::icon icon="heroicon-m-x-mark" class="h-3.5 w-3.5" /></button><div class="flex w-full items-center justify-between gap-3"><div class="flex items-center gap-1.5"><button wire:click="updateQty('{{ $key }}', {{ $item['qty'] - 1 }})" class="pos-qty-btn">−</button><input type="number" value="{{ $item['qty'] }}" wire:change="updateQty('{{ $key }}', $event.target.value)" class="pos-qty-input" min="1"><button wire:click="updateQty('{{ $key }}', {{ $item['qty'] + 1 }})" class="pos-qty-btn is-plus">+</button></div><div class="text-right font-semibold text-sm text-gray-950 dark:text-white">Rp {{ number_format($item['subtotal'],0,',','.') }}</div></div><label class="flex items-center gap-2 text-[11px] text-gray-500"><span>Diskon item</span><input type="number" value="{{ $item['discount'] }}" wire:change="updateDiscount('{{ $key }}', $event.target.value)" class="pos-item-discount" min="0"></label></div>
                        @empty
                            <div class="pos-empty-state py-14"><div class="pos-empty-cart"><x-filament::icon icon="heroicon-o-shopping-bag" class="h-6 w-6" /></div><p>Keranjang masih kosong</p><span>Scan barcode atau klik produk untuk mulai.</span></div>
                        @endforelse
                    </div>
                </div>

                <div class="pos-card pos-payment-panel"><div class="flex items-start justify-between gap-3"><div><p class="pos-eyebrow text-primary-600 dark:text-primary-400">PEMBAYARAN</p><h2 class="mt-1 text-base font-semibold text-gray-950 dark:text-white">Selesaikan transaksi</h2></div><span class="pos-payment-badge"><x-filament::icon icon="heroicon-m-shield-check" class="h-3.5 w-3.5" /> Aman</span></div>
                    <div class="pos-total-box"><div class="flex justify-between text-xs text-gray-500"><span>Subtotal</span><span>Rp {{ number_format($this->subtotal,0,',','.') }}</span></div><div class="mt-2 flex items-center justify-between gap-3 text-xs text-gray-500"><span>Diskon / pajak</span><div class="flex gap-1.5"><input type="number" wire:model.live="discount" class="pos-mini-input" placeholder="Diskon"><input type="number" wire:model.live="tax" class="pos-mini-input" placeholder="Pajak"></div></div><div class="mt-4 flex items-end justify-between border-t border-gray-200 pt-3 dark:border-gray-700"><span class="text-sm font-semibold text-gray-700 dark:text-gray-300">Total bayar</span><span class="text-2xl font-bold tracking-tight text-gray-950 dark:text-white">Rp {{ number_format($this->total,0,',','.') }}</span></div></div>
                    <label class="pos-field"><span>Metode pembayaran</span><select wire:model.live="payment_method" class="pos-select"><option value="cash">Cash</option><option value="transfer">Transfer</option><option value="qris">QRIS</option><option value="debit">Debit</option><option value="credit">Credit</option></select></label><label class="pos-field"><span>Nominal diterima</span><input type="number" wire:model.live="paid_amount" placeholder="Masukkan nominal" class="pos-input text-lg font-semibold"></label><div class="pos-quick-pay"><button type="button" wire:click="$set('paid_amount', {{ $this->total }})">Uang pas</button>@foreach([50000,100000,200000] as $nom)<button type="button" wire:click="$set('paid_amount', {{ $nom }})">{{ number_format($nom/1000,0) }}k</button>@endforeach</div><div class="pos-change-row"><span>Kembalian</span><strong>Rp {{ number_format($this->change,0,',','.') }}</strong></div><label class="pos-field"><span>Catatan <em>opsional</em></span><textarea wire:model.live="notes" rows="2" placeholder="Tambahkan catatan transaksi" class="pos-input resize-none"></textarea></label><button wire:click="pay" wire:loading.attr="disabled" class="pos-pay-btn"><span wire:loading.remove wire:target="pay"><x-filament::icon icon="heroicon-m-check" class="h-5 w-5" /> Bayar sekarang</span><span wire:loading wire:target="pay">Memproses…</span></button>
                </div>
            </aside>
        </div>

        @script
        <script>
            $wire.on('pos-paid', (event) => { const detail = event.detail || event[0] || event; const inv = detail.invoice || 'unknown'; if (confirm('Transaksi ' + inv + ' berhasil. Cetak struk sekarang?') && detail.receiptUrl) window.open(detail.receiptUrl, '_blank', 'noopener'); });
            document.addEventListener('keydown', (e) => { if (e.key === 'F2') { e.preventDefault(); $wire.clearCart(); } if (e.key === 'F9') { e.preventDefault(); $wire.pay(); } });
        </script>
        @endscript
    </div>
</x-filament-panels::page>
