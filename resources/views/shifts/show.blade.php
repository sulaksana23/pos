@php
    $lines = $totals === null ? [] : [
        'Uang awal' => $shift->opening_cash,
        'Penjualan tunai' => $totals['cash_sales'],
        'Kasbon dibayar tunai' => $totals['cash_debt_payments'],
        'Uang masuk laci' => $totals['cash_in'],
        'Retur tunai' => -$totals['cash_refunds'],
        'Beban dan supplier tunai' => -$totals['cash_expenses'],
        'Uang keluar laci' => -$totals['cash_out'],
    ];
@endphp

<x-app-layout title="Shift Kasir">
    <div class="flex items-center gap-2">
        <a href="{{ route('shifts.index') }}" aria-label="Kembali ke daftar shift" class="flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition hover:text-cyan-600">
            <x-icon name="arrow-left" class="h-4 w-4" />
        </a>
        <div>
            <h2 class="text-[15px] font-semibold tracking-tight text-slate-900">Shift {{ $shift->user->name }}</h2>
            <p class="text-[11px] text-slate-500 tabular-nums">@waktu($shift->opened_at) sampai {{ \App\Support\StoreClock::format($shift->closed_at) ?? 'sekarang' }}</p>
        </div>
    </div>

    @error('shift')<p class="mt-2 text-xs text-rose-600">{{ $message }}</p>@enderror

    <div class="mt-3 grid items-start gap-3 lg:grid-cols-[minmax(0,1fr)_340px]">
        <div class="space-y-3">
            @if ($totals !== null)
            <div class="card p-3.5">
                <h3 class="card-title">Isi laci</h3>
                <dl class="mt-2 space-y-1.5 text-xs">
                    @foreach ($lines as $label => $amount)
                        <div class="flex justify-between">
                            <dt class="text-slate-500">{{ $label }}</dt>
                            <dd class="font-medium text-slate-800 tabular-nums">{{ $amount < 0 ? '- ' : '' }}@rupiah(abs($amount))</dd>
                        </div>
                    @endforeach
                    <div class="flex justify-between border-t border-slate-200 pt-2 text-[13px]">
                        <dt class="font-semibold text-slate-800">Seharusnya ada</dt>
                        <dd class="font-semibold text-slate-900 tabular-nums">@rupiah($totals['expected_cash'])</dd>
                    </div>
                </dl>
            </div>
            @else
                <p class="card p-3.5 text-xs text-slate-600">Hitung uang di laci lalu isi jumlahnya. Rincian penjualan dan selisihnya tampil setelah shift ditutup.</p>
            @endif

            <div class="card p-3.5">
                <h3 class="card-title">Uang masuk dan keluar</h3>
                <ul class="mt-2 divide-y divide-slate-100 text-xs">
                    @forelse ($shift->movements as $movement)
                        <li class="flex justify-between gap-3 py-2">
                            <span class="min-w-0">
                                <span class="block truncate font-medium text-slate-700">{{ $movement->note }}</span>
                                <span class="text-[11px] text-slate-400 tabular-nums">@waktu($movement->created_at, 'd/m H:i')</span>
                            </span>
                            <span class="whitespace-nowrap font-semibold tabular-nums {{ $movement->direction === 'in' ? 'text-emerald-700' : 'text-rose-700' }}">{{ $movement->direction === 'in' ? '+' : '-' }} @rupiah($movement->amount)</span>
                        </li>
                    @empty
                        <li class="py-3 text-slate-400">Belum ada catatan.</li>
                    @endforelse
                </ul>
                @unless ($shift->closed_at)
                    <form method="POST" action="{{ route('shifts.movements.store', $shift) }}" class="mt-2 border-t border-slate-100 pt-3">
                        @csrf
                        <div class="grid gap-2 sm:grid-cols-[110px_130px_1fr_auto]">
                            <select name="direction" aria-label="Jenis" class="input">
                                @foreach (\App\Models\CashierShiftMovement::DIRECTIONS as $value => $label)
                                    <option value="{{ $value }}" @selected(old('direction') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <input type="text" inputmode="numeric" x-number name="amount" required aria-label="Jumlah uang" placeholder="Jumlah (Rp)" value="{{ old('amount') }}" class="input tabular-nums" />
                            <input type="text" name="note" maxlength="255" required aria-label="Keterangan" placeholder="Untuk apa? mis. setor ke pemilik" value="{{ $errors->has('amount') ? old('note') : '' }}" class="input" />
                            <button type="submit" class="btn btn-ghost">Catat</button>
                        </div>
                        @error('amount')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                        <p class="mt-2 text-[11px] text-slate-500">Catat juga retur atau beban yang diinput admin tetapi uangnya diambil dari laci ini.</p>
                    </form>
                @endunless
            </div>
        </div>

        @if ($shift->closed_at)
            <div class="card p-3.5">
                <h3 class="card-title">Hasil hitung</h3>
                <p class="mt-2 text-lg font-semibold text-slate-900 tabular-nums">@rupiah($shift->counted_cash)</p>
                <div class="mt-1.5"><x-shift-difference :difference="$shift->difference" /></div>
                @if ($shift->note)
                    <p class="mt-3 text-xs text-slate-600">{{ $shift->note }}</p>
                @endif
            </div>
        @else
            <form method="POST" action="{{ route('shifts.close', $shift) }}" onsubmit="return confirm('Tutup shift ini? Angkanya tidak bisa diubah lagi.')"
                  class="card space-y-3 p-3.5" x-data="{ counted: @js((string) old('counted_cash', '')), expected: @js($totals['expected_cash'] ?? null), get diff() { return Number(this.counted) - this.expected } }">
                @csrf
                <h3 class="card-title">Tutup shift</h3>
                <div>
                    <label for="counted_cash" class="label">Uang yang dihitung di laci (Rp)</label>
                    <input id="counted_cash" type="text" inputmode="numeric" x-number name="counted_cash" required x-model="counted" class="input tabular-nums" />
                    @error('counted_cash')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
                </div>
                <p x-show="counted !== '' && expected !== null" x-cloak class="text-xs font-semibold tabular-nums"
                   :class="diff === 0 ? 'text-emerald-700' : (diff > 0 ? 'text-amber-700' : 'text-rose-700')"
                   x-text="diff === 0 ? 'Sesuai' : (diff > 0 ? 'Lebih' : 'Kurang') + ' Rp ' + Math.abs(diff).toLocaleString('id-ID')"></p>
                <div>
                    <label for="shift_note" class="label">Catatan</label>
                    <input id="shift_note" type="text" name="note" maxlength="255" class="input" />
                </div>
                <button type="submit" class="btn btn-primary w-full">Tutup shift</button>
            </form>
        @endif
    </div>
</x-app-layout>
