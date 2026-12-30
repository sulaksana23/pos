@php
    $isAdmin = auth()->user()->isAdmin();
    $counting = $count->status === \App\Models\StockCount::COUNTING;
    $value = $count->items->sum(fn ($item) => $item->difference() * $item->product->cost);
    $picker = [
        'products' => $products->map(fn ($product) => $product->only(['id', 'name', 'sku', 'barcode', 'unit_name']))->values(),
        'counted' => (object) $count->items->pluck('counted', 'product_id')->all(),
    ];
@endphp

<x-app-layout title="Stok Opname">
    <div class="flex items-center gap-2">
        <a href="{{ route('stock-counts.index') }}" aria-label="Kembali ke daftar stok opname" class="flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition hover:text-cyan-600">
            <x-icon name="arrow-left" class="h-4 w-4" />
        </a>
        <div>
            <h2 class="text-[15px] font-semibold tracking-tight text-slate-900">Stok Opname #{{ $count->id }}</h2>
            <p class="text-[11px] text-slate-500">{{ $count->statusLabel() }} · @waktu($count->created_at){{ $count->note ? " · {$count->note}" : '' }}</p>
        </div>
    </div>

    @foreach ($errors->all() as $message)
        <p class="mt-2 text-xs text-rose-600">{{ $message }}</p>
    @endforeach

    @if ($counting)
        <div class="card mt-3 p-3.5" x-data="{
                ...@js($picker), query: '', picked: null, qty: '',
                get matches() {
                    const term = this.query.trim().toLowerCase();
                    if (term === '') return [];
                    const exact = this.products.find(p => p.barcode === this.query.trim() || p.sku.toLowerCase() === term);
                    return exact ? [exact] : this.products.filter(p => p.name.toLowerCase().includes(term)).slice(0, 8);
                },
                pick(product) {
                    this.picked = product;
                    this.qty = this.counted[product.id] ?? '';
                    this.query = '';
                    this.$nextTick(() => this.$refs.qty.focus());
                },
            }">
            <label for="find" class="label">Pindai barcode atau cari barang</label>
            <input id="find" type="text" x-model="query" autofocus autocomplete="off" placeholder="Nama, SKU, atau barcode" class="input"
                   @keydown.enter.prevent="matches.length === 1 && pick(matches[0])" />
            <ul x-show="matches.length > 0" x-cloak class="mt-1 divide-y divide-slate-100 rounded-lg border border-slate-200 text-xs">
                <template x-for="product in matches" :key="product.id">
                    <li>
                        <button type="button" @click="pick(product)" class="flex w-full justify-between gap-2 px-2.5 py-2 text-left hover:bg-cyan-50">
                            <span class="font-medium text-slate-800" x-text="product.name"></span>
                            <span class="text-slate-400" x-text="product.id in counted ? 'sudah dihitung' : product.sku"></span>
                        </button>
                    </li>
                </template>
            </ul>
            <template x-if="picked">
                <form method="POST" action="{{ route('stock-counts.items.store', $count) }}" class="mt-3 flex flex-wrap items-end gap-2 rounded-lg bg-cyan-50/60 p-2.5">
                    @csrf
                    <input type="hidden" name="product_id" :value="picked.id" />
                    <div class="min-w-40 flex-1">
                        <p class="text-xs font-semibold text-slate-800" x-text="picked.name"></p>
                        <label for="counted" class="label" x-text="'Jumlah di rak' + (picked.unit_name ? ' (' + picked.unit_name + ')' : '')"></label>
                        <input id="counted" x-ref="qty" type="text" inputmode="numeric" x-number name="counted" required x-model="qty" class="input tabular-nums" />
                    </div>
                    <button type="submit" class="btn btn-primary">Simpan</button>
                    <button type="button" @click="picked = null" class="btn btn-ghost">Batal</button>
                </form>
            </template>
        </div>
    @endif

    <div class="card mt-3 overflow-hidden">
        <div class="card-head">
            <h3 class="card-title">Hasil hitung ({{ $count->items->count() }} barang)</h3>
            @if ($isAdmin && $count->items->isNotEmpty())
                <span class="text-[11px] text-slate-500">
                    {{ $count->items->filter(fn ($item) => $item->difference() !== 0)->count() }} selisih · nilai
                    <span class="font-semibold tabular-nums {{ $value < 0 ? 'text-rose-600' : 'text-emerald-700' }}">{{ $value < 0 ? '- ' : '' }}@rupiah(abs($value))</span>
                </span>
            @endif
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="border-b border-slate-100 bg-slate-50/50">
                    <tr>
                        <th class="th">Barang</th>
                        <th class="th text-right">Dihitung</th>
                        @if ($isAdmin)
                            <th class="th text-right">Sistem</th>
                            <th class="th text-right">Selisih</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($count->items as $item)
                        <tr>
                            <td class="td"><span class="font-medium text-slate-800">{{ $item->product->name }}</span><span class="block font-mono text-[10px] text-slate-400">{{ $item->product->sku }}</span></td>
                            <td class="td text-right tabular-nums">@angka($item->counted) {{ $item->product->unit_name }}</td>
                            @if ($isAdmin)
                                <td class="td text-right tabular-nums">@angka($item->expected)</td>
                                <td class="td text-right font-semibold tabular-nums {{ $item->difference() < 0 ? 'text-rose-600' : ($item->difference() > 0 ? 'text-emerald-700' : 'text-slate-400') }}">
                                    {{ $item->difference() > 0 ? '+' : '' }}@angka($item->difference())
                                    @if ($item->difference() * $item->product->cost !== 0)
                                        <span class="block text-[10px] font-medium">@rupiah(abs($item->difference() * $item->product->cost))</span>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="4" class="td text-slate-400">Belum ada barang yang dihitung.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3 flex flex-wrap gap-2">
        @if ($counting)
            <form method="POST" action="{{ route('stock-counts.submit', $count) }}" onsubmit="return confirm('Kirim hasil hitung? Setelah dikirim, angka tidak bisa diubah lagi.')">
                @csrf
                <button type="submit" class="btn btn-primary">Kirim hasil hitung</button>
            </form>
        @endif
        @if ($isAdmin && $count->status === \App\Models\StockCount::SUBMITTED)
            <form method="POST" action="{{ route('stock-counts.approve', $count) }}" onsubmit="return confirm('Setujui dan sesuaikan stok sesuai hasil hitung?')">
                @csrf
                <button type="submit" class="btn btn-primary">Setujui &amp; sesuaikan stok</button>
            </form>
        @endif
        @if ($isAdmin && $count->isUnfinished())
            <form method="POST" action="{{ route('stock-counts.destroy', $count) }}" onsubmit="return confirm('Batalkan stok opname ini? Stok tidak berubah.')">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger">Batalkan</button>
            </form>
        @endif
    </div>
</x-app-layout>
