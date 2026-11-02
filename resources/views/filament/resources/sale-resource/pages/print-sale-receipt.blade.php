<x-filament-panels::page>
    <div class="pos-receipt mx-auto w-full max-w-sm rounded-xl bg-white p-6 font-mono text-sm text-gray-950 shadow-sm">
        <header class="text-center">
            <h1 class="text-lg font-bold">{{ config('app.name') }}</h1>
            <p class="mt-1 text-xs">{{ $sale->warehouse?->name }}</p>
            @if($sale->warehouse?->address)
                <p class="text-xs">{{ $sale->warehouse->address }}</p>
            @endif
        </header>

        <div class="my-4 border-y border-dashed border-gray-400 py-3 text-xs">
            <div class="flex justify-between gap-3"><span>Invoice</span><span>{{ $sale->invoice_no }}</span></div>
            <div class="mt-1 flex justify-between gap-3"><span>Tanggal</span><span>{{ $sale->sold_at?->format('d/m/Y H:i') }}</span></div>
            <div class="mt-1 flex justify-between gap-3"><span>Kasir</span><span>{{ $sale->user?->name ?? '-' }}</span></div>
            <div class="mt-1 flex justify-between gap-3"><span>Pelanggan</span><span>{{ $sale->customer?->name ?? 'Walk-in' }}</span></div>
        </div>

        <section class="space-y-3">
            @foreach($sale->items as $item)
                <div>
                    <div class="font-semibold">{{ $item->product?->name ?? 'Produk dihapus' }}</div>
                    <div class="flex justify-between gap-3 text-xs">
                        <span>{{ $item->qty }} × Rp {{ number_format((float) $item->price, 0, ',', '.') }}</span>
                        <span>Rp {{ number_format((float) $item->subtotal, 0, ',', '.') }}</span>
                    </div>
                    @if((float) $item->discount > 0)
                        <div class="text-right text-[11px] text-gray-600">Diskon item: Rp {{ number_format((float) $item->discount * (int) $item->qty, 0, ',', '.') }}</div>
                    @endif
                </div>
            @endforeach
        </section>

        <div class="my-4 space-y-1 border-y border-dashed border-gray-400 py-3 text-xs">
            <div class="flex justify-between gap-3"><span>Subtotal</span><span>Rp {{ number_format((float) $sale->subtotal, 0, ',', '.') }}</span></div>
            @if((float) $sale->discount > 0)
                <div class="flex justify-between gap-3"><span>Diskon transaksi</span><span>- Rp {{ number_format((float) $sale->discount, 0, ',', '.') }}</span></div>
            @endif
            @if((float) $sale->tax > 0)
                <div class="flex justify-between gap-3"><span>Pajak</span><span>Rp {{ number_format((float) $sale->tax, 0, ',', '.') }}</span></div>
            @endif
            <div class="flex justify-between gap-3 pt-1 text-sm font-bold"><span>Total</span><span>Rp {{ number_format((float) $sale->total, 0, ',', '.') }}</span></div>
            <div class="flex justify-between gap-3"><span>Bayar ({{ strtoupper($sale->payment_method) }})</span><span>Rp {{ number_format((float) $sale->paid_amount, 0, ',', '.') }}</span></div>
            <div class="flex justify-between gap-3"><span>Kembalian</span><span>Rp {{ number_format((float) $sale->change_amount, 0, ',', '.') }}</span></div>
        </div>

        @if($sale->notes)
            <p class="mb-4 text-xs">Catatan: {{ $sale->notes }}</p>
        @endif

        <footer class="text-center text-xs">
            <p>Terima kasih telah berbelanja</p>
            <p class="mt-1">Simpan struk ini sebagai bukti transaksi.</p>
        </footer>

        <div class="pos-receipt-actions mt-6 flex justify-center gap-2">
            <x-filament::button icon="heroicon-o-printer" onclick="window.print()">Cetak struk</x-filament::button>
            <x-filament::button color="gray" tag="a" :href="\App\Filament\Resources\SaleResource::getUrl()">Tutup</x-filament::button>
        </div>
    </div>

    <style>
        @media print {
            body * { visibility: hidden !important; }
            .pos-receipt, .pos-receipt * { visibility: visible !important; }
            .pos-receipt {
                position: absolute;
                inset: 0 auto auto 0;
                width: 80mm;
                max-width: 80mm;
                margin: 0;
                padding: 5mm;
                border: 0;
                box-shadow: none;
            }
            .pos-receipt-actions { display: none !important; }
            @page { size: 80mm auto; margin: 0; }
        }
    </style>
</x-filament-panels::page>
