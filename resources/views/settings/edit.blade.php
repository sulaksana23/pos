<x-app-layout title="Pengaturan Toko">
    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div>
            <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden"><span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600"><x-icon name="cog" class="h-4 w-4" /></span> Pengaturan Toko</h2>
            <p class="mt-0.5 text-xs text-slate-500">Identitas toko, zona waktu, teks struk, pajak default, poin pelanggan, dan printer thermal.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('settings.update') }}" class="mt-3 grid items-start gap-2.5 lg:grid-cols-[minmax(0,1fr)_320px]">
        @csrf
        @method('PUT')

        <div class="space-y-2.5">
            <div class="card">
                <div class="card-head">
                    <h2 class="card-title flex items-center gap-1.5"><x-icon name="building-storefront" class="h-4 w-4 shrink-0 text-slate-400" /> Identitas Toko</h2>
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
                    <div class="max-w-xs">
                        <label for="timezone" class="label">Zona waktu</label>
                        <select id="timezone" name="timezone" class="input">
                            @foreach (\App\Models\Setting::TIMEZONES as $value => $label)
                                <option value="{{ $value }}" @selected(old('timezone', $settings['timezone']) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-[11px] text-slate-400">Menentukan jam di struk serta pergantian hari pada laporan dan tutup kasir.</p>
                        @error('timezone')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <label class="flex items-center gap-2 text-[13px] text-slate-700">
                        <input type="hidden" name="require_shift" value="0">
                        <input type="checkbox" name="require_shift" value="1" class="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600"
                               @checked(old('require_shift', $settings['require_shift'])) />
                        Kasir wajib buka shift sebelum mencatat penjualan
                    </label>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="max_cashier_discount" class="label">Diskon manual kasir paling banyak (%)</label>
                            <input id="max_cashier_discount" type="number" name="max_cashier_discount" min="0" max="100" step="1" required value="{{ old('max_cashier_discount', $settings['max_cashier_discount']) }}" class="input tabular-nums" />
                            <p class="mt-1 text-[11px] text-slate-400">Dari subtotal. Admin tidak dibatasi.</p>
                            @error('max_cashier_discount')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="cash_rounding" class="label">Bulatkan total tunai ke bawah</label>
                            <select id="cash_rounding" name="cash_rounding" class="input">
                                @foreach (\App\Models\Setting::CASH_ROUNDINGS as $unit)
                                    <option value="{{ $unit }}" @selected((int) old('cash_rounding', $settings['cash_rounding']) === $unit)>{{ $unit === 0 ? 'Tidak dibulatkan' : 'Kelipatan Rp '.number_format($unit, 0, ',', '.') }}</option>
                                @endforeach
                            </select>
                            @error('cash_rounding')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-head">
                    <h2 class="card-title flex items-center gap-1.5"><x-icon name="receipt" class="h-4 w-4 shrink-0 text-slate-400" /> Struk &amp; Pajak</h2>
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

            <div class="card">
                <div class="card-head">
                    <h2 class="card-title flex items-center gap-1.5"><x-icon name="check-badge" class="h-4 w-4 shrink-0 text-slate-400" /> Poin Pelanggan</h2>
                    <span class="text-[11px] text-slate-400">Program loyalitas member</span>
                </div>
                <div class="p-3.5">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="loyalty_earn_per" class="label">Poin pelanggan: belanja per 1 poin (Rp)</label>
                            <input id="loyalty_earn_per" type="text" inputmode="numeric" x-number name="loyalty_earn_per"
                                   value="{{ old('loyalty_earn_per', $settings['loyalty_earn_per']) }}" class="input tabular-nums" />
                            <p class="mt-1 text-[11px] text-slate-400">mis. 10.000 = 1 poin tiap belanja Rp 10.000 (setelah diskon, sebelum PPN). 0 = nonaktif.</p>
                            @error('loyalty_earn_per')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="loyalty_point_value" class="label">Nilai tukar 1 poin (Rp)</label>
                            <input id="loyalty_point_value" type="text" inputmode="numeric" x-number name="loyalty_point_value"
                                   value="{{ old('loyalty_point_value', $settings['loyalty_point_value']) }}" class="input tabular-nums" />
                            <p class="mt-1 text-[11px] text-slate-400">Potongan harga per poin yang ditukar di kasir. 0 = penukaran nonaktif.</p>
                            @error('loyalty_point_value')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-head">
                    <h2 class="card-title flex items-center gap-1.5"><x-icon name="printer" class="h-4 w-4 shrink-0 text-slate-400" /> Printer Thermal</h2>
                    <span class="text-[11px] text-slate-400">ESC/POS via jaringan</span>
                </div>
                <div class="space-y-3 p-3.5">
                    <label class="flex items-center gap-2 text-[13px] text-slate-700">
                        <input type="hidden" name="printer_enabled" value="0">
                        <input type="checkbox" name="printer_enabled" value="1" class="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600"
                               @checked(old('printer_enabled', $settings['printer_enabled'])) />
                        Aktifkan cetak langsung ke printer thermal (ESC/POS jaringan)
                    </label>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                            <label for="printer_host" class="label">IP / host printer</label>
                            <input id="printer_host" type="text" name="printer_host" maxlength="255"
                                   value="{{ old('printer_host', $settings['printer_host']) }}"
                                   placeholder="mis. 192.168.1.100" class="input" />
                            @error('printer_host')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="printer_port" class="label">Port</label>
                            <input id="printer_port" type="number" name="printer_port" min="1" max="65535" step="1"
                                   value="{{ old('printer_port', $settings['printer_port']) }}" class="input tabular-nums" />
                            @error('printer_port')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div class="max-w-xs">
                        <label for="printer_paper_width" class="label">Lebar kertas</label>
                        <select id="printer_paper_width" name="printer_paper_width" class="input">
                            <option value="58" @selected((string) old('printer_paper_width', $settings['printer_paper_width']) === '58')>58 mm (32 karakter)</option>
                            <option value="80" @selected((string) old('printer_paper_width', $settings['printer_paper_width']) === '80')>80 mm (48 karakter)</option>
                        </select>
                        @error('printer_paper_width')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <label class="flex items-center gap-2 text-[13px] text-slate-700">
                        <input type="hidden" name="printer_auto_kitchen" value="0">
                        <input type="checkbox" name="printer_auto_kitchen" value="1" class="h-3.5 w-3.5 rounded border-slate-300 accent-cyan-600"
                               @checked(old('printer_auto_kitchen', $settings['printer_auto_kitchen'])) />
                        Cetak tiket dapur otomatis saat pesanan masuk
                    </label>
                    <p class="text-[11px] text-slate-400">Printer harus satu jaringan dengan server POS (umumnya port 9100).</p>
                </div>
            </div>
        </div>

        <div class="space-y-2.5">
            <div class="card p-3.5">
                <h2 class="card-title flex items-center gap-1.5"><x-icon name="eye" class="h-4 w-4 shrink-0 text-slate-400" /> Pratinjau Struk</h2>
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
                <button type="submit" class="btn btn-primary w-full"><x-icon name="check" /> Simpan Pengaturan</button>
                <p class="mt-2 text-[11px] text-slate-400">Perubahan langsung berlaku untuk struk, halaman login, dan nama toko di sidebar.</p>
            </div>

            <div class="card p-3.5">
                <div class="flex items-center gap-2">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-rose-50 text-rose-500">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="h-4 w-4">
                            <path d="m11.645 20.91-.007-.003-.022-.012a15.247 15.247 0 0 1-.383-.218 25.18 25.18 0 0 1-4.244-3.17C4.688 15.36 2.25 12.174 2.25 8.25 2.25 5.322 4.714 3 7.688 3A5.5 5.5 0 0 1 12 5.052 5.5 5.5 0 0 1 16.313 3c2.973 0 5.437 2.322 5.437 5.25 0 3.925-2.438 7.111-4.739 9.256a25.175 25.175 0 0 1-4.244 3.17 15.247 15.247 0 0 1-.383.219l-.022.012-.007.004-.003.001a.752.752 0 0 1-.704 0l-.003-.001Z" />
                        </svg>
                    </span>
                    <div class="min-w-0">
                        <h2 class="card-title flex items-center gap-1.5"><x-icon name="sparkles" class="h-4 w-4 shrink-0 text-slate-400" /> Dukung Pengembangan</h2>
                        <p class="mt-0.5 text-[11px] text-slate-400">Bantu biaya server &amp; pengembangan fitur baru.</p>
                    </div>
                </div>
                <a href="https://trakteer.id/bali_techsolution" target="_blank" rel="noopener noreferrer"
                   class="btn mt-3 w-full btn-danger">
                    <x-icon name="sparkles" /> Trakteer Bali Tech Solution
                </a>
            </div>
        </div>
    </form>
</x-app-layout>
