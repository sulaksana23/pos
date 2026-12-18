<x-app-layout title="Pengaturan Toko">
    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div>
            <h2 class="text-[15px] font-semibold tracking-tight text-slate-900">Pengaturan Toko</h2>
            <p class="mt-0.5 text-xs text-slate-500">Identitas toko, teks struk, dan pajak default.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('settings.update') }}" class="mt-3 grid gap-2.5 lg:grid-cols-[1fr,320px]">
        @csrf
        @method('PUT')

        <div class="space-y-2.5">
            <div class="card">
                <div class="card-head">
                    <h2 class="card-title">Identitas Toko</h2>
                </div>
                <div class="space-y-3 p-3.5">
                    <div>
                        <label for="store_name" class="label">Nama toko <span class="text-rose-500">*</span></label>
                        <input id="store_name" type="text" name="store_name" required maxlength="100"
                               value="{{ old('store_name', $settings['store_name']) }}" class="input" />
                        @error('store_name')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="store_address" class="label">Alamat</label>
                        <input id="store_address" type="text" name="store_address" maxlength="255"
                               value="{{ old('store_address', $settings['store_address']) }}"
                               placeholder="mis. Jl. Raya Denpasar No. 10, Bali" class="input" />
                        @error('store_address')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="store_phone" class="label">Nomor telepon</label>
                        <input id="store_phone" type="text" name="store_phone" maxlength="30"
                               value="{{ old('store_phone', $settings['store_phone']) }}"
                               placeholder="mis. 0812-3456-7890" class="input" />
                        @error('store_phone')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-head">
                    <h2 class="card-title">Struk &amp; Pajak</h2>
                </div>
                <div class="space-y-3 p-3.5">
                    <div>
                        <label for="receipt_footer" class="label">Teks footer struk</label>
                        <input id="receipt_footer" type="text" name="receipt_footer" maxlength="255"
                               value="{{ old('receipt_footer', $settings['receipt_footer']) }}"
                               placeholder="Terima kasih sudah berbelanja!" class="input" />
                        <p class="mt-1 text-[11px] text-slate-400">Tampil di bagian bawah struk cetak.</p>
                        @error('receipt_footer')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div class="max-w-xs">
                        <label for="default_tax_rate" class="label">PPN default (%)</label>
                        <input id="default_tax_rate" type="number" name="default_tax_rate" min="0" max="100" step="0.1" required
                               value="{{ old('default_tax_rate', $settings['default_tax_rate']) }}" class="input tabular-nums" />
                        <p class="mt-1 text-[11px] text-slate-400">Nilai awal PPN di layar kasir; kasir tetap bisa mengubah per transaksi.</p>
                        @error('default_tax_rate')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="space-y-2.5">
            <div class="card p-3.5">
                <h2 class="card-title">Pratinjau Struk</h2>
                <div class="mx-auto mt-3 w-full max-w-[230px] rounded-lg border border-dashed border-slate-300 bg-slate-50/60 p-3 text-center font-mono text-[10px] leading-relaxed text-slate-600">
                    <p class="text-[12px] font-bold text-slate-900">{{ $settings['store_name'] }}</p>
                    @if ($settings['store_address'])
                        <p>{{ $settings['store_address'] }}</p>
                    @endif
                    @if ($settings['store_phone'])
                        <p>{{ $settings['store_phone'] }}</p>
                    @endif
                    <p class="mt-2 text-slate-400">Struk Pembayaran</p>
                    <hr class="my-2 border-dashed border-slate-300">
                    <p class="text-left text-slate-400">Contoh item &nbsp; Rp 18.000</p>
                    <hr class="my-2 border-dashed border-slate-300">
                    <p class="text-left font-semibold text-slate-800">Total &nbsp; Rp 18.000</p>
                    <hr class="my-2 border-dashed border-slate-300">
                    <p class="text-slate-500">{{ $settings['receipt_footer'] ?: 'Terima kasih sudah berbelanja!' }}</p>
                </div>
            </div>

            <div class="card p-3.5">
                <button type="submit" class="btn btn-primary w-full">Simpan Pengaturan</button>
                <p class="mt-2 text-[11px] text-slate-400">Perubahan langsung berlaku untuk struk, halaman login, dan nama toko di sidebar.</p>
            </div>
        </div>
    </form>
</x-app-layout>
