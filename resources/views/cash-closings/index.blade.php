<x-app-layout title="Tutup Kasir">
    <div class="flex flex-wrap items-end justify-between gap-2.5">
        <div>
            <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden"><span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600"><x-icon name="lock-closed" class="h-4 w-4" /></span> Tutup Kasir</h2>
            <p class="mt-0.5 text-xs text-slate-500">Cocokkan uang tunai di laci dengan penjualan tunai, retur, dan beban tunai pada tanggal terpilih.</p>
        </div>

        <form method="GET" action="{{ route('cash-closings.index') }}" class="flex items-end gap-2">
            <div>
                <label for="date" class="label">Tanggal</label>
                <input id="date" type="date" name="date" value="{{ $date->format('Y-m-d') }}" max="{{ \App\Support\StoreClock::today()->format('Y-m-d') }}" class="input tabular-nums" />
            </div>
            <button type="submit" class="btn btn-ghost"><x-icon name="eye" /> Tampilkan</button>
        </form>
    </div>

    {{-- Ringkasan tanggal terpilih --}}
    <div class="mt-3 grid grid-cols-2 gap-2.5 xl:grid-cols-5">
        <div class="card p-3">
            <p class="text-[11px] font-medium text-slate-500">Penjualan tunai</p>
            <p class="mt-1 text-lg font-semibold tracking-tight text-slate-900 tabular-nums">@rupiah($summary['cash_sales'])</p>
            <p class="mt-1 text-[11px] font-medium text-slate-400">{{ $summary['transaction_count'] }} transaksi selesai</p>
        </div>
        <div class="card p-3">
            <p class="text-[11px] font-medium text-slate-500">Beban &amp; bayar supplier tunai</p>
            <p class="mt-1 text-lg font-semibold tracking-tight text-rose-600 tabular-nums">- @rupiah($summary['cash_expenses'])</p>
            <p class="mt-1 text-[11px] font-medium text-slate-400">Beban operasional dibayar tunai</p>
        </div>
        <div class="card p-3">
            <p class="text-[11px] font-medium text-slate-500">Retur tunai</p>
            <p class="mt-1 text-lg font-semibold tracking-tight text-amber-700 tabular-nums">- @rupiah($summary['cash_refunds'])</p>
            <p class="mt-1 text-[11px] font-medium text-slate-400">Kas keluar untuk refund tunai</p>
        </div>
        <div class="card p-3">
            <p class="text-[11px] font-medium text-slate-500">Penjualan non-tunai</p>
            <p class="mt-1 text-lg font-semibold tracking-tight text-slate-900 tabular-nums">@rupiah($summary['non_cash_sales'])</p>
            <p class="mt-1 text-[11px] font-medium text-slate-400">QRIS / transfer / kartu. Kasbon baru: @rupiah($summary['credit_sales'])</p>
        </div>
        <div class="card p-3">
            <p class="text-[11px] font-medium text-slate-500">Status tanggal ini</p>
            @if ($closing)
                <p class="mt-1 text-lg font-semibold tracking-tight text-emerald-700">Sudah ditutup</p>
                <p class="mt-1 text-[11px] font-medium text-slate-400">oleh {{ $closing->user->name ?? '—' }} &middot; @waktu($closing->created_at, 'd/m/Y H:i')</p>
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
                    <span class="badge badge-amber">Lebih @rupiah($closing->difference)</span>
                @else
                    <span class="badge badge-rose">Kurang @rupiah(abs($closing->difference))</span>
                @endif
            </div>
            <div class="grid gap-3 p-3.5 text-xs sm:grid-cols-2 lg:grid-cols-3">
                <dl class="space-y-1.5">
                    <div class="flex justify-between"><dt class="text-slate-500">Kas awal</dt><dd class="font-medium text-slate-800 tabular-nums">@rupiah($closing->opening_cash)</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Penjualan tunai</dt><dd class="font-medium text-slate-800 tabular-nums">@rupiah($closing->cash_sales)</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Kasbon dibayar tunai</dt><dd class="font-medium text-slate-800 tabular-nums">@rupiah($closing->cash_debt_payments)</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Retur tunai</dt><dd class="font-medium text-amber-700 tabular-nums">- @rupiah($closing->cash_refunds)</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Beban tunai</dt><dd class="font-medium text-rose-600 tabular-nums">- @rupiah($closing->cash_expenses)</dd></div>
                </dl>
                <dl class="space-y-1.5">
                    <div class="flex justify-between"><dt class="text-slate-500">Kas seharusnya</dt><dd class="font-semibold text-slate-900 tabular-nums">@rupiah($closing->expected_cash)</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Kas dihitung</dt><dd class="font-semibold text-slate-900 tabular-nums">@rupiah($closing->counted_cash)</dd></div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Selisih</dt>
                        <dd class="font-semibold tabular-nums {{ $closing->difference === 0 ? 'text-emerald-700' : ($closing->difference > 0 ? 'text-amber-700' : 'text-rose-700') }}">
                            {{ $closing->difference > 0 ? '+' : '' }}@rupiah($closing->difference)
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
                    Kas seharusnya = kas awal + penjualan tunai + kasbon dibayar tunai - retur tunai - beban tunai - pembayaran supplier tunai.
                    Transaksi dan beban non-tunai tidak dihitung karena uangnya tidak masuk/keluar dari laci kas.
                </p>
                <div class="mt-3 rounded-lg border border-slate-200 bg-slate-50/70 p-3 text-xs">
                    <div class="flex justify-between py-0.5"><span class="text-slate-500">Penjualan tunai</span><span class="font-medium text-slate-800 tabular-nums">@rupiah($summary['cash_sales'])</span></div>
                    <div class="flex justify-between py-0.5"><span class="text-slate-500">Kasbon dibayar tunai</span><span class="font-medium text-slate-800 tabular-nums">@rupiah($summary['cash_debt_payments'])</span></div>
                    <div class="flex justify-between py-0.5"><span class="text-slate-500">Retur tunai</span><span class="font-medium text-amber-700 tabular-nums">- @rupiah($summary['cash_refunds'])</span></div>
                    <div class="flex justify-between py-0.5"><span class="text-slate-500">Beban tunai</span><span class="font-medium text-rose-600 tabular-nums">- @rupiah($summary['cash_expenses'])</span></div>
                    <div class="mt-1 flex justify-between border-t border-dashed border-slate-200 pt-1.5"><span class="font-semibold text-slate-700">Bersih tunai</span><span class="font-semibold text-slate-900 tabular-nums">@rupiah($summary['cash_sales'] + $summary['cash_debt_payments'] - $summary['cash_refunds'] - $summary['cash_expenses'])</span></div>
                </div>
            </div>

            <div class="card p-3.5">
                <h2 class="card-title flex items-center gap-1.5"><x-icon name="lock-closed" class="h-4 w-4 shrink-0 text-slate-400" /> Tutup Kasir</h2>
                <form method="POST" action="{{ route('cash-closings.store') }}" class="mt-3 space-y-3"
                      x-data="{ opening: {{ (int) old('opening_cash', 0) }}, counted: {{ (int) old('counted_cash', 0) }}, sales: {{ $summary['cash_sales'] + $summary['cash_debt_payments'] }}, refunds: {{ $summary['cash_refunds'] }}, expenses: {{ $summary['cash_expenses'] }}, get expected() { return Number(this.opening || 0) + this.sales - this.refunds - this.expenses }, get diff() { return Number(this.counted || 0) - this.expected } }">
                    @csrf
                    <input type="hidden" name="date" value="{{ $date->format('Y-m-d') }}" />

                    <div>
                        <label for="opening_cash" class="label">Kas awal di laci (Rp) <span class="text-rose-500">*</span></label>
                        <input id="opening_cash" type="text" inputmode="numeric" x-number name="opening_cash" required x-model.number="opening"
                               class="input tabular-nums" />
                        @error('opening_cash')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="counted_cash" class="label">Kas dihitung fisik (Rp) <span class="text-rose-500">*</span></label>
                        <input id="counted_cash" type="text" inputmode="numeric" x-number name="counted_cash" required x-model.number="counted"
                               class="input tabular-nums" />
                        @error('counted_cash')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div class="rounded-lg border border-slate-200 bg-slate-50/70 p-2.5 text-xs">
                        <div class="flex justify-between py-0.5"><span class="text-slate-500">Kas seharusnya</span><span class="font-semibold text-slate-900 tabular-nums" x-text="(expected < 0 ? '- ' : '') + 'Rp ' + Math.abs(expected || 0).toLocaleString('id-ID')"></span></div>
                        <div class="flex justify-between py-0.5">
                            <span class="text-slate-500">Selisih</span>
                            <span class="font-semibold tabular-nums" :class="diff === 0 ? 'text-emerald-700' : (diff > 0 ? 'text-amber-700' : 'text-rose-700')"
                                  x-text="(diff > 0 ? '+' : (diff < 0 ? '- ' : '')) + 'Rp ' + Math.abs(diff || 0).toLocaleString('id-ID')"></span>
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
            <table class="stack-table w-full text-left text-xs">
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
                            <td class="stack-title td whitespace-nowrap font-medium text-slate-800 tabular-nums">
                                <a href="{{ route('cash-closings.index', ['date' => $item->date->format('Y-m-d')]) }}" class="hover:text-cyan-700">{{ $item->date->format('d/m/Y') }}</a>
                            </td>
                            <td data-label="Petugas" class="td">{{ $item->user->name ?? '—' }}</td>
                            <td data-label="Kas awal" class="td text-right tabular-nums">@rupiah($item->opening_cash)</td>
                            <td data-label="Tunai" class="td text-right tabular-nums">@rupiah($item->cash_sales)</td>
                            <td data-label="Retur" class="td text-right tabular-nums text-amber-700">- @rupiah($item->cash_refunds)</td>
                            <td data-label="Beban" class="td text-right tabular-nums text-rose-600">- @rupiah($item->cash_expenses)</td>
                            <td data-label="Seharusnya" class="td text-right font-medium text-slate-800 tabular-nums">@rupiah($item->expected_cash)</td>
                            <td data-label="Dihitung" class="td text-right font-medium text-slate-800 tabular-nums">@rupiah($item->counted_cash)</td>
                            <td data-label="Selisih" class="td text-right">
                                @if ($item->difference === 0)
                                    <span class="badge badge-emerald">Sesuai</span>
                                @elseif ($item->difference > 0)
                                    <span class="badge badge-amber">+@rupiah($item->difference)</span>
                                @else
                                    <span class="badge badge-rose">- @rupiah(abs($item->difference))</span>
                                @endif
                            </td>
                            <td data-label="Catatan" class="td max-w-[200px] truncate text-slate-500" title="{{ $item->note }}">{{ $item->note ?: '—' }}</td>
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
