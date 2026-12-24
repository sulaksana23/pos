<x-app-layout title="Tutup Kasir">
    <div class="flex flex-wrap items-end justify-between gap-2.5">
        <div>
            <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900"><span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600"><x-icon name="lock-closed" class="h-4 w-4" /></span> Tutup Kasir</h2>
            <p class="mt-0.5 text-xs text-slate-500">Cocokkan uang tunai di laci dengan penjualan tunai, retur, dan beban tunai pada tanggal terpilih.</p>
        </div>

        <form method="GET" action="{{ route('cash-closings.index') }}" class="flex items-end gap-2">
            <div>
                <label for="date" class="label">Tanggal</label>
                <input id="date" type="date" name="date" value="{{ $date->format('Y-m-d') }}" max="{{ today()->format('Y-m-d') }}" class="input tabular-nums" />
            </div>
            <button type="submit" class="btn btn-ghost"><x-icon name="eye" /> Tampilkan</button>
        </form>
    </div>

    {{-- Ringkasan tanggal terpilih --}}
    <div class="mt-3 grid grid-cols-2 gap-2.5 xl:grid-cols-5">
        <div class="card p-3">
            <p class="text-[11px] font-medium text-slate-500">Penjualan tunai</p>
            <p class="mt-1 text-lg font-semibold tracking-tight text-slate-900 tabular-nums">Rp {{ number_format($summary['cash_sales'], 0, ',', '.') }}</p>
            <p class="mt-1 text-[11px] font-medium text-slate-400">{{ $summary['transaction_count'] }} transaksi selesai</p>
        </div>
        <div class="card p-3">
            <p class="text-[11px] font-medium text-slate-500">Beban &amp; bayar supplier tunai</p>
            <p class="mt-1 text-lg font-semibold tracking-tight text-rose-600 tabular-nums">- Rp {{ number_format($summary['cash_expenses'], 0, ',', '.') }}</p>
            <p class="mt-1 text-[11px] font-medium text-slate-400">Beban operasional dibayar tunai</p>
        </div>
        <div class="card p-3">
            <p class="text-[11px] font-medium text-slate-500">Retur tunai</p>
            <p class="mt-1 text-lg font-semibold tracking-tight text-amber-700 tabular-nums">- Rp {{ number_format($summary['cash_refunds'], 0, ',', '.') }}</p>
            <p class="mt-1 text-[11px] font-medium text-slate-400">Kas keluar untuk refund tunai</p>
        </div>
        <div class="card p-3">
            <p class="text-[11px] font-medium text-slate-500">Penjualan non-tunai</p>
            <p class="mt-1 text-lg font-semibold tracking-tight text-slate-900 tabular-nums">Rp {{ number_format($summary['non_cash_sales'], 0, ',', '.') }}</p>
            <p class="mt-1 text-[11px] font-medium text-slate-400">QRIS / transfer / kartu (tidak di laci)</p>
        </div>
        <div class="card p-3">
            <p class="text-[11px] font-medium text-slate-500">Status tanggal ini</p>
            @if ($closing)
                <p class="mt-1 text-lg font-semibold tracking-tight text-emerald-700">Sudah ditutup</p>
                <p class="mt-1 text-[11px] font-medium text-slate-400">oleh {{ $closing->user->name ?? '—' }} &middot; {{ $closing->created_at->format('d/m/Y H:i') }}</p>
            @else
                <p class="mt-1 text-lg font-semibold tracking-tight text-amber-600">Belum ditutup</p>
                <p class="mt-1 text-[11px] font-medium text-slate-400">{{ $date->translatedFormat('l, d F Y') }}</p>
            @endif
        </div>
    </div>

    {{-- Form tutup kasir / detail closing --}}
    @if ($closing)
        <div class="card mt-2.5">
            <div class="card-head">
                <h2 class="card-title flex items-center gap-1.5"><x-icon name="check-badge" class="h-4 w-4 shrink-0 text-slate-400" /> Hasil Tutup Kasir &middot; {{ $closing->date->format('d/m/Y') }}</h2>
                @if ($closing->difference === 0)
                    <span class="badge badge-emerald">Sesuai</span>
                @elseif ($closing->difference > 0)
                    <span class="badge badge-amber">Lebih Rp {{ number_format($closing->difference, 0, ',', '.') }}</span>
                @else
                    <span class="badge badge-rose">Kurang Rp {{ number_format(abs($closing->difference), 0, ',', '.') }}</span>
                @endif
            </div>
            <div class="grid gap-3 p-3.5 text-xs sm:grid-cols-2 lg:grid-cols-3">
                <dl class="space-y-1.5">
                    <div class="flex justify-between"><dt class="text-slate-500">Kas awal</dt><dd class="font-medium text-slate-800 tabular-nums">Rp {{ number_format($closing->opening_cash, 0, ',', '.') }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Penjualan tunai</dt><dd class="font-medium text-slate-800 tabular-nums">Rp {{ number_format($closing->cash_sales, 0, ',', '.') }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Retur tunai</dt><dd class="font-medium text-amber-700 tabular-nums">- Rp {{ number_format($closing->cash_refunds, 0, ',', '.') }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Beban tunai</dt><dd class="font-medium text-rose-600 tabular-nums">- Rp {{ number_format($closing->cash_expenses, 0, ',', '.') }}</dd></div>
                </dl>
                <dl class="space-y-1.5">
                    <div class="flex justify-between"><dt class="text-slate-500">Kas seharusnya</dt><dd class="font-semibold text-slate-900 tabular-nums">Rp {{ number_format($closing->expected_cash, 0, ',', '.') }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Kas dihitung</dt><dd class="font-semibold text-slate-900 tabular-nums">Rp {{ number_format($closing->counted_cash, 0, ',', '.') }}</dd></div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Selisih</dt>
                        <dd class="font-semibold tabular-nums {{ $closing->difference === 0 ? 'text-emerald-700' : ($closing->difference > 0 ? 'text-amber-700' : 'text-rose-700') }}">
                            {{ $closing->difference > 0 ? '+' : '' }}Rp {{ number_format($closing->difference, 0, ',', '.') }}
                        </dd>
                    </div>
                </dl>
                <div>
                    <p class="text-slate-500">Catatan</p>
                    <p class="mt-1 font-medium text-slate-800">{{ $closing->note ?: '—' }}</p>
                </div>
            </div>
        </div>
    @else
        <div class="mt-2.5 grid items-start gap-2.5 lg:grid-cols-[minmax(0,1fr)_380px]">
            <div class="card p-3.5">
                <h2 class="card-title flex items-center gap-1.5"><x-icon name="calendar-days" class="h-4 w-4 shrink-0 text-slate-400" /> Ringkasan Tanggal {{ $date->translatedFormat('d F Y') }}</h2>
                <p class="mt-1 text-xs text-slate-500">
                    Kas seharusnya = kas awal + penjualan tunai - retur tunai - beban tunai - pembayaran supplier tunai.
                    Transaksi dan beban non-tunai tidak dihitung karena uangnya tidak masuk/keluar dari laci kas.
                </p>
                <div class="mt-3 rounded-lg border border-slate-200 bg-slate-50/70 p-3 text-xs">
                    <div class="flex justify-between py-0.5"><span class="text-slate-500">Penjualan tunai</span><span class="font-medium text-slate-800 tabular-nums">Rp {{ number_format($summary['cash_sales'], 0, ',', '.') }}</span></div>
                    <div class="flex justify-between py-0.5"><span class="text-slate-500">Retur tunai</span><span class="font-medium text-amber-700 tabular-nums">- Rp {{ number_format($summary['cash_refunds'], 0, ',', '.') }}</span></div>
                    <div class="flex justify-between py-0.5"><span class="text-slate-500">Beban tunai</span><span class="font-medium text-rose-600 tabular-nums">- Rp {{ number_format($summary['cash_expenses'], 0, ',', '.') }}</span></div>
                    <div class="mt-1 flex justify-between border-t border-dashed border-slate-200 pt-1.5"><span class="font-semibold text-slate-700">Bersih tunai</span><span class="font-semibold text-slate-900 tabular-nums">Rp {{ number_format($summary['cash_sales'] - $summary['cash_refunds'] - $summary['cash_expenses'], 0, ',', '.') }}</span></div>
                </div>
            </div>

            <div class="card p-3.5">
                <h2 class="card-title flex items-center gap-1.5"><x-icon name="lock-closed" class="h-4 w-4 shrink-0 text-slate-400" /> Tutup Kasir</h2>
                <form method="POST" action="{{ route('cash-closings.store') }}" class="mt-3 space-y-3"
                      x-data="{ opening: {{ (int) old('opening_cash', 0) }}, counted: {{ (int) old('counted_cash', 0) }}, sales: {{ $summary['cash_sales'] }}, refunds: {{ $summary['cash_refunds'] }}, expenses: {{ $summary['cash_expenses'] }}, get expected() { return Number(this.opening || 0) + this.sales - this.refunds - this.expenses }, get diff() { return Number(this.counted || 0) - this.expected } }">
                    @csrf
                    <input type="hidden" name="date" value="{{ $date->format('Y-m-d') }}" />

                    <div>
                        <label for="opening_cash" class="label">Kas awal di laci (Rp) <span class="text-rose-500">*</span></label>
                        <input id="opening_cash" type="number" name="opening_cash" min="0" step="1" required x-model.number="opening"
                               class="input tabular-nums" />
                        @error('opening_cash')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="counted_cash" class="label">Kas dihitung fisik (Rp) <span class="text-rose-500">*</span></label>
                        <input id="counted_cash" type="number" name="counted_cash" min="0" step="1" required x-model.number="counted"
                               class="input tabular-nums" />
                        @error('counted_cash')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div class="rounded-lg border border-slate-200 bg-slate-50/70 p-2.5 text-xs">
                        <div class="flex justify-between py-0.5"><span class="text-slate-500">Kas seharusnya</span><span class="font-semibold text-slate-900 tabular-nums" x-text="'Rp ' + Number(expected || 0).toLocaleString('id-ID')"></span></div>
                        <div class="flex justify-between py-0.5">
                            <span class="text-slate-500">Selisih</span>
                            <span class="font-semibold tabular-nums" :class="diff === 0 ? 'text-emerald-700' : (diff > 0 ? 'text-amber-700' : 'text-rose-700')"
                                  x-text="(diff > 0 ? '+' : '') + 'Rp ' + Number(diff || 0).toLocaleString('id-ID')"></span>
                        </div>
                    </div>

                    <div>
                        <label for="note" class="label">Catatan</label>
                        <input id="note" type="text" name="note" maxlength="255" value="{{ old('note') }}"
                               placeholder="mis. selisih karena kembalian" class="input" />
                        @error('note')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    @error('date')<p class="text-[11px] font-medium text-rose-600">{{ $message }}</p>@enderror

                    <button type="submit" class="btn btn-primary w-full"><x-icon name="check" /> Simpan Tutup Kasir</button>
                </form>
            </div>
        </div>
    @endif

    {{-- Riwayat tutup kasir --}}
    <div class="card mt-2.5 overflow-hidden">
        <div class="card-head">
            <h2 class="card-title flex items-center gap-1.5"><x-icon name="clock" class="h-4 w-4 shrink-0 text-slate-400" /> Riwayat Tutup Kasir</h2>
            <span class="badge badge-slate">{{ $history->total() }} hari</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="border-b border-slate-100 bg-slate-50/50">
                    <tr>
                        <th class="th">Tanggal</th>
                        <th class="th">Petugas</th>
                        <th class="th text-right">Kas awal</th>
                        <th class="th text-right">Tunai</th>
                        <th class="th text-right">Retur</th>
                        <th class="th text-right">Beban</th>
                        <th class="th text-right">Seharusnya</th>
                        <th class="th text-right">Dihitung</th>
                        <th class="th text-right">Selisih</th>
                        <th class="th">Catatan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-600">
                    @forelse ($history as $item)
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="td whitespace-nowrap font-medium text-slate-800 tabular-nums">
                                <a href="{{ route('cash-closings.index', ['date' => $item->date->format('Y-m-d')]) }}" class="hover:text-cyan-700">{{ $item->date->format('d/m/Y') }}</a>
                            </td>
                            <td class="td">{{ $item->user->name ?? '—' }}</td>
                            <td class="td text-right tabular-nums">Rp {{ number_format($item->opening_cash, 0, ',', '.') }}</td>
                            <td class="td text-right tabular-nums">Rp {{ number_format($item->cash_sales, 0, ',', '.') }}</td>
                            <td class="td text-right tabular-nums text-amber-700">- Rp {{ number_format($item->cash_refunds, 0, ',', '.') }}</td>
                            <td class="td text-right tabular-nums text-rose-600">- Rp {{ number_format($item->cash_expenses, 0, ',', '.') }}</td>
                            <td class="td text-right font-medium text-slate-800 tabular-nums">Rp {{ number_format($item->expected_cash, 0, ',', '.') }}</td>
                            <td class="td text-right font-medium text-slate-800 tabular-nums">Rp {{ number_format($item->counted_cash, 0, ',', '.') }}</td>
                            <td class="td text-right">
                                @if ($item->difference === 0)
                                    <span class="badge badge-emerald">Sesuai</span>
                                @elseif ($item->difference > 0)
                                    <span class="badge badge-amber">+Rp {{ number_format($item->difference, 0, ',', '.') }}</span>
                                @else
                                    <span class="badge badge-rose">-Rp {{ number_format(abs($item->difference), 0, ',', '.') }}</span>
                                @endif
                            </td>
                            <td class="td max-w-[200px] truncate text-slate-500" title="{{ $item->note }}">{{ $item->note ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-4 py-10 text-center text-xs text-slate-400">
                                <x-icon name="lock-closed" class="mx-auto mb-2 block h-6 w-6 text-slate-300" />
                                Belum ada riwayat tutup kasir.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($history->hasPages())
        <div class="mt-3">{{ $history->links('components.pagination') }}</div>
    @endif
</x-app-layout>
