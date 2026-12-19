<x-app-layout title="Sesuaikan Stok">
    <div class="mx-auto max-w-xl">
        <a href="{{ route('stock-adjustments.index') }}" class="inline-flex items-center gap-1 text-xs font-medium text-slate-500 transition hover:text-slate-800">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
            </svg>
            Kembali ke riwayat stok
        </a>

        <div class="card mt-2.5">
            <div class="card-head">
                <div>
                    <h2 class="card-title flex items-center gap-1.5"><x-icon name="adjustments-horizontal" class="h-4 w-4 shrink-0 text-slate-400" /> Penyesuaian Stok</h2>
                    <p class="mt-0.5 text-[11px] text-slate-400">Catat barang masuk, rusak, opname, atau koreksi stok.</p>
                </div>
            </div>

            <form method="POST" action="{{ route('stock-adjustments.store') }}" class="space-y-3 p-4">
                @csrf

                <div>
                    <label for="product_id" class="label">Produk <span class="text-rose-500">*</span></label>
                    <select id="product_id" name="product_id" required class="input">
                        <option value="">— Pilih produk —</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}" @selected((string) old('product_id', request('product')) === (string) $product->id)>
                                {{ $product->name }} — {{ $product->sku }} (stok {{ $product->stock }})
                            </option>
                        @endforeach
                    </select>
                    @error('product_id')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="mode" class="label">Jenis penyesuaian <span class="text-rose-500">*</span></label>
                        <select id="mode" name="mode" required class="input">
                            <option value="add" @selected(old('mode', 'add') === 'add')>Tambah stok</option>
                            <option value="subtract" @selected(old('mode') === 'subtract')>Kurangi stok</option>
                            <option value="set" @selected(old('mode') === 'set')>Set stok (opname)</option>
                        </select>
                        @error('mode')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="qty" class="label">Jumlah <span class="text-rose-500">*</span></label>
                        <input id="qty" type="number" name="qty" min="0" max="1000000" step="1" required
                               value="{{ old('qty') }}" placeholder="0" class="input tabular-nums" />
                        @error('qty')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                    </div>
                </div>
                <p class="text-[11px] text-slate-400">
                    <strong>Tambah</strong> menambahkan jumlah ke stok, <strong>Kurangi</strong> mengurangi stok,
                    <strong>Set</strong> menjadikan stok sama persis dengan jumlah (hasil hitung fisik).
                </p>

                <div>
                    <label for="reason" class="label">Alasan <span class="text-rose-500">*</span></label>
                    <select id="reason" name="reason" required class="input">
                        @foreach ($reasons as $value => $label)
                            <option value="{{ $value }}" @selected(old('reason', 'stock_opname') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('reason')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="note" class="label">Catatan</label>
                    <input id="note" type="text" name="note" maxlength="255" value="{{ old('note') }}"
                           placeholder="mis. hasil hitung fisik gudang" class="input" />
                    @error('note')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                </div>

                <div class="flex items-center gap-2 pt-1">
                    <button type="submit" class="btn btn-primary"><x-icon name="check" /> Simpan Penyesuaian</button>
                    <a href="{{ route('stock-adjustments.index') }}" class="btn btn-ghost"><x-icon name="x-mark" /> Batal</a>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
