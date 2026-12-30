@php
    $product = $product ?? null;
@endphp

<div x-data="productPhoto(@js($product?->image))" class="flex items-center gap-3">
    <span class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-slate-200 bg-slate-50 text-slate-300">
        <img x-show="preview" x-cloak :src="preview" alt="Foto produk" class="h-full w-full object-cover" />
        <span x-show="!preview"><x-icon name="archive-box" class="h-6 w-6" /></span>
    </span>
    <div class="min-w-0 flex-1">
        <label for="photo" class="label">Foto produk</label>
        <input id="photo" x-ref="photo" type="file" name="photo" accept="image/*" @change="pick($el)" class="w-full text-[11px] text-slate-500" />
        <input type="hidden" name="remove_photo" :value="removed ? 1 : 0" />
        <button type="button" x-show="preview" x-cloak @click="remove($refs.photo)" class="mt-1 text-[11px] font-medium text-rose-600">Hapus foto</button>
        <p x-show="error" x-cloak x-text="error" class="mt-1 text-[11px] text-rose-600"></p>
        @error('photo')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>
</div>

<div>
    <label for="name" class="label">Nama produk <span class="text-rose-500">*</span></label>
    <input id="name" type="text" name="name" value="{{ old('name', $product?->name) }}" required placeholder="mis. Kopi Susu Gula Aren"
           class="input" />
    @error('name')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
</div>

<div class="grid gap-3 sm:grid-cols-2">
    <div>
        <label for="sku" class="label">SKU <span class="text-rose-500">*</span></label>
        <input id="sku" type="text" name="sku" value="{{ old('sku', $product?->sku) }}" required placeholder="mis. KP-001"
               class="input font-mono" />
        @error('sku')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="category" class="label">Kategori</label>
        @php $selectedCategory = old('category', $product?->category); @endphp
        <select id="category" name="category" class="input">
            <option value="">Tanpa kategori</option>
            @foreach ($categoryOptions as $categoryOption)
                <option value="{{ $categoryOption }}" @selected($selectedCategory === $categoryOption)>{{ $categoryOption }}</option>
            @endforeach
        </select>
        @if (auth()->user()->isAdmin())
            <p class="mt-1 text-[11px] text-slate-400">
                Kategori belum ada? <a href="{{ route('categories.index') }}" class="font-medium text-cyan-600 hover:text-cyan-700">Kelola kategori</a>
            </p>
        @endif
        @error('category')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>
</div>

<div>
    <label for="barcode" class="label">Barcode</label>
    {{-- Alat pemindai mengakhiri dengan Enter; jangan sampai formulir terkirim sebelum lengkap. --}}
    <input id="barcode" type="text" name="barcode" value="{{ old('barcode', $product?->barcode) }}" maxlength="64"
           placeholder="Klik di sini lalu pindai kemasannya" onkeydown="if (event.key === 'Enter') event.preventDefault()"
           class="input font-mono" />
    @error('barcode')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
</div>

<div class="grid gap-3 sm:grid-cols-2">
    <div>
        <label for="price" class="label">Harga jual (Rp) <span class="text-rose-500">*</span></label>
        <input id="price" type="text" inputmode="numeric" x-number name="price" value="{{ old('price', $product?->price) }}" required
               class="input tabular-nums" />
        @error('price')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="cost" class="label">Harga beli (Rp)</label>
        <input id="cost" type="text" inputmode="numeric" x-number name="cost" value="{{ old('cost', $product?->cost) }}"
               class="input tabular-nums" />
        @error('cost')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>
</div>

<div class="grid gap-3 sm:grid-cols-2">
    <div>
        <label for="wholesale_min_qty" class="label">Grosir mulai beli (jumlah)</label>
        <input id="wholesale_min_qty" type="number" name="wholesale_min_qty" value="{{ old('wholesale_min_qty', $product?->wholesale_min_qty) }}" min="2" max="999" step="1"
               placeholder="mis. 12" class="input tabular-nums" />
        @error('wholesale_min_qty')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="wholesale_price" class="label">Harga grosir per barang (Rp)</label>
        <input id="wholesale_price" type="text" inputmode="numeric" x-number name="wholesale_price" value="{{ old('wholesale_price', $product?->wholesale_price) }}"
               placeholder="Kosongkan bila tidak ada" class="input tabular-nums" />
        @error('wholesale_price')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>
</div>

@if (isset($branches) && $branches->count() > 1)
    <fieldset class="rounded-lg border border-slate-200 p-3">
        <legend class="px-1 text-[11px] font-medium text-slate-600">Harga per cabang</legend>
        <p class="mb-2 text-[11px] text-slate-500">Kosongkan bila sama dengan harga jual di atas. Harga grosir berlaku selama lebih murah dari harga cabangnya.</p>
        <div class="grid gap-2 sm:grid-cols-2">
            @foreach ($branches as $branch)
                <div>
                    <label for="branch_price_{{ $branch->id }}" class="label">{{ $branch->name }} (Rp)</label>
                    <input id="branch_price_{{ $branch->id }}" type="text" inputmode="numeric" x-number name="branch_prices[{{ $branch->id }}]" value="{{ old("branch_prices.{$branch->id}", $branchPrices[$branch->id] ?? '') }}"
                           placeholder="{{ $product ? \App\Support\Money::number($product->price) : '' }}" class="input tabular-nums" />
                    @error("branch_prices.{$branch->id}")<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                </div>
            @endforeach
        </div>
    </fieldset>
@endif

<div class="grid gap-3 sm:grid-cols-2">
    <div>
        <label for="stock" class="label">Stok <span class="text-rose-500">*</span></label>
        <input id="stock" type="text" inputmode="numeric" x-number name="stock" value="{{ old('stock', $product?->stock ?? 0) }}" required
               class="input tabular-nums" />
        @error('stock')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="stock_alert" class="label">Batas stok menipis</label>
        <input id="stock_alert" type="text" inputmode="numeric" x-number name="stock_alert" value="{{ old('stock_alert', $product?->stock_alert ?? 5) }}"
               class="input tabular-nums" />
        @error('stock_alert')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>
</div>

<label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 bg-slate-50/60 px-2.5 py-2">
    <input type="hidden" name="is_active" value="0" />
    <input id="is_active" type="checkbox" name="is_active" value="1"
           {{ old('is_active', $product?->is_active ?? true) ? 'checked' : '' }}
           class="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600" />
    <span class="text-xs text-slate-700">Produk aktif <span class="text-slate-400">(tampil di kasir)</span></span>
</label>

<div class="grid gap-3 sm:grid-cols-2 sm:items-end">
    <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 bg-slate-50/60 px-2.5 py-2">
        <input type="hidden" name="is_ingredient" value="0" />
        <input type="checkbox" name="is_ingredient" value="1" @checked(old('is_ingredient', $product?->is_ingredient)) class="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600" />
        <span class="text-xs text-slate-700">Bahan baku <span class="text-slate-400">(tidak dijual di kasir)</span></span>
    </label>
    <div>
        <label for="base_unit" class="label">Satuan stok</label>
        <input id="base_unit" type="text" name="unit_name" value="{{ old('unit_name', $product?->unit_name) }}" maxlength="20" placeholder="mis. gram, ml, pcs" class="input" />
        @error('unit_name')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
    </div>
</div>
@error('is_ingredient')<p class="text-[11px] text-rose-600">{{ $message }}</p>@enderror
