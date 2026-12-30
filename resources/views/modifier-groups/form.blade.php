@php
    $isEdit = $group->exists;
    $initialOptions = old('options', $group->modifiers?->map(fn ($modifier) => [
        'id' => $modifier->id,
        'name' => $modifier->name,
        'price' => $modifier->price,
        'is_active' => $modifier->is_active,
    ])->values()->all() ?? []);

    if ($initialOptions === []) {
        $initialOptions = [['id' => null, 'name' => '', 'price' => 0, 'is_active' => true]];
    }

    $selectedProducts = collect(old('product_ids', $selectedProductIds))->map(fn ($id) => (int) $id)->all();
@endphp

<x-app-layout :title="$isEdit ? 'Ubah Grup' : 'Tambah Grup'">
    <div class="mx-auto max-w-2xl">
        <a href="{{ route('modifier-groups.index') }}" class="inline-flex items-center gap-1 text-xs font-medium text-slate-500 transition hover:text-slate-800">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
            </svg>
            Kembali ke varian &amp; tambahan
        </a>

        <form method="POST" action="{{ $isEdit ? route('modifier-groups.update', $group) : route('modifier-groups.store') }}"
              x-data="{ options: @js($initialOptions), productFilter: '' }" class="mt-2.5 space-y-2.5">
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <div class="card">
                <div class="card-head">
                    <h2 class="card-title flex items-center gap-1.5">
                        <x-icon name="adjustments-horizontal" class="h-4 w-4 shrink-0 text-slate-400" />
                        {{ $isEdit ? 'Ubah Grup' : 'Tambah Grup' }}
                    </h2>
                </div>
                <div class="space-y-3 p-4">
                    <div>
                        <label for="name" class="label">Nama grup <span class="text-rose-500">*</span></label>
                        <input id="name" type="text" name="name" value="{{ old('name', $group->name) }}" required maxlength="64"
                               placeholder="mis. Ukuran, Level Pedas, Topping" class="input" />
                        @error('name')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div class="grid gap-2 sm:grid-cols-3">
                        <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 bg-slate-50/60 px-2.5 py-2 text-xs text-slate-700">
                            <input type="hidden" name="is_multiple" value="0" />
                            <input type="checkbox" name="is_multiple" value="1" @checked(old('is_multiple', $group->is_multiple))
                                   class="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600" />
                            Boleh pilih beberapa
                        </label>
                        <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 bg-slate-50/60 px-2.5 py-2 text-xs text-slate-700">
                            <input type="hidden" name="is_required" value="0" />
                            <input type="checkbox" name="is_required" value="1" @checked(old('is_required', $group->is_required))
                                   class="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600" />
                            Wajib dipilih
                        </label>
                        <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 bg-slate-50/60 px-2.5 py-2 text-xs text-slate-700">
                            <input type="hidden" name="is_active" value="0" />
                            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $group->is_active))
                                   class="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600" />
                            Aktif
                        </label>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-head">
                    <div>
                        <h2 class="card-title">Opsi</h2>
                        <p class="mt-0.5 text-[11px] text-slate-400">Harga tambahan per item. Isi 0 bila gratis.</p>
                    </div>
                    <button type="button" @click="options.push({ id: null, name: '', price: 0, is_active: true })" class="btn btn-ghost btn-sm">
                        <x-icon name="plus" /> Opsi
                    </button>
                </div>
                <div class="space-y-1.5 p-4">
                    @error('options')<p class="text-[11px] text-rose-600">{{ $message }}</p>@enderror
                    @foreach ($errors->get('options.*') as $messages)
                        <p class="text-[11px] text-rose-600">{{ $messages[0] }}</p>
                    @endforeach
                    <template x-for="(option, index) in options" :key="index">
                        <div class="grid grid-cols-[minmax(0,1fr)_110px_auto_auto] items-center gap-1.5">
                            <input type="hidden" :name="'options[' + index + '][id]'" :value="option.id ?? ''" />
                            <input type="text" :name="'options[' + index + '][name]'" x-model="option.name" required maxlength="64"
                                   placeholder="mis. Large" aria-label="Nama opsi" class="input h-8" />
                            <input type="text" inputmode="numeric" x-number :name="'options[' + index + '][price]'" x-model="option.price"
                                   aria-label="Harga tambahan" class="input h-8 tabular-nums" />
                            <label class="flex items-center gap-1 text-[11px] text-slate-500">
                                <input type="checkbox" :name="'options[' + index + '][is_active]'" value="1" x-model="option.is_active"
                                       class="h-3 w-3 rounded border-slate-300 accent-cyan-600" />
                                Aktif
                            </label>
                            <button type="button" @click="options.splice(index, 1)" x-show="options.length > 1" title="Hapus opsi"
                                    class="flex h-8 w-8 items-center justify-center rounded-md text-slate-400 transition hover:bg-rose-50 hover:text-rose-600">
                                <x-icon name="trash" class="h-3.5 w-3.5" />
                            </button>
                        </div>
                    </template>
                </div>
            </div>

            <div class="card">
                <div class="card-head">
                    <div>
                        <h2 class="card-title">Produk</h2>
                        <p class="mt-0.5 text-[11px] text-slate-400">Produk yang menampilkan grup ini saat dipilih.</p>
                    </div>
                    <input type="search" x-model="productFilter" placeholder="Cari produk" aria-label="Cari produk" class="input h-8 w-40" />
                </div>
                <div class="grid max-h-72 gap-1 overflow-y-auto p-4 sm:grid-cols-2">
                    @forelse ($products as $product)
                        <label class="flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-xs text-slate-700 hover:bg-slate-50"
                               x-show="!productFilter || @js(mb_strtolower($product->name.' '.$product->category)).includes(productFilter.toLowerCase())">
                            <input type="checkbox" name="product_ids[]" value="{{ $product->id }}" @checked(in_array($product->id, $selectedProducts, true))
                                   class="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600" />
                            <span class="truncate">{{ $product->name }}</span>
                            @if ($product->category)
                                <span class="truncate text-[10px] text-slate-400">{{ $product->category }}</span>
                            @endif
                        </label>
                    @empty
                        <p class="text-xs text-slate-400">Belum ada produk.</p>
                    @endforelse
                </div>
            </div>

            <div class="flex items-center gap-2">
                <button type="submit" class="btn btn-primary"><x-icon name="check" /> Simpan</button>
                <a href="{{ route('modifier-groups.index') }}" class="btn btn-ghost"><x-icon name="x-mark" /> Batal</a>
            </div>
        </form>
    </div>
</x-app-layout>
