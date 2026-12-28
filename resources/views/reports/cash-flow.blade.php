<x-app-layout title="Arus Kas">
    @php
        $presets = [
            ['label' => 'Hari ini', 'from' => \App\Support\StoreClock::today()->format('Y-m-d'), 'to' => \App\Support\StoreClock::today()->format('Y-m-d')],
            ['label' => '7 hari', 'from' => \App\Support\StoreClock::today()->subDays(6)->format('Y-m-d'), 'to' => \App\Support\StoreClock::today()->format('Y-m-d')],
            ['label' => '30 hari', 'from' => \App\Support\StoreClock::today()->subDays(29)->format('Y-m-d'), 'to' => \App\Support\StoreClock::today()->format('Y-m-d')],
            ['label' => 'Bulan ini', 'from' => \App\Support\StoreClock::today()->startOfMonth()->format('Y-m-d'), 'to' => \App\Support\StoreClock::today()->format('Y-m-d')],
        ];
        $totalRefund = $summary['cash_refund'] + $summary['non_cash_refund'];
        $maxMethod = max(1, (int) ($byMethod->max('total') ?? 0));
        $rupiah = fn (int $value): string => ($value < 0 ? '- Rp ' : 'Rp ').number_format(abs($value), 0, ',', '.');
    @endphp

    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div>
            <p class="page-eyebrow">Laporan</p>
            <h2 class="mt-0.5 text-[17px] font-semibold tracking-tight text-slate-900">Arus Kas</h2>
            <p class="mt-0.5 text-xs text-slate-500">
                Periode {{ $from->translatedFormat('d M Y') }} &ndash; {{ $to->translatedFormat('d M Y') }}
                &middot; @angka($summary['sales_count']) transaksi selesai.
            </p>
        </div>

        <a href="{{ route('reports.index', ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}" class="btn btn-ghost">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-3.5 w-3.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" />
            </svg>
            Laporan Penjualan
        </a>
    </div>

    <form method="GET" action="{{ route('reports.cash-flow') }}" class="card mt-3 p-3">
        <div class="flex flex-wrap items-end gap-2">
            <div>
                <label for="from" class="label">Dari tanggal</label>
                <input id="from" type="date" name="from" value="{{ $from->format('Y-m-d') }}" class="input tabular-nums" />
            </div>
            <div>
                <label for="to" class="label">Sampai tanggal</label>
                <input id="to" type="date" name="to" value="{{ $to->format('Y-m-d') }}" class="input tabular-nums" />
            </div>
            <button type="submit" class="btn btn-primary"><x-icon name="filter" /> Terapkan</button>

            <div class="ml-auto flex flex-wrap items-center gap-1.5">
                @foreach ($presets as $preset)
                    @php($active = $from->format('Y-m-d') === $preset['from'] && $to->format('Y-m-d') === $preset['to'])
                    <a href="{{ route('reports.cash-flow', ['from' => $preset['from'], 'to' => $preset['to']]) }}"
                       class="rounded-full border px-2.5 py-1 text-[11px] font-medium transition {{ $active ? 'border-cyan-500 bg-cyan-50 text-cyan-700' : 'border-slate-200 bg-white text-slate-500 hover:border-slate-300 hover:text-slate-700' }}">
                        {{ $preset['label'] }}
                    </a>
                @endforeach
            </div>
        </div>
    </form>

    @if ($summary['credit_sales'] > 0 || $summary['debt_paid'] > 0)
        <p class="mt-2.5 text-xs text-slate-500">
            Kasbon baru @rupiah($summary['credit_sales']) belum dihitung sebagai kas masuk.
            Kasbon yang dibayar @rupiah($summary['debt_paid']) sudah termasuk.
        </p>
    @endif

    <div class="mt-2.5 grid grid-cols-2 gap-2.5 xl:grid-cols-6">
        <div class="card p-3.5">
            <p class="text-[11px] font-medium text-slate-500">Kas masuk tunai</p>
            <p class="mt-1 text-lg font-semibold tracking-tight text-slate-900 tabular-nums">@rupiah($summary['cash_in'])</p>
            <p class="mt-1 text-[11px] font-medium text-slate-400">Tunai diterima &minus; kembalian</p>
        </div>
        <div class="card p-3.5">
            <p class="text-[11px] font-medium text-slate-500">Kas masuk non-tunai</p>
            <p class="mt-1 text-lg font-semibold tracking-tight text-slate-900 tabular-nums">@rupiah($summary['non_cash_in'])</p>
            <p class="mt-1 text-[11px] font-medium text-slate-400">QRIS / transfer / kartu</p>
        </div>
        <div class="card p-3.5">
            <p class="text-[11px] font-medium text-slate-500">Refund / retur</p>
            <p class="mt-1 text-lg font-semibold tracking-tight tabular-nums {{ $totalRefund > 0 ? 'text-amber-700' : 'text-slate-900' }}">
                {{ $totalRefund > 0 ? '- ' : '' }}{{ $rupiah($totalRefund) }}
            </p>
            <p class="mt-1 text-[11px] font-medium text-slate-400">
                Tunai @rupiah($summary['cash_refund']) &middot; non-tunai @rupiah($summary['non_cash_refund'])
            </p>
        </div>
        <div class="card p-3.5">
            <p class="text-[11px] font-medium text-slate-500">Beban operasional</p>
            <p class="mt-1 text-lg font-semibold tracking-tight tabular-nums {{ $summary['expenses'] > 0 ? 'text-rose-600' : 'text-slate-400' }}">
                {{ $summary['expenses'] > 0 ? '- ' : '' }}{{ $rupiah($summary['expenses']) }}
            </p>
            <p class="mt-1 text-[11px] font-medium text-slate-400">
                Tunai @rupiah($summary['cash_expenses']) &middot; non-tunai @rupiah($summary['non_cash_expenses'])
            </p>
        </div>
        <div class="card p-3.5">
            <p class="text-[11px] font-medium text-slate-500">Bayar supplier</p>
            <p class="mt-1 text-lg font-semibold tracking-tight tabular-nums {{ $summary['supplier_paid'] > 0 ? 'text-rose-600' : 'text-slate-400' }}">{{ $rupiah(-$summary['supplier_paid']) }}</p>
            <p class="mt-1 text-[11px] font-medium text-slate-400">Tunai {{ $rupiah($summary['cash_supplier_paid']) }}, sudah dikurangi uang kembali</p>
        </div>
        <div class="card p-3.5">
            <p class="text-[11px] font-medium text-slate-500">Arus kas bersih</p>
            <p class="mt-1 text-lg font-semibold tracking-tight tabular-nums {{ $summary['net_after_expenses'] >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">
                {{ $rupiah($summary['net_after_expenses']) }}
            </p>
            <p class="mt-1 text-[11px] font-medium text-slate-400">Penerimaan &minus; refund &minus; beban &minus; supplier</p>
        </div>
    </div>

    <div class="mt-2.5 grid items-start gap-2.5 lg:grid-cols-3">
        <div class="card overflow-hidden lg:col-span-2">
            <div class="card-head">
                <h2 class="card-title flex items-center gap-1.5"><x-icon name="calendar-days" class="h-4 w-4 shrink-0 text-slate-400" /> Arus kas harian</h2>
                @if (count($daily) > 31)
                    <span class="badge badge-slate">31 hari terakhir dari periode</span>
                @endif
            </div>
            <div class="overflow-x-auto">
                @php($dailyRows = count($daily) > 31 ? array_slice($daily, -31) : $daily)
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-100 bg-slate-50/50">
                        <tr>
                            <th class="th">Tanggal</th>
                            <th class="th text-right">Tunai masuk</th>
                            <th class="th text-right">Non-tunai masuk</th>
                            <th class="th text-right">Refund</th>
                            <th class="th text-right">Beban</th>
                            <th class="th text-right">Supplier</th>
                            <th class="th text-right">Bersih</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-600">
                        @foreach (array_reverse($dailyRows) as $day)
                            <tr class="{{ $day['net_after_expenses'] === 0 && $day['cash_in'] === 0 && $day['non_cash_in'] === 0 && $day['cash_refund'] === 0 && $day['non_cash_refund'] === 0 && $day['expenses'] === 0 && $day['supplier_paid'] === 0 ? 'text-slate-400' : '' }}">
                                <td class="td whitespace-nowrap tabular-nums">{{ $day['date']->translatedFormat('D, d M Y') }}</td>
                                <td class="td text-right tabular-nums">{{ $rupiah($day['cash_in']) }}</td>
                                <td class="td text-right tabular-nums">{{ $rupiah($day['non_cash_in']) }}</td>
                                @php($dayRefund = $day['cash_refund'] + $day['non_cash_refund'])
                                <td class="td text-right tabular-nums {{ $dayRefund > 0 ? 'text-amber-700' : '' }}">{{ $dayRefund > 0 ? '- ' : '' }}{{ $rupiah($dayRefund) }}</td>
                                <td class="td text-right tabular-nums {{ $day['expenses'] > 0 ? 'text-rose-600' : '' }}">{{ $day['expenses'] > 0 ? '- ' : '' }}{{ $rupiah($day['expenses']) }}</td>
                                <td class="td text-right tabular-nums {{ $day['supplier_paid'] > 0 ? 'text-rose-600' : '' }}">{{ $rupiah(-$day['supplier_paid']) }}</td>
                                <td class="td text-right font-semibold tabular-nums {{ $day['net_after_expenses'] < 0 ? 'text-rose-700' : ($day['net_after_expenses'] > 0 ? 'text-slate-800' : '') }}">{{ $rupiah($day['net_after_expenses']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="flex flex-col gap-2.5">
            <div class="card">
                <div class="card-head">
                    <h2 class="card-title flex items-center gap-1.5"><x-icon name="wallet" class="h-4 w-4 shrink-0 text-slate-400" /> Penerimaan per metode</h2>
                </div>
                <div class="p-3.5">
                    @forelse ($byMethod as $row)
                        @php($label = \App\Models\Transaction::PAYMENT_METHODS[$row->method] ?? ucfirst((string) $row->method))
                        <div class="mb-3 last:mb-0">
                            <div class="flex items-center justify-between gap-2 text-xs">
                                <span class="font-medium text-slate-800">{{ $label }}</span>
                                <span class="font-semibold text-slate-800 tabular-nums">@rupiah($row->total)</span>
                            </div>
                            <div class="mt-1.5 flex items-center gap-2">
                                <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-100">
                                    <div class="h-1.5 rounded-full bg-cyan-500" style="width: {{ max(4, round($row->total / $maxMethod * 100)) }}%"></div>
                                </div>
                                <span class="shrink-0 text-[10px] font-medium text-slate-400 tabular-nums">@angka($row->total)</span>
                            </div>
                        </div>
                    @empty
                        <p class="py-6 text-center text-xs text-slate-400"><x-icon name="inbox" class="mx-auto mb-1.5 block h-5 w-5 text-slate-300" />Belum ada penerimaan pada periode ini.</p>
                    @endforelse
                </div>
            </div>

            @if ($byCategory->isNotEmpty())
                <div class="card">
                    <div class="card-head">
                        <h2 class="card-title flex items-center gap-1.5"><x-icon name="tag" class="h-4 w-4 shrink-0 text-slate-400" /> Beban per kategori</h2>
                        <a href="{{ route('expenses.index', ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}" class="text-[11px] font-semibold text-cyan-600 hover:text-cyan-700">Kelola &rarr;</a>
                    </div>
                    <div class="p-3.5">
                        @foreach ($byCategory as $row)
                            @php($maxCategory = max(1, (int) ($byCategory->max('total') ?? 0)))
                            <div class="mb-3 last:mb-0">
                                <div class="flex items-center justify-between gap-2 text-xs">
                                    <span class="font-medium text-slate-800">{{ \App\Models\Expense::CATEGORIES[$row->category] ?? ucfirst((string) $row->category) }}</span>
                                    <span class="font-semibold text-slate-800 tabular-nums">@rupiah($row->total)</span>
                                </div>
                                <div class="mt-1.5 flex items-center gap-2">
                                    <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-100">
                                        <div class="h-1.5 rounded-full bg-rose-400" style="width: {{ max(4, round($row->total / $maxCategory * 100)) }}%"></div>
                                    </div>
                                    <span class="shrink-0 text-[10px] font-medium text-slate-400 tabular-nums">@angka($row->total)</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
