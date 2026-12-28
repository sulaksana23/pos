<x-app-layout title="Laporan Penjualan">
    @php
        $maxDaily = max(1, collect($chartDays)->max('total') ?? 1);
        $maxQty = max(1, (int) ($topProducts->max('qty_sum') ?? 0));
        $maxOrderType = max(1, (int) ($byOrderType->max('total') ?? 0));
        $maxPayment = max(1, (int) ($byPaymentMethod->max('total') ?? 0));
        $presets = [
            ['label' => 'Hari ini', 'from' => \App\Support\StoreClock::today()->format('Y-m-d'), 'to' => \App\Support\StoreClock::today()->format('Y-m-d')],
            ['label' => '7 hari', 'from' => \App\Support\StoreClock::today()->subDays(6)->format('Y-m-d'), 'to' => \App\Support\StoreClock::today()->format('Y-m-d')],
            ['label' => '30 hari', 'from' => \App\Support\StoreClock::today()->subDays(29)->format('Y-m-d'), 'to' => \App\Support\StoreClock::today()->format('Y-m-d')],
            ['label' => 'Bulan ini', 'from' => \App\Support\StoreClock::today()->startOfMonth()->format('Y-m-d'), 'to' => \App\Support\StoreClock::today()->format('Y-m-d')],
        ];
    @endphp

    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div>
            <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden"><span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600"><x-icon name="presentation-chart" class="h-4 w-4" /></span> Laporan Penjualan</h2>
            <p class="mt-0.5 text-xs text-slate-500">
                Periode {{ $from->translatedFormat('d M Y') }} &ndash; {{ $to->translatedFormat('d M Y') }}
            </p>
        </div>

        <div class="flex items-center gap-1.5">
            <a href="{{ route('reports.cash-flow', ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}" class="btn btn-ghost">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-3.5 w-3.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                </svg>
                Arus Kas
            </a>
            <a href="{{ route('reports.export', ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}" class="btn btn-ghost">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-3.5 w-3.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                </svg>
                Ekspor CSV
            </a>
        </div>
    </div>

    <form method="GET" action="{{ route('reports.index') }}" class="card mt-3 p-3">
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
                    <a href="{{ route('reports.index', ['from' => $preset['from'], 'to' => $preset['to']]) }}"
                       class="rounded-full border px-2.5 py-1 text-[11px] font-medium transition {{ $active ? 'border-cyan-500 bg-cyan-50 text-cyan-700' : 'border-slate-200 bg-white text-slate-500 hover:border-slate-300 hover:text-slate-700' }}">
                        {{ $preset['label'] }}
                    </a>
                @endforeach
            </div>
        </div>
    </form>

    @if ($byBranch !== [])
        @php($currentBranch = \App\Models\Branch::current())
        <div class="card mt-2.5 overflow-x-auto">
            <h3 class="card-title px-3 pt-3">Semua cabang</h3>
            <table class="mt-1 w-full text-left text-xs">
                <thead class="border-b border-slate-100">
                    <tr>
                        <th class="th !px-2.5">Cabang</th>
                        <th class="th !px-2.5 text-right">Transaksi</th>
                        <th class="th !px-2.5 text-right">Omzet</th>
                        <th class="th !px-2.5 text-right">Beban</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-600">
                    @foreach ($byBranch as $row)
                        <tr class="{{ $row['id'] === $currentBranch->id ? 'bg-cyan-50/60' : '' }}">
                            <td class="td !px-2.5 font-medium text-slate-800">{{ $row['name'] }}</td>
                            <td class="td !px-2.5 text-right tabular-nums">@angka($row['count'])</td>
                            <td class="td !px-2.5 whitespace-nowrap text-right tabular-nums">@rupiah($row['revenue'])</td>
                            <td class="td !px-2.5 whitespace-nowrap text-right tabular-nums">@rupiah($row['expenses'])</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="border-t border-slate-200 font-semibold text-slate-900">
                    <tr>
                        <td class="td !px-2.5">Total</td>
                        <td class="td !px-2.5 text-right tabular-nums">@angka(array_sum(array_column($byBranch, 'count')))</td>
                        <td class="td !px-2.5 whitespace-nowrap text-right tabular-nums">@rupiah(array_sum(array_column($byBranch, 'revenue')))</td>
                        <td class="td !px-2.5 whitespace-nowrap text-right tabular-nums">@rupiah(array_sum(array_column($byBranch, 'expenses')))</td>
                    </tr>
                </tfoot>
            </table>
            <p class="border-t border-slate-100 px-3 py-2 text-[11px] text-slate-500">Rincian di bawah hanya untuk {{ $currentBranch->name }}. Pindah cabang di atas untuk melihat yang lain.</p>
        </div>
    @endif

    {{-- Kartu ringkasan --}}
    <div class="mt-2.5 grid grid-cols-2 gap-2.5 xl:grid-cols-4">
        <div class="card p-3">
            <p class="text-[11px] font-medium text-slate-500">Omzet</p>
            <p class="mt-1 text-lg font-semibold tracking-tight text-slate-900 tabular-nums">@rupiah($summary['revenue'])</p>
            <p class="mt-1 text-[11px] font-medium text-slate-400">@angka($summary['count']) transaksi &middot; @angka($summary['items_sold']) item</p>
        </div>
        <div class="card p-3">
            <p class="text-[11px] font-medium text-slate-500">Laba kotor</p>
            <p class="mt-1 text-lg font-semibold tracking-tight text-emerald-700 tabular-nums">@rupiah($summary['profit'])</p>
            <p class="mt-1 text-[11px] font-medium text-slate-400">Margin {{ number_format($summary['margin'], 1, ',', '.') }}%</p>
        </div>
        <div class="card p-3">
            <p class="text-[11px] font-medium text-slate-500">Beban operasional</p>
            <p class="mt-1 text-lg font-semibold tracking-tight tabular-nums {{ $summary['expenses'] > 0 ? 'text-rose-600' : 'text-slate-400' }}">
                {{ $summary['expenses'] > 0 ? '- ' : '' }}@rupiah($summary['expenses'])
            </p>
            <p class="mt-1 text-[11px] font-medium text-slate-400">Listrik, sewa, gaji, dll.</p>
        </div>
        <div class="card p-3">
            <p class="text-[11px] font-medium text-slate-500">Laba bersih</p>
            <p class="mt-1 text-lg font-semibold tracking-tight tabular-nums {{ $summary['net_profit'] >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">@rupiah($summary['net_profit'])</p>
            <p class="mt-1 text-[11px] font-medium text-slate-400">Laba kotor &minus; beban operasional</p>
        </div>
    </div>

    <div class="mt-2.5 grid grid-cols-2 gap-2.5 sm:grid-cols-3 xl:grid-cols-6">
        <div class="card px-3.5 py-2.5">
            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Penjualan kotor</p>
            <p class="mt-1 text-[13px] font-semibold text-slate-800 tabular-nums">@rupiah($summary['gross'])</p>
        </div>
        <div class="card px-3.5 py-2.5">
            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Total diskon</p>
            <p class="mt-1 text-[13px] font-semibold tabular-nums {{ $summary['discount'] > 0 ? 'text-rose-600' : 'text-slate-400' }}">
                {{ $summary['discount'] > 0 ? '- ' : '' }}@rupiah($summary['discount'])
            </p>
        </div>
        <div class="card px-3.5 py-2.5">
            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Total PPN</p>
            <p class="mt-1 text-[13px] font-semibold tabular-nums {{ $summary['tax'] > 0 ? 'text-slate-800' : 'text-slate-400' }}">@rupiah($summary['tax'])</p>
        </div>
        <div class="card px-3.5 py-2.5">
            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Total retur</p>
            <p class="mt-1 text-[13px] font-semibold tabular-nums {{ $summary['returns'] > 0 ? 'text-amber-700' : 'text-slate-400' }}">
                {{ $summary['returns'] > 0 ? '- ' : '' }}@rupiah($summary['returns'])
            </p>
        </div>
        <div class="card px-3.5 py-2.5">
            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Modal terjual</p>
            <p class="mt-1 text-[13px] font-semibold text-slate-800 tabular-nums">@rupiah($summary['cost'])</p>
        </div>
        <div class="card px-3.5 py-2.5">
            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Rata-rata / transaksi</p>
            <p class="mt-1 text-[13px] font-semibold text-slate-800 tabular-nums">@rupiah($summary['average'])</p>
        </div>
    </div>

    @if ($expensesByCategory->isNotEmpty())
        <div class="card mt-2.5">
            <div class="card-head">
                <h2 class="card-title flex items-center gap-1.5"><x-icon name="tag" class="h-4 w-4 shrink-0 text-slate-400" /> Beban operasional per kategori</h2>
                <a href="{{ route('expenses.index', ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}" class="text-[11px] font-semibold text-cyan-600 hover:text-cyan-700">Kelola beban &rarr;</a>
            </div>
            <div class="grid gap-2 p-3.5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($expensesByCategory as $row)
                    <div class="rounded-xl border border-slate-200 bg-slate-50/60 px-3 py-2">
                        <p class="text-[11px] font-medium text-slate-500">{{ \App\Models\Expense::CATEGORIES[$row->category] ?? ucfirst((string) $row->category) }}</p>
                        <p class="mt-0.5 text-[13px] font-semibold text-slate-800 tabular-nums">@rupiah($row->total)</p>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if ($summary['count'] === 0)
        <div class="card mt-2.5 px-4 py-12 text-center text-xs text-slate-400">
            <x-icon name="chart-bar" class="mx-auto mb-2 block h-7 w-7 text-slate-300" />
            Belum ada transaksi pada periode ini.
        </div>
    @else
        <div class="mt-2.5 grid items-start gap-2.5 lg:grid-cols-3">
            {{-- Grafik harian --}}
            <div class="card lg:col-span-2">
                <div class="card-head">
                    <h2 class="card-title flex items-center gap-1.5"><x-icon name="calendar-days" class="h-4 w-4 shrink-0 text-slate-400" /> Penjualan harian</h2>
                    <span class="text-[11px] text-slate-400">
                        @if (count($daily) > 31)
                            31 hari terakhir dari periode &middot;
                        @endif
                        Total <span class="font-semibold text-slate-700 tabular-nums">@rupiah($dailyTotal)</span>
                    </span>
                </div>
                <div class="overflow-x-auto p-3.5">
                    @php($chartHeight = 110)
                    <div class="flex min-w-[560px] gap-2">
                        <div class="flex h-[138px] w-9 shrink-0 flex-col justify-between pb-5 text-right text-[10px] font-medium text-slate-400 tabular-nums">
                            <span>{{ number_format($maxDaily / 1000, 0) }} rb</span>
                            <span>{{ number_format($maxDaily / 2000, 0) }} rb</span>
                            <span>0</span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="relative h-[138px]">
                                <div class="pointer-events-none absolute inset-x-0 bottom-5 top-0 flex flex-col justify-between">
                                    <div class="border-t border-dashed border-slate-200/80"></div>
                                    <div class="border-t border-dashed border-slate-200/80"></div>
                                    <div class="border-t border-dashed border-slate-200/80"></div>
                                </div>
                                <div class="absolute inset-0 flex items-end gap-1">
                                    @foreach ($chartDays as $day)
                                        @php($barPx = $day['total'] > 0 ? max(5, (int) round($day['total'] / $maxDaily * $chartHeight)) : 2)
                                        <div class="group flex h-full flex-1 flex-col items-center justify-end" title="{{ $day['date']->format('d/m/Y') }}: @rupiah($day['total']) ({{ $day['count'] }} trx)">
                                            <div class="w-full max-w-6 rounded-t-md transition-all duration-300 {{ $day['total'] === 0 ? 'bg-slate-200/80' : 'bg-gradient-to-t from-cyan-600 to-cyan-400 group-hover:from-cyan-700 group-hover:to-cyan-500' }}"
                                                 style="height: {{ $barPx }}px"></div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                            <div class="mt-1.5 flex gap-1">
                                @foreach ($chartDays as $day)
                                    <span class="flex-1 text-center text-[10px] font-medium text-slate-400 tabular-nums">{{ $day['date']->format('d/m') }}</span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Produk terlaris --}}
            <div class="card">
                <div class="card-head">
                    <h2 class="card-title flex items-center gap-1.5"><x-icon name="cube" class="h-4 w-4 shrink-0 text-slate-400" /> Produk terlaris</h2>
                    <span class="badge badge-slate">Urut jumlah terjual</span>
                </div>
                <ul class="divide-y divide-slate-100">
                    @forelse ($topProducts as $i => $item)
                        <li class="flex items-center gap-2.5 px-3.5 py-2 transition hover:bg-slate-50/70">
                            <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-md text-[10px] font-semibold {{ $i === 0 ? 'bg-cyan-600 text-white' : 'bg-slate-100 text-slate-500' }}">
                                {{ $i + 1 }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="truncate text-xs font-medium text-slate-800">{{ $item->product_name }}</p>
                                    <span class="shrink-0 text-xs font-semibold text-slate-700 tabular-nums">@rupiah($item->revenue)</span>
                                </div>
                                <div class="mt-1 flex items-center gap-2">
                                    <div class="h-1 flex-1 overflow-hidden rounded-full bg-slate-100">
                                        <div class="h-1 rounded-full bg-cyan-500" style="width: {{ max(4, round($item->qty_sum / $maxQty * 100)) }}%"></div>
                                    </div>
                                    <span class="shrink-0 text-[10px] font-medium text-slate-400 tabular-nums">@angka($item->qty_sum)x</span>
                                </div>
                                <p class="mt-0.5 text-[10px] text-emerald-600 tabular-nums">Laba @rupiah($item->profit)</p>
                            </div>
                        </li>
                    @empty
                        <li class="px-3.5 py-6 text-center text-xs text-slate-400"><x-icon name="inbox" class="mx-auto mb-1.5 block h-5 w-5 text-slate-300" />Tidak ada penjualan.</li>
                    @endforelse
                </ul>
            </div>
        </div>

        {{-- Per kategori produk --}}
        <div class="card mt-2.5">
            <div class="card-head">
                <h2 class="card-title flex items-center gap-1.5"><x-icon name="tag" class="h-4 w-4 shrink-0 text-slate-400" /> Penjualan per kategori produk</h2>
                <span class="badge badge-slate">{{ $byCategory->count() }} kategori</span>
            </div>
            @if ($byCategory->isEmpty())
                <p class="py-6 text-center text-xs text-slate-400"><x-icon name="inbox" class="mx-auto mb-1.5 block h-5 w-5 text-slate-300" />Tidak ada data.</p>
            @else
                <div class="grid gap-2.5 p-3.5 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($byCategory as $row)
                        <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-3">
                            <div class="flex items-center justify-between gap-2">
                                <p class="truncate text-xs font-semibold text-slate-800">{{ $row->category }}</p>
                                <span class="shrink-0 text-[11px] font-semibold text-cyan-700 tabular-nums">{{ number_format($row->share, 1, ',', '.') }}%</span>
                            </div>
                            <p class="mt-1 text-[15px] font-semibold tracking-tight text-slate-900 tabular-nums">@rupiah($row->revenue)</p>
                            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-200/70">
                                <div class="h-1.5 rounded-full bg-gradient-to-r from-cyan-600 to-cyan-400" style="width: {{ max(4, $row->share) }}%"></div>
                            </div>
                            <p class="mt-1.5 text-[10px] font-medium text-slate-400 tabular-nums">
                                @angka($row->qty_sum) item &middot; <span class="text-emerald-600">Laba @rupiah($row->profit)</span>
                            </p>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Tipe pesanan --}}
        @if ($byOrderType->isNotEmpty())
            <div class="card mt-2.5">
                <div class="card-head">
                    <h2 class="card-title flex items-center gap-1.5"><x-icon name="shopping-cart" class="h-4 w-4 shrink-0 text-slate-400" /> Tipe pesanan</h2>
                    <span class="badge badge-slate">{{ $byOrderType->count() }} tipe</span>
                </div>
                <div class="grid gap-2.5 p-3.5 sm:grid-cols-3">
                    @foreach ($byOrderType as $row)
                        @php($label = \App\Models\Transaction::ORDER_TYPES[$row->order_type] ?? ucfirst((string) $row->order_type))
                        <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-3">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-xs font-semibold text-slate-800">{{ $label }}</p>
                                <span class="text-[11px] font-medium text-slate-500 tabular-nums">@angka($row->trx_count) trx</span>
                            </div>
                            <p class="mt-1 text-[15px] font-semibold tracking-tight text-slate-900 tabular-nums">@rupiah($row->total)</p>
                            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-200/70">
                                <div class="h-1.5 rounded-full bg-gradient-to-r from-cyan-600 to-cyan-400" style="width: {{ max(4, round($row->total / $maxOrderType * 100)) }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="mt-2.5 grid gap-2.5 lg:grid-cols-3">
            {{-- Per kasir --}}
            <div class="card overflow-hidden">
                <div class="card-head">
                    <h2 class="card-title flex items-center gap-1.5"><x-icon name="users" class="h-4 w-4 shrink-0 text-slate-400" /> Penjualan per kasir</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-slate-100 bg-slate-50/50">
                            <tr>
                                <th class="th">Kasir</th>
                                <th class="th text-center">Transaksi</th>
                                <th class="th text-right">Omzet</th>
                                <th class="th text-right">Komisi</th>
                                <th class="th w-28">Target</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-600">
                            @forelse ($byCashier as $row)
                                <tr>
                                    <td class="td font-medium text-slate-800">{{ $row->cashier }}</td>
                                    <td class="td text-center tabular-nums">@angka($row->trx_count)</td>
                                    <td class="td text-right font-semibold text-slate-800 tabular-nums">@rupiah($row->total)</td>
                                    <td class="td text-right tabular-nums {{ $row->commission > 0 ? 'text-emerald-700' : 'text-slate-400' }}">@rupiah($row->commission)</td>
                                    <td class="td">
                                        @if ($row->progress === null)
                                            <span class="text-slate-400">—</span>
                                        @else
                                            <div class="h-1.5 overflow-hidden rounded-full bg-slate-100" title="Target @rupiah($row->target)">
                                                <div class="h-1.5 rounded-full {{ $row->progress >= 100 ? 'bg-emerald-500' : 'bg-cyan-500' }}" style="width: {{ min(100, max(4, $row->progress)) }}%"></div>
                                            </div>
                                            <span class="mt-0.5 block text-[10px] text-slate-400 tabular-nums">{{ number_format($row->progress, 1, ',', '.') }}% dari @rupiah($row->target)</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-8 text-center text-xs text-slate-400"><x-icon name="inbox" class="mx-auto mb-1.5 block h-5 w-5 text-slate-300" />Tidak ada data.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Per metode pembayaran --}}
            <div class="card overflow-hidden">
                <div class="card-head">
                    <h2 class="card-title flex items-center gap-1.5"><x-icon name="credit-card" class="h-4 w-4 shrink-0 text-slate-400" /> Metode pembayaran</h2>
                </div>
                <div class="p-3.5">
                    @forelse ($byPaymentMethod as $row)
                        @php($label = \App\Models\Transaction::PAYMENT_METHODS[$row->payment_method] ?? ucfirst((string) $row->payment_method))
                        <div class="mb-3 last:mb-0">
                            <div class="flex items-center justify-between gap-2 text-xs">
                                <span class="font-medium text-slate-800">{{ $label }}</span>
                                <span class="font-semibold text-slate-800 tabular-nums">@rupiah($row->total)</span>
                            </div>
                            <div class="mt-1.5 flex items-center gap-2">
                                <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-100">
                                    <div class="h-1.5 rounded-full bg-cyan-500" style="width: {{ max(4, round($row->total / $maxPayment * 100)) }}%"></div>
                                </div>
                                <span class="shrink-0 text-[10px] font-medium text-slate-400 tabular-nums">@angka($row->trx_count) trx</span>
                            </div>
                        </div>
                    @empty
                        <p class="py-6 text-center text-xs text-slate-400"><x-icon name="inbox" class="mx-auto mb-1.5 block h-5 w-5 text-slate-300" />Tidak ada data.</p>
                    @endforelse
                </div>
            </div>

            {{-- Rincian harian --}}
            <div class="card overflow-hidden">
                <div class="card-head">
                    <h2 class="card-title flex items-center gap-1.5"><x-icon name="document-text" class="h-4 w-4 shrink-0 text-slate-400" /> Rincian harian</h2>
                    <span class="badge badge-slate">{{ count($daily) }} hari</span>
                </div>
                <div class="max-h-80 overflow-y-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="sticky top-0 border-b border-slate-100 bg-slate-50">
                            <tr>
                                <th class="th">Tanggal</th>
                                <th class="th text-center">Transaksi</th>
                                <th class="th text-right">Omzet</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-600">
                            @foreach (array_reverse($daily) as $day)
                                <tr class="{{ $day['total'] === 0 ? 'text-slate-400' : '' }}">
                                    <td class="td tabular-nums">{{ $day['date']->translatedFormat('D, d M Y') }}</td>
                                    <td class="td text-center tabular-nums">{{ $day['count'] }}</td>
                                    <td class="td text-right font-medium tabular-nums">@rupiah($day['total'])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</x-app-layout>
