@php
    // Isian satuan yang gagal memakai nama kolom yang sama dengan produk, jadi jangan sampai mengisi form produk.
    $unitInput = $errors->unit->any() ? old() : [];
    $recipeInput = $errors->recipe->any() ? old() : [];

    if ($unitInput !== [] || $recipeInput !== []) {
        session()->forget('_old_input');
    }
@endphp

<x-app-layout title="Edit Produk">
    <div class="mx-auto max-w-xl">
        <a href="{{ route('products.index') }}" class="inline-flex items-center gap-1 text-xs font-medium text-slate-500 transition hover:text-slate-800">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
            </svg>
            Kembali ke daftar produk
        </a>

        <div class="card mt-2.5">
            <div class="card-head">
                <div>
                    <h2 class="card-title flex items-center gap-1.5"><x-icon name="pencil" class="h-4 w-4 shrink-0 text-slate-400" /> Edit Produk</h2>
                    <p class="mt-0.5 text-[11px] text-slate-400">{{ $product->name }} &middot; {{ $product->sku }}</p>
                </div>
            </div>

            <form method="POST" action="{{ route('products.update', $product) }}" enctype="multipart/form-data" class="space-y-3 p-4">
                @csrf
                @method('PUT')
                @include('products._fields', ['product' => $product])

                <div class="flex items-center gap-2 pt-1">
                    <button type="submit" class="btn btn-primary"><x-icon name="check" /> Simpan Perubahan</button>
                    <a href="{{ route('products.index') }}" class="btn btn-ghost"><x-icon name="x-mark" /> Batal</a>
                </div>
            </form>
        </div>

        <div class="card mt-2.5">
            <div class="card-head">
                <div>
                    <h2 class="card-title flex items-center gap-1.5"><x-icon name="archive-box" class="h-4 w-4 shrink-0 text-slate-400" /> Satuan besar</h2>
                    <p class="mt-0.5 text-[11px] text-slate-400">Jual per dus, lusin, atau karung dengan harga dan barcode sendiri. Stok tetap dihitung per biji.</p>
                </div>
            </div>
            <ul class="divide-y divide-slate-100 text-xs">
                @foreach ($product->units as $unit)
                    <li class="flex items-center justify-between gap-2 px-4 py-2.5">
                        <span>
                            <span class="font-medium text-slate-800">{{ $unit->name }}</span>
                            <span class="text-slate-500">isi @angka($unit->qty) · @rupiah($unit->price)</span>
                            @if ($unit->barcode)
                                <span class="block font-mono text-[11px] text-slate-400">{{ $unit->barcode }}</span>
                            @endif
                        </span>
                        <form method="POST" action="{{ route('products.units.destroy', [$product, $unit]) }}" data-question="Hapus satuan {{ $unit->name }}?" onsubmit="return confirm(this.dataset.question)">
                            @csrf
                            @method('DELETE')
                            <button type="submit" title="Hapus satuan {{ $unit->name }}" class="btn btn-sm btn-danger"><x-icon name="trash" /></button>
                        </form>
                    </li>
                @endforeach
            </ul>
            <form method="POST" action="{{ route('products.units.store', $product) }}" class="grid grid-cols-2 gap-2 border-t border-slate-100 p-4 sm:grid-cols-[1fr_80px_1fr_1fr_auto] sm:items-end">
                @csrf
                <div>
                    <label for="unit_name" class="label">Nama</label>
                    <input id="unit_name" type="text" name="name" required maxlength="20" placeholder="Dus" value="{{ $unitInput['name'] ?? '' }}" class="input" />
                </div>
                <div>
                    <label for="unit_qty" class="label">Isi</label>
                    <input id="unit_qty" type="text" inputmode="numeric" x-number name="qty" required placeholder="24" value="{{ $unitInput['qty'] ?? '' }}" class="input tabular-nums" />
                </div>
                <div>
                    <label for="unit_price" class="label">Harga jual (Rp)</label>
                    <input id="unit_price" type="text" inputmode="numeric" x-number name="price" required value="{{ $unitInput['price'] ?? '' }}" class="input tabular-nums" />
                </div>
                <div>
                    <label for="unit_barcode" class="label">Barcode</label>
                    <input id="unit_barcode" type="text" name="barcode" maxlength="64" value="{{ $unitInput['barcode'] ?? '' }}" onkeydown="if (event.key === 'Enter') event.preventDefault()" class="input font-mono" />
                </div>
                <button type="submit" class="btn btn-primary max-sm:col-span-2"><x-icon name="plus" /> Tambah</button>
                @foreach ($errors->unit->all() as $message)
                    <p class="col-span-full text-[11px] text-rose-600">{{ $message }}</p>
                @endforeach
            </form>
        </div>

        @unless ($product->is_ingredient)
            <div class="card mt-2.5">
                <div class="card-head">
                    <div>
                        <h2 class="card-title flex items-center gap-1.5"><x-icon name="book-open" class="h-4 w-4 shrink-0 text-slate-400" /> Resep</h2>
                        <p class="mt-0.5 text-[11px] text-slate-400">Bahan untuk satu porsi. Setelah diisi, stok dan modal produk ini mengikuti bahannya.</p>
                    </div>
                    @if ($recipe->isNotEmpty())
                        <span class="text-xs font-semibold text-slate-700 tabular-nums">Modal @rupiah($recipe->sum(fn ($item) => $item->qty * $item->ingredient->cost))</span>
                    @endif
                </div>
                <ul class="divide-y divide-slate-100 text-xs">
                    @foreach ($recipe as $item)
                        <li class="flex items-center justify-between gap-2 px-4 py-2.5">
                            <span>
                                <span class="font-medium text-slate-800">{{ $item->ingredient->name }}</span>
                                <span class="text-slate-500">@angka($item->qty) {{ $item->ingredient->unit_name }}</span>
                            </span>
                            <form method="POST" action="{{ route('products.recipe-items.destroy', [$product, $item]) }}" data-question="Hapus {{ $item->ingredient->name }} dari resep?" onsubmit="return confirm(this.dataset.question)">
                                @csrf
                                @method('DELETE')
                                <button type="submit" title="Hapus {{ $item->ingredient->name }}" class="btn btn-sm btn-danger"><x-icon name="trash" /></button>
                            </form>
                        </li>
                    @endforeach
                </ul>
                @if ($ingredients->isEmpty())
                    <p class="border-t border-slate-100 p-4 text-xs text-slate-500">Belum ada bahan baku. Tambahkan produk dan centang "Bahan baku" dulu.</p>
                @else
                    <form method="POST" action="{{ route('products.recipe-items.store', $product) }}" class="grid grid-cols-[1fr_110px] gap-2 border-t border-slate-100 p-4 sm:grid-cols-[1fr_110px_auto] sm:items-end">
                        @csrf
                        <div>
                            <label for="ingredient_id" class="label">Bahan</label>
                            <select id="ingredient_id" name="ingredient_id" required class="input">
                                <option value="">Pilih bahan</option>
                                @foreach ($ingredients as $ingredient)
                                    <option value="{{ $ingredient->id }}" @selected((int) ($recipeInput['ingredient_id'] ?? 0) === $ingredient->id)>{{ $ingredient->name }}{{ $ingredient->unit_name ? " ({$ingredient->unit_name})" : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="recipe_qty" class="label">Jumlah</label>
                            <input id="recipe_qty" type="text" inputmode="numeric" x-number name="qty" required value="{{ $recipeInput['qty'] ?? '' }}" class="input tabular-nums" />
                        </div>
                        <button type="submit" class="btn btn-primary max-sm:col-span-2"><x-icon name="plus" /> Tambah</button>
                        @foreach ($errors->recipe->all() as $message)
                            <p class="col-span-full text-[11px] text-rose-600">{{ $message }}</p>
                        @endforeach
                    </form>
                @endif
            </div>
        @endunless
    </div>
</x-app-layout>
