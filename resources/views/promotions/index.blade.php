@php
    $value = fn (string $field, mixed $default = null) => old($field, $editing?->{$field} ?? $default);
    $scope = old('scope', match (true) {
        $editing === null, $editing->product_id !== null => 'product',
        $editing->category !== null => 'category',
        default => 'all',
    });
@endphp

<x-app-layout title="Promo Otomatis">
    <div>
        <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden">
            <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600"><x-icon name="sparkles" class="h-4 w-4" /></span>
            Promo Otomatis
        </h2>
        <p class="mt-0.5 text-xs text-slate-500">Beli X gratis Y atau diskon persen, termasuk happy hour. Kasir tidak perlu memasukkan kode; potongan terbaik dipasang sendiri di keranjang.</p>
    </div>

    <form method="POST" action="{{ $editing ? route('promotions.update', $editing) : route('promotions.store') }}" class="card mt-3 p-3.5"
          x-data="{ kind: @js($value('kind', 'free_items')), scope: @js($scope) }">
        @csrf
        @if ($editing) @method('PUT') @endif
        <h3 class="card-title mb-2.5">{{ $editing ? 'Ubah '.$editing->name : 'Tambah promo' }}</h3>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="lg:col-span-2">
                <label for="name" class="label">Nama promo <span class="text-rose-500">*</span></label>
                <input id="name" type="text" name="name" value="{{ $value('name') }}" required maxlength="100" placeholder="Happy hour kopi" class="input" />
                @error('name')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="kind" class="label">Jenis</label>
                <select id="kind" name="kind" x-model="kind" class="input">
                    @foreach (\App\Models\Promotion::KINDS as $kind => $label)
                        <option value="{{ $kind }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div x-show="kind === 'free_items'" class="grid grid-cols-2 gap-2">
                <div>
                    <label for="buy_qty" class="label">Beli</label>
                    <input id="buy_qty" type="number" name="buy_qty" value="{{ $value('buy_qty') ?: 2 }}" min="1" max="999" :disabled="kind !== 'free_items'" class="input tabular-nums" />
                </div>
                <div>
                    <label for="free_qty" class="label">Gratis</label>
                    <input id="free_qty" type="number" name="free_qty" value="{{ $value('free_qty') ?: 1 }}" min="1" max="999" :disabled="kind !== 'free_items'" class="input tabular-nums" />
                </div>
                @error('buy_qty')<p class="col-span-2 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                @error('free_qty')<p class="col-span-2 text-[11px] text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div x-show="kind === 'percent'" x-cloak>
                <label for="percent" class="label">Diskon (%)</label>
                <input id="percent" type="number" name="percent" value="{{ $value('percent') ?: 10 }}" min="1" max="100" :disabled="kind !== 'percent'" class="input tabular-nums" />
                @error('percent')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="scope" class="label">Berlaku untuk</label>
                <select id="scope" name="scope" x-model="scope" class="input">
                    <option value="product">Satu produk</option>
                    <option value="category">Satu kategori</option>
                    <option value="all">Semua produk</option>
                </select>
            </div>
            {{-- Pilihan yang tidak dipakai dimatikan supaya tidak ikut terkirim; yang dipakai wajib diisi. --}}
            <div x-show="scope === 'product'" class="lg:col-span-3">
                <label for="product_id" class="label">Produk</label>
                <select id="product_id" name="product_id" :disabled="scope !== 'product'" required class="input">
                    <option value="">Pilih produk</option>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}" @selected((int) $value('product_id') === $product->id)>{{ $product->name }} ({{ $product->sku }})</option>
                    @endforeach
                </select>
                @error('product_id')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div x-show="scope === 'category'" x-cloak class="lg:col-span-3">
                <label for="category" class="label">Kategori</label>
                <select id="category" name="category" :disabled="scope !== 'category'" required class="input">
                    <option value="">Pilih kategori</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category }}" @selected($value('category') === $category)>{{ $category }}</option>
                    @endforeach
                </select>
                @error('category')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div x-show="scope === 'all'" x-cloak class="hidden lg:col-span-3 lg:block"></div>
            <div>
                <label for="starts_on" class="label">Mulai tanggal (opsional)</label>
                <input id="starts_on" type="date" name="starts_on" value="{{ old('starts_on', $editing?->starts_on?->toDateString()) }}" class="input tabular-nums" />
            </div>
            <div>
                <label for="ends_on" class="label">Sampai tanggal (opsional)</label>
                <input id="ends_on" type="date" name="ends_on" value="{{ old('ends_on', $editing?->ends_on?->toDateString()) }}" class="input tabular-nums" />
                @error('ends_on')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="start_time" class="label">Jam mulai (happy hour)</label>
                <input id="start_time" type="time" name="start_time" value="{{ $value('start_time') }}" class="input tabular-nums" />
                @error('start_time')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="end_time" class="label">Jam selesai</label>
                <input id="end_time" type="time" name="end_time" value="{{ $value('end_time') }}" class="input tabular-nums" />
                @error('end_time')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
            </div>
        </div>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
            <label class="flex items-center gap-2 text-xs text-slate-700">
                <input type="hidden" name="is_active" value="0" />
                <input type="checkbox" name="is_active" value="1" @checked($value('is_active', true)) class="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600" />
                Aktif
            </label>
            <div class="flex gap-2">
                @if ($editing)
                    <a href="{{ route('promotions.index') }}" class="btn btn-ghost">Batal</a>
                @endif
                <button type="submit" class="btn btn-primary"><x-icon name="check" /> {{ $editing ? 'Simpan perubahan' : 'Tambah promo' }}</button>
            </div>
        </div>
    </form>

    <div class="card mt-2.5 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="stack-table w-full text-left text-xs">
                <thead class="border-b border-slate-100 bg-slate-50/50">
                    <tr>
                        <th class="th">Nama</th>
                        <th class="th">Promo</th>
                        <th class="th">Untuk</th>
                        <th class="th">Waktu</th>
                        <th class="th text-center">Status</th>
                        <th class="th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-600">
                    @forelse ($promotions as $promotion)
                        <tr>
                            <td class="stack-title td font-medium text-slate-800">{{ $promotion->name }}</td>
                            <td data-label="Promo" class="td">{{ $promotion->label() }}</td>
                            <td data-label="Untuk" class="td">{{ $promotion->product?->name ?? ($promotion->category ? "Kategori {$promotion->category}" : 'Semua produk') }}</td>
                            <td data-label="Waktu" class="td tabular-nums">
                                @if ($promotion->starts_on || $promotion->ends_on)
                                    {{ $promotion->starts_on?->format('d/m/Y') ?? '…' }} s/d {{ $promotion->ends_on?->format('d/m/Y') ?? '…' }}
                                @else
                                    Setiap hari
                                @endif
                                @if ($promotion->start_time)
                                    <span class="block text-[11px] text-slate-500">{{ $promotion->start_time }}–{{ $promotion->end_time }}</span>
                                @endif
                            </td>
                            <td data-label="Status" class="td text-center"><span class="badge {{ $promotion->is_active ? 'badge-emerald' : 'badge-slate' }}">{{ $promotion->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td class="stack-actions td whitespace-nowrap text-right">
                                <a href="{{ route('promotions.index', ['edit' => $promotion->id]) }}" class="btn btn-ghost btn-sm"><x-icon name="pencil" /> Ubah</a>
                                <form method="POST" action="{{ route('promotions.destroy', $promotion) }}" class="ml-1 inline" data-question="Hapus promo {{ $promotion->name }}?" onsubmit="return confirm(this.dataset.question)">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" title="Hapus promo" class="btn btn-sm btn-danger"><x-icon name="trash" /></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-xs text-slate-400">
                                <x-icon name="sparkles" class="mx-auto mb-2 block h-6 w-6 text-slate-300" />
                                Belum ada promo.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
