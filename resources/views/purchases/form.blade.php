@php
    $title = $purchase->exists ? "Ubah {$purchase->code}" : 'Pembelian Baru';
    $backUrl = $purchase->exists ? route('purchases.show', $purchase) : route('purchases.index');
    $formConfig = [
        'products' => $products,
        'suppliers' => $suppliers->map->only(['id', 'payment_terms']),
        'suggestions' => $suggestions,
        'items' => array_values(old('items', $rows->all())),
        'supplierId' => old('supplier_id', $purchase->supplier_id),
        'orderedAt' => old('ordered_at', $purchase->ordered_at->toDateString()),
        'dueDate' => old('due_date', $purchase->due_date?->toDateString()),
    ];
@endphp

<x-app-layout :title="$title">
    <div class="mx-auto max-w-5xl">
        <a href="{{ $backUrl }}" class="inline-flex items-center gap-1 text-xs font-medium text-slate-500 transition hover:text-slate-800">
            <x-icon name="arrow-left" class="h-3.5 w-3.5" /> Kembali
        </a>

        @if ($itemsLocked)
            <p class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                Sebagian barang sudah datang, jadi hanya jatuh tempo, batas terima, dan catatan yang bisa diubah.
            </p>
        @endif

        @if ($suppliers->isEmpty())
            <div class="card mt-2.5 p-6 text-center text-xs text-slate-500">
                Belum ada supplier aktif. <a href="{{ route('suppliers.index') }}" class="font-semibold text-cyan-600">Tambah supplier dulu</a>.
            </div>
        @else
            <form method="POST" action="{{ $purchase->exists ? route('purchases.update', $purchase) : route('purchases.store') }}" class="mt-2.5 space-y-2.5"
                  x-data="purchaseForm(@js($formConfig))">
                @csrf
                @if ($purchase->exists)
                    @method('PUT')
                @endif

                <div class="card">
                    <div class="card-head">
                        <h2 class="card-title flex items-center gap-1.5"><x-icon name="truck" class="h-4 w-4 shrink-0 text-slate-400" /> {{ $title }}</h2>
                    </div>
                    <div class="grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label for="supplier_id" class="label">Supplier <span class="text-rose-500">*</span></label>
                            <select id="supplier_id" name="supplier_id" required class="input" x-model="supplierId" @change="fillDueDate()" @disabled($itemsLocked)>
                                <option value="">Pilih supplier</option>
                                @foreach ($suppliers as $supplier)
                                    <option value="{{ $supplier->id }}">{{ $supplier->name }}{{ $supplier->payment_terms > 0 ? " (tempo {$supplier->payment_terms} hari)" : '' }}</option>
                                @endforeach
                            </select>
                            @error('supplier_id')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="ordered_at" class="label">Tanggal pesan <span class="text-rose-500">*</span></label>
                            <input id="ordered_at" type="date" name="ordered_at" x-model="orderedAt" @change="changeOrderedAt()" max="{{ \App\Support\StoreClock::today()->toDateString() }}" required class="input tabular-nums" @disabled($itemsLocked) />
                            @error('ordered_at')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="due_date" class="label">Jatuh tempo</label>
                            <input id="due_date" type="date" name="due_date" x-model="dueDate" class="input tabular-nums" />
                            <p x-show="terms() > 0" x-cloak class="mt-1 text-[11px] text-slate-400">Otomatis dari tempo supplier (<span x-text="terms()"></span> hari), bisa diubah.</p>
                            @error('due_date')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="not_after" class="label">Batas terima</label>
                            <input id="not_after" type="date" name="not_after" value="{{ old('not_after', $purchase->not_after?->toDateString()) }}" :min="orderedAt" class="input tabular-nums" />
                            <p class="mt-1 text-[11px] text-slate-400">Barang yang datang setelah tanggal ini ditolak.</p>
                            @error('not_after')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                        </div>
                        <div class="sm:col-span-2 lg:col-span-4">
                            <label for="note" class="label">Catatan</label>
                            <input id="note" type="text" name="note" value="{{ old('note', $purchase->note) }}" maxlength="255" placeholder="mis. no. faktur" class="input" />
                        </div>
                    </div>
                </div>

                <fieldset class="card disabled:opacity-60" @disabled($itemsLocked)>
                    <div class="card-head flex-wrap">
                        <div>
                            <h2 class="card-title">Barang</h2>
                            <p class="mt-0.5 text-[11px] text-slate-400">Harga beli produk dihitung ulang (rata-rata) saat barang diterima.</p>
                        </div>
                        <div class="flex flex-wrap gap-1.5">
                            @if (count($suggestions) > 0)
                                <button type="button" @click="fillSuggestions()" class="btn btn-sm border border-amber-200 bg-amber-50 text-amber-700 hover:bg-amber-100">
                                    <x-icon name="bolt" /> Isi dari stok menipis ({{ count($suggestions) }})
                                </button>
                            @endif
                            <button type="button" @click="addItem()" class="btn btn-ghost btn-sm"><x-icon name="plus" /> Barang</button>
                        </div>
                    </div>
                    <div class="space-y-1.5 p-4">
                        @error('items')<p class="text-[11px] text-rose-600">{{ $message }}</p>@enderror
                        @foreach ($errors->get('items.*') as $messages)
                            <p class="text-[11px] text-rose-600">{{ $messages[0] }}</p>
                        @endforeach
                        <template x-for="(item, index) in items" :key="index">
                            <div class="flex flex-wrap items-end gap-1.5">
                                <select :name="'items[' + index + '][product_id]'" x-model="item.product_id" @change="pickProduct(item)" required aria-label="Produk" class="input h-8 min-w-48 flex-1">
                                    <option value="">Pilih produk</option>
                                    <template x-for="option in products" :key="option.id">
                                        <option :value="option.id" x-text="option.label" :selected="String(option.id) === String(item.product_id)"></option>
                                    </template>
                                </select>
                                <label class="text-[11px] text-slate-500">
                                    Jumlah
                                    <input type="text" inputmode="numeric" x-number :name="'items[' + index + '][qty]'" x-model="item.qty" required class="input h-8 w-20 tabular-nums" />
                                </label>
                                <label x-show="unitsOf(item).length > 0" class="text-[11px] text-slate-500">
                                    Satuan
                                    <select :name="'items[' + index + '][unit_id]'" @change="pickUnit(item, $event.target.value)" class="input h-8 w-28">
                                        <option value="">Biji</option>
                                        <template x-for="unit in unitsOf(item)" :key="unit.id">
                                            <option :value="unit.id" x-text="unit.name + ' (' + unit.qty + ')'" :selected="String(unit.id) === String(item.unit_id)"></option>
                                        </template>
                                    </select>
                                </label>
                                <label class="text-[11px] text-slate-500">
                                    <span x-text="item.unit_id ? 'Harga per satuan' : 'Harga beli'"></span>
                                    <input type="text" inputmode="numeric" x-number :name="'items[' + index + '][cost]'" x-model="item.cost" required class="input h-8 w-28 tabular-nums" />
                                </label>
                                <label class="text-[11px] text-slate-500">
                                    Kedaluwarsa
                                    <input type="date" :name="'items[' + index + '][expires_at]'" x-model="item.expires_at" class="input h-8 w-36 tabular-nums" />
                                </label>
                                <span class="w-24 pb-2 text-right text-xs font-medium text-slate-700 tabular-nums" x-text="format(lineTotal(item))"></span>
                                <button type="button" @click="items.splice(index, 1)" :disabled="items.length === 1" title="Hapus baris"
                                        class="flex h-8 w-8 items-center justify-center rounded-md text-slate-400 transition hover:bg-rose-50 hover:text-rose-600 disabled:opacity-40">
                                    <x-icon name="trash" class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </template>
                        <div class="flex justify-end border-t border-slate-100 pt-2 text-sm font-semibold text-slate-900">
                            Total <span class="ml-2 tabular-nums" x-text="format(total())"></span>
                        </div>
                    </div>
                </fieldset>

                @unless ($purchase->exists)
                    <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-700">
                        <input type="checkbox" name="receive_now" value="1" @checked(old('receive_now')) class="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600" />
                        Barang sudah diterima sekarang (langsung tambah stok)
                    </label>
                @endunless

                <div class="flex items-center gap-2">
                    <button type="submit" class="btn btn-primary"><x-icon name="check" /> {{ $purchase->exists ? 'Simpan Perubahan' : 'Simpan Pembelian' }}</button>
                    <a href="{{ $backUrl }}" class="btn btn-ghost"><x-icon name="x-mark" /> Batal</a>
                </div>
            </form>
        @endif
    </div>
</x-app-layout>
