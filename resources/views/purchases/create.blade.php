@php
    $initialItems = old('items', [['product_id' => '', 'qty' => 1, 'cost' => 0, 'expires_at' => '']]);
    $productOptions = $products->map(fn ($product) => [
        'id' => $product->id,
        'label' => $product->name.' ('.$product->sku.')',
        'cost' => (int) $product->cost,
        'stock' => (int) $product->stock,
    ])->values();
@endphp

<x-app-layout title="Pembelian Baru">
    <div class="mx-auto max-w-3xl">
        <a href="{{ route('purchases.index') }}" class="inline-flex items-center gap-1 text-xs font-medium text-slate-500 transition hover:text-slate-800">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
            </svg>
            Kembali ke pembelian
        </a>

        @if ($suppliers->isEmpty())
            <div class="card mt-2.5 p-6 text-center text-xs text-slate-500">
                Belum ada supplier aktif. <a href="{{ route('suppliers.index') }}" class="font-semibold text-cyan-600">Tambah supplier dulu</a>.
            </div>
        @else
            <form method="POST" action="{{ route('purchases.store') }}" class="mt-2.5 space-y-2.5"
                  x-data="{
                      items: @js($initialItems),
                      products: @js($productOptions),
                      product(id) { return this.products.find(p => String(p.id) === String(id)); },
                      pick(item) { const p = this.product(item.product_id); if (p && !Number(item.cost)) item.cost = p.cost; },
                      total() { return this.items.reduce((sum, i) => sum + (Number(i.qty) || 0) * (Number(i.cost) || 0), 0); },
                      format(v) { return 'Rp ' + Number(v || 0).toLocaleString('id-ID'); },
                  }">
                @csrf

                <div class="card">
                    <div class="card-head">
                        <h2 class="card-title flex items-center gap-1.5"><x-icon name="truck" class="h-4 w-4 shrink-0 text-slate-400" /> Pembelian Baru</h2>
                    </div>
                    <div class="grid gap-3 p-4 sm:grid-cols-3">
                        <div class="sm:col-span-3">
                            <label for="supplier_id" class="label">Supplier <span class="text-rose-500">*</span></label>
                            <select id="supplier_id" name="supplier_id" required class="input">
                                <option value="">Pilih supplier</option>
                                @foreach ($suppliers as $supplier)
                                    <option value="{{ $supplier->id }}" @selected((string) old('supplier_id') === (string) $supplier->id)>{{ $supplier->name }}</option>
                                @endforeach
                            </select>
                            @error('supplier_id')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="ordered_at" class="label">Tanggal <span class="text-rose-500">*</span></label>
                            <input id="ordered_at" type="date" name="ordered_at" value="{{ old('ordered_at', \App\Support\StoreClock::today()->toDateString()) }}" required class="input tabular-nums" />
                            @error('ordered_at')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="due_date" class="label">Jatuh tempo</label>
                            <input id="due_date" type="date" name="due_date" value="{{ old('due_date') }}" class="input tabular-nums" />
                            @error('due_date')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="note" class="label">Catatan</label>
                            <input id="note" type="text" name="note" value="{{ old('note') }}" maxlength="255" placeholder="mis. no. faktur" class="input" />
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-head">
                        <div>
                            <h2 class="card-title">Barang</h2>
                            <p class="mt-0.5 text-[11px] text-slate-400">Harga beli per unit. Harga beli produk akan dihitung ulang (rata-rata) saat barang diterima.</p>
                        </div>
                        <button type="button" @click="items.push({ product_id: '', qty: 1, cost: 0, expires_at: '' })" class="btn btn-ghost btn-sm"><x-icon name="plus" /> Barang</button>
                    </div>
                    <div class="space-y-1.5 p-4">
                        @error('items')<p class="text-[11px] text-rose-600">{{ $message }}</p>@enderror
                        @foreach ($errors->get('items.*') as $messages)
                            <p class="text-[11px] text-rose-600">{{ $messages[0] }}</p>
                        @endforeach
                        <template x-for="(item, index) in items" :key="index">
                            <div class="flex flex-wrap items-end gap-1.5">
                                <select :name="'items[' + index + '][product_id]'" x-model="item.product_id" @change="pick(item)" required aria-label="Produk" class="input h-8 min-w-48 flex-1">
                                    <option value="">Pilih produk</option>
                                    <template x-for="option in products" :key="option.id">
                                        <option :value="option.id" x-text="option.label" :selected="String(option.id) === String(item.product_id)"></option>
                                    </template>
                                </select>
                                <input type="number" :name="'items[' + index + '][qty]'" x-model="item.qty" min="1" step="1" required aria-label="Jumlah" class="input h-8 w-20 tabular-nums" />
                                <input type="number" :name="'items[' + index + '][cost]'" x-model="item.cost" min="0" step="1" required aria-label="Harga beli" class="input h-8 w-28 tabular-nums" />
                                <label class="text-[11px] text-slate-500">
                                    Kedaluwarsa
                                    <input type="date" :name="'items[' + index + '][expires_at]'" x-model="item.expires_at" class="input h-8 w-36 tabular-nums" />
                                </label>
                                <button type="button" @click="items.splice(index, 1)" x-show="items.length > 1" title="Hapus baris"
                                        class="flex h-8 w-8 items-center justify-center rounded-md text-slate-400 transition hover:bg-rose-50 hover:text-rose-600">
                                    <x-icon name="trash" class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </template>
                        <div class="flex justify-end border-t border-slate-100 pt-2 text-sm font-semibold text-slate-900">
                            Total <span class="ml-2 tabular-nums" x-text="format(total())"></span>
                        </div>
                    </div>
                </div>

                <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-700">
                    <input type="checkbox" name="receive_now" value="1" @checked(old('receive_now')) class="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600" />
                    Barang sudah diterima sekarang (langsung tambah stok)
                </label>

                <div class="flex items-center gap-2">
                    <button type="submit" class="btn btn-primary"><x-icon name="check" /> Simpan Pembelian</button>
                    <a href="{{ route('purchases.index') }}" class="btn btn-ghost"><x-icon name="x-mark" /> Batal</a>
                </div>
            </form>
        @endif
    </div>
</x-app-layout>
