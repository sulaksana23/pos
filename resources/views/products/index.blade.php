<x-app-layout title="Produk">
    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div class="flex flex-1 flex-wrap items-center gap-2">
            <form method="GET" action="{{ route('products.index') }}" class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                <div class="relative w-full sm:w-60">
                    <div class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                        </svg>
                    </div>
                    <input
                        type="text"
                        name="q"
                        value="{{ request('q') }}"
                        placeholder="Cari nama, SKU, atau barcode..."
                        class="input pl-8 {{ request('q') ? 'pr-8' : '' }}"
                    />
                    @if (request('q'))
                        <a href="{{ route('products.index', array_filter(['category' => request('category')])) }}" title="Hapus pencarian"
                           class="absolute right-2 top-1/2 flex h-5 w-5 -translate-y-1/2 items-center justify-center rounded text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"><x-icon name="x-mark" class="h-3 w-3" /></a>
                    @endif
                </div>
                @if ($categories->isNotEmpty())
                    <select name="category" onchange="this.form.submit()" aria-label="Filter kategori" class="input w-44">
                        <option value="">Semua kategori</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category }}" @selected(request('category') === $category)>{{ $category }}</option>
                        @endforeach
                    </select>
                @endif
            </form>

            <div class="flex items-center gap-1.5 text-[11px] font-medium text-slate-500">
                <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1">
                    <span class="h-1.5 w-1.5 rounded-full bg-cyan-500"></span>
                    {{ $summary['total'] }} produk
                </span>
                <span class="inline-flex items-center gap-1.5 rounded-full border px-2 py-1 {{ $summary['low'] > 0 ? 'border-amber-200 bg-amber-50 text-amber-700' : 'border-slate-200 bg-white text-slate-500' }}">
                    <span class="h-1.5 w-1.5 rounded-full {{ $summary['low'] > 0 ? 'bg-amber-500' : 'bg-emerald-500' }}"></span>
                    {{ $summary['low'] }} stok menipis
                </span>
                <span class="hidden items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1 text-slate-500 sm:inline-flex">
                    <span class="h-1.5 w-1.5 rounded-full bg-slate-300"></span>
                    {{ $summary['inactive'] }} nonaktif
                </span>
            </div>
        </div>

        @if (auth()->user()->isAdmin())
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('stock-adjustments.index') }}" class="btn btn-ghost"><x-icon name="archive-box" /> Stok</a>
                <a href="{{ route('products.import') }}" class="btn btn-ghost"><x-icon name="upload" /> Impor / Ekspor</a>
                <a href="{{ route('products.labels') }}" class="btn btn-ghost"><x-icon name="printer" /> Label Barcode</a>
                <a href="{{ route('products.create') }}" class="btn btn-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    Tambah Produk
                </a>
            </div>
        @endif
    </div>

    <div class="card mt-3 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="stack-table w-full text-left text-xs">
                <thead class="border-b border-slate-100 bg-slate-50/50">
                    <tr>
                        <th class="th">SKU</th>
                        <th class="th">Nama</th>
                        <th class="th">Kategori</th>
                        <th class="th text-right">Harga</th>
                        <th class="th text-center">Stok</th>
                        <th class="th text-center">Status</th>
                        <th class="th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-600">
                    @forelse ($products as $product)
                        <tr class="transition hover:bg-slate-50/70">
                            <td data-label="SKU" class="td font-mono text-[11px] text-slate-500">{{ $product->sku }}</td>
                            <td class="stack-title td">
                                <div class="flex items-center gap-2.5">
                                    @if ($product->image)
                                        <img src="{{ $product->image }}" alt="" loading="lazy" class="h-7 w-7 shrink-0 rounded-lg object-cover" />
                                    @else
                                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-cyan-50 to-cyan-100 text-[11px] font-semibold text-cyan-700">
                                            {{ strtoupper(substr($product->name, 0, 1)) }}
                                        </span>
                                    @endif
                                    <span class="font-medium text-slate-800">{{ $product->name }}</span>
                                    @if ($product->is_ingredient)<span class="badge badge-slate">Bahan baku</span>@endif
                                </div>
                            </td>
                            <td data-label="Kategori" class="td text-slate-500">{{ $product->category ?? '—' }}</td>
                            <td data-label="Harga" class="td text-right font-semibold whitespace-nowrap text-slate-800 tabular-nums">
                                @rupiah($product->price)
                                @if ($product->wholesale_min_qty && $product->wholesale_price !== null)
                                    <span class="block text-[10px] font-medium text-emerald-700">Grosir {{ $product->wholesale_min_qty }}+: @rupiah($product->wholesale_price)</span>
                                @endif
                            </td>
                            <td data-label="Stok" class="td text-center">
                                @if ($product->is_active && $product->stock <= 0)
                                    <span class="badge badge-rose tabular-nums">Habis</span>
                                @elseif (! $product->has_recipe && $product->isLowStock())
                                    <span class="badge badge-amber tabular-nums">@angka($product->stock)</span>
                                @else
                                    <span class="tabular-nums {{ $product->is_active ? 'text-slate-700' : 'text-slate-400' }}">@angka($product->stock)</span>
                                @endif
                                @if ($product->has_recipe)
                                    <span class="block text-[10px] text-slate-500">porsi dari bahan</span>
                                @elseif ($product->unit_name)
                                    <span class="block text-[10px] text-slate-500">{{ $product->unit_name }}</span>
                                @endif
                                @if ($product->stock_total !== $product->stock)
                                    <span class="block text-[10px] text-slate-500">Semua cabang @angka($product->stock_total)</span>
                                @endif
                            </td>
                            <td data-label="Status" class="td text-center">
                                @if ($product->is_active)
                                    <span class="badge badge-emerald">Aktif</span>
                                @else
                                    <span class="badge badge-slate">Nonaktif</span>
                                @endif
                            </td>
                            <td class="stack-actions td text-right whitespace-nowrap">
                                @if (auth()->user()->isAdmin())
                                    <a href="{{ route('products.edit', $product) }}" class="inline-flex items-center gap-1 text-xs font-medium text-cyan-600 hover:text-cyan-700"><x-icon name="pencil" class="h-3.5 w-3.5" /> Edit</a>
                                    @if ($product->transaction_items_exists || $product->stock_adjustments_exists)
                                        <span class="ml-3 inline-flex cursor-not-allowed items-center gap-1 text-xs font-medium text-slate-300" title="Sudah ada transaksi/stok — nonaktifkan produk sebagai gantinya"><x-icon name="trash" class="h-3.5 w-3.5" /> Hapus</span>
                                    @else
                                        <form method="POST" action="{{ route('products.destroy', $product) }}" class="ml-3 inline"
                                              onsubmit="return confirm('Hapus produk {{ $product->name }}?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="inline-flex items-center gap-1 text-xs font-medium text-rose-600 hover:text-rose-700"><x-icon name="trash" class="h-3.5 w-3.5" /> Hapus</button>
                                        </form>
                                    @endif
                                @else
                                    <span class="text-xs text-slate-300">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-xs text-slate-400">
                                <x-icon name="archive-box" class="mx-auto mb-2 block h-6 w-6 text-slate-300" />
                                @if (request('q'))
                                    Tidak ada produk yang cocok dengan "{{ request('q') }}".
                                @else
                                    Belum ada produk. Klik "Tambah Produk" untuk menambah.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($products->hasPages())
        <div class="mt-3">{{ $products->links('components.pagination') }}</div>
    @endif
</x-app-layout>
