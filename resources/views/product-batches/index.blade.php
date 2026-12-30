@php($warningDays = \App\Services\ExpiryService::WARNING_DAYS)

<x-app-layout title="Kedaluwarsa">
    <div class="flex flex-wrap items-end justify-between gap-2.5">
        <div>
            <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden">
                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600"><x-icon name="calendar" class="h-4 w-4" /></span>
                Kedaluwarsa
            </h2>
            <p class="mt-0.5 max-w-xl text-xs text-slate-500">Sisa per tanggal adalah perkiraan: barang dengan tanggal terlama dianggap terjual lebih dulu. Cocokkan dengan rak sebelum membuang.</p>
        </div>
        <div class="sm:text-right">
            <p class="text-[13px] font-semibold text-rose-700">{{ $expired->count() }} sudah lewat</p>
            <p class="text-[11px] text-slate-500">Modal @rupiah($expired->sum(fn ($batch) => $batch->remaining * $batch->product->cost)). {{ $soon->count() }} lagi dalam {{ $warningDays }} hari.</p>
        </div>
    </div>

    @error('qty')<p class="mt-2 text-xs text-rose-600">{{ $message }}</p>@enderror

    <div class="mt-3 grid items-start gap-3 lg:grid-cols-[minmax(0,1fr)_300px]" x-data="{ all: false }">
        <div>
            <div class="mb-2 flex gap-1.5">
                <button type="button" @click="all = false" :aria-pressed="!all" class="btn btn-sm" :class="all ? 'btn-ghost' : 'btn-primary'">Perlu perhatian ({{ $expired->count() + $soon->count() }})</button>
                <button type="button" @click="all = true" :aria-pressed="all" class="btn btn-sm" :class="all ? 'btn-primary' : 'btn-ghost'">Semua ({{ $batches->count() }})</button>
            </div>
            <ul class="card divide-y divide-slate-100 overflow-hidden">
                @foreach ($batches as $batch)
                    <li class="px-3.5 py-3" x-data="{ discarding: false }" @if ($batch->days_left > $warningDays) x-show="all" x-cloak @endif>
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                            <div class="min-w-40 flex-1">
                                <p class="text-[13px] font-medium text-slate-800">{{ $batch->product->name }}</p>
                                <p class="text-[11px] text-slate-500 tabular-nums">{{ $batch->expires_at->format('d/m/Y') }}, sisa @angka($batch->remaining)</p>
                            </div>
                            <span class="badge {{ $batch->days_left < 0 ? 'badge-rose' : ($batch->days_left <= $warningDays ? 'badge-amber' : 'badge-slate') }}">
                                {{ $batch->days_left < 0 ? 'Lewat '.abs($batch->days_left).' hari' : ($batch->days_left === 0 ? 'Hari ini' : $batch->days_left.' hari lagi') }}
                            </span>
                            <div class="flex gap-1.5">
                                <button type="button" @click="discarding = !discarding" class="btn btn-danger btn-sm">Buang</button>
                                <form method="POST" action="{{ route('expiry.destroy', $batch) }}" onsubmit="return confirm('Hapus catatan tanggal ini? Stok tidak berubah.')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-ghost btn-sm">Hapus catatan</button>
                                </form>
                            </div>
                        </div>
                        <form method="POST" action="{{ route('expiry.discard', $batch) }}" x-show="discarding" x-cloak class="mt-2 flex flex-wrap items-center gap-2 text-xs text-slate-600">
                            @csrf
                            <label for="discard-{{ $batch->id }}">Jumlah dibuang</label>
                            <input id="discard-{{ $batch->id }}" type="text" inputmode="numeric" x-number name="qty" required value="{{ $batch->remaining }}" class="input h-8 w-20 tabular-nums" />
                            <button type="submit" class="btn btn-danger btn-sm">Kurangi stok</button>
                        </form>
                    </li>
                @endforeach
                @if ($batches->isEmpty())
                    <li class="px-4 py-10 text-center text-xs text-slate-400">Belum ada tanggal kedaluwarsa. Isi saat membuat atau menerima pembelian, atau lewat formulir di halaman ini.</li>
                @elseif ($expired->isEmpty() && $soon->isEmpty())
                    <li x-show="!all" class="px-4 py-10 text-center text-xs text-slate-400">Tidak ada yang kedaluwarsa dalam {{ $warningDays }} hari.</li>
                @endif
            </ul>
        </div>

        <form method="POST" action="{{ route('expiry.store') }}" class="card space-y-3 p-3.5">
            @csrf
            <div>
                <h3 class="card-title">Beri tanggal stok yang ada</h3>
                <p class="mt-0.5 text-[11px] text-slate-500">Jumlah stok tidak berubah.</p>
            </div>
            <div>
                <label for="batch_product" class="label">Produk</label>
                <select id="batch_product" name="product_id" required class="input">
                    <option value="">Pilih produk</option>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}" @selected((string) old('product_id') === (string) $product->id)>{{ $product->name }} ({{ $product->sku }})</option>
                    @endforeach
                </select>
            </div>
            <div class="grid grid-cols-[90px_1fr] gap-2">
                <div>
                    <label for="batch_qty" class="label">Jumlah</label>
                    <input id="batch_qty" type="text" inputmode="numeric" x-number name="qty" required class="input tabular-nums" />
                </div>
                <div>
                    <label for="batch_date" class="label">Kedaluwarsa</label>
                    <input id="batch_date" type="date" name="expires_at" required value="{{ old('expires_at') }}" class="input tabular-nums" />
                </div>
            </div>
            <button type="submit" class="btn btn-primary w-full">Simpan tanggal</button>
        </form>
    </div>
</x-app-layout>
