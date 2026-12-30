<x-app-layout title="Dashboard">
    @php
        $icons = [
            'wallet' => '<path stroke-linecap="round" stroke-linejoin="round" d="M21 12a2.25 2.25 0 0 0-2.25-2.25H15a3 3 0 1 1-6 0H5.25A2.25 2.25 0 0 0 3 12m18 0v6a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 18v-6m18 0V9M3 12V9m18 0a2.25 2.25 0 0 0-2.25-2.25H5.25A2.25 2.25 0 0 0 3 9m18 0V6a2.25 2.25 0 0 0-2.25-2.25H5.25A2.25 2.25 0 0 0 3 6v3" />',
            'receipt' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25ZM6.75 12h.008v.008H6.75V12Zm0 3h.008v.008H6.75V15Zm0 3h.008v.008H6.75V18Z" />',
            'box' => '<path stroke-linecap="round" stroke-linejoin="round" d="m21 7.5-9-5.25L3 7.5m18 0-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9" />',
            'alert' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L19.05 4.877c-.918-1.593-3.232-1.593-4.15 0L4.697 16.126ZM12 15.75h.008v.008H12v-.008Z" />',
        ];
        $iconTints = [
            'wallet' => 'bg-cyan-50 text-cyan-600 ring-cyan-100',
            'receipt' => 'bg-emerald-50 text-emerald-600 ring-emerald-100',
            'box' => 'bg-sky-50 text-sky-600 ring-sky-100',
            'alert' => 'bg-amber-50 text-amber-600 ring-amber-100',
        ];
        $maxWeekly = max(1, $weekly->max('total'));
        $dense = $days > 14;
        $gap = $dense ? 'gap-0.5 sm:gap-1' : ($days > 7 ? 'gap-1 sm:gap-2' : 'gap-2 sm:gap-4');
    @endphp

    <div x-data="dashboard">
    {{-- Sapaan + aksi --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="page-eyebrow">Ringkasan Toko</p>
            <h2 class="mt-0.5 text-[17px] font-semibold tracking-tight text-slate-900">
                Selamat datang, {{ explode(' ', auth()->user()->name)[0] }}
            </h2>
            <p class="mt-0.5 flex items-center gap-1.5 text-xs text-slate-500">
                <span class="relative flex h-2 w-2">
                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-60 motion-reduce:animate-none"></span>
                    <span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-500"></span>
                </span>
                Diperbarui <span class="tabular-nums" x-text="updatedAt">{{ \App\Support\StoreClock::now()->format('H.i.s') }}</span>
                <button type="button" @click="refresh()" title="Muat ulang sekarang" aria-label="Muat ulang sekarang" class="flex h-6 w-6 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-100 hover:text-cyan-700">
                    <x-icon name="arrow-path" class="h-3.5 w-3.5" ::class="refreshing && 'animate-spin'" />
                </button>
            </p>
        </div>

        <div class="flex items-center gap-1.5">
            @if (auth()->user()->isAdmin())
                <a href="{{ route('products.create') }}" class="btn btn-ghost">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    Produk
                </a>
            @else
                <a href="{{ route('products.index') }}" class="btn btn-ghost"><x-icon name="archive-box" /> Produk</a>
            @endif
            <a href="{{ route('kasir') }}" class="btn btn-primary">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2Z" />
                </svg>
                Transaksi Baru
            </a>
        </div>
    </div>

    @if ($setup)
        <x-setup-guide :setup="$setup" />
    @endif

    <div x-ref="live">
    @if ($incomingTransfers > 0)
        <a href="{{ route('stock-transfers.index') }}" class="mt-3 flex items-center gap-2 rounded-lg border border-cyan-200 bg-cyan-50 px-3 py-2 text-xs font-medium text-cyan-800 transition hover:bg-cyan-100">
            <x-icon name="arrows-right-left" class="h-4 w-4 shrink-0" />
            {{ $incomingTransfers }} kiriman stok menunggu diterima
        </a>
    @endif

    @if ($expiredCount + $expiringCount > 0)
        <a href="{{ route('expiry.index') }}" class="mt-3 flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800 transition hover:bg-amber-100">
            <x-icon name="calendar" class="h-4 w-4 shrink-0" />
            {{ implode(', ', array_filter([
                $expiredCount > 0 ? "{$expiredCount} stok sudah kedaluwarsa" : null,
                $expiringCount > 0 ? "{$expiringCount} stok akan kedaluwarsa dalam ".\App\Services\ExpiryService::WARNING_DAYS.' hari' : null,
            ])) }}
        </a>
    @endif

    {{-- Kartu statistik --}}
    <div class="animate-rise-in mt-3.5 grid grid-cols-2 gap-2.5 xl:grid-cols-4">
        @foreach ($stats as $stat)
            <a href="{{ $stat['url'] }}" class="card relative block overflow-hidden p-3.5 transition duration-200 hover:-translate-y-0.5 hover:border-slate-300 hover:shadow-[0_2px_4px_rgba(15,23,42,0.04),0_18px_36px_-22px_rgba(15,23,42,0.28)]">
                <div class="pointer-events-none absolute -right-8 -top-10 h-24 w-24 rounded-full bg-slate-50"></div>
                <div class="relative flex items-start justify-between gap-2">
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">{{ $stat['label'] }}</p>
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl ring-1 ring-inset {{ $iconTints[$stat['icon']] }}">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-4 w-4">
                            {!! $icons[$stat['icon']] !!}
                        </svg>
                    </span>
                </div>
                <p class="relative mt-2 text-[20px] font-semibold leading-none tracking-tight text-slate-900 tabular-nums" data-count-up>{{ $stat['value'] }}</p>
                <p class="relative mt-2 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-medium {{ $stat['up'] ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
                    @if ($stat['icon'] !== 'alert')
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="h-2.5 w-2.5 {{ $stat['up'] ? '' : 'rotate-180' }}">
                            <path fill-rule="evenodd" d="M8 2a.75.75 0 0 1 .53.22l3.5 3.5a.75.75 0 0 1-1.06 1.06L8.75 4.56v7.69a.75.75 0 0 1-1.5 0V4.56L5.03 6.78a.75.75 0 0 1-1.06-1.06l3.5-3.5A.75.75 0 0 1 8 2Z" clip-rule="evenodd" />
                        </svg>
                    @endif
                    {{ $stat['change'] }}
                </p>
            </a>
        @endforeach
    </div>

    <div class="mt-2.5 grid gap-2.5 max-lg:items-start lg:grid-cols-3">
        {{-- Grafik penjualan per hari --}}
        <div class="card flex flex-col lg:col-span-2">
            <div class="card-head">
                <h2 class="card-title flex items-center gap-1.5"><x-icon name="chart-bar" class="h-4 w-4 shrink-0 text-slate-400" /> Penjualan {{ $days }} hari terakhir</h2>
                <div class="flex items-center gap-2">
                <div class="flex rounded-lg bg-slate-100 p-0.5">
                    @foreach ($periods as $period)
                        <a href="{{ route('dashboard', $period === $periods[0] ? [] : ['days' => $period]) }}" @click.prevent="choosePeriod($el.href)" @if ($period === $days) aria-current="true" @endif
                           aria-label="{{ $period }} hari" class="rounded-md px-2 py-0.5 text-[10px] font-semibold transition {{ $period === $days ? 'bg-white text-cyan-700 shadow-sm' : 'text-slate-500 hover:text-slate-700' }}">{{ $period }}H</a>
                    @endforeach
                </div>
                <span class="rounded-full bg-slate-50 px-2 py-0.5 text-[11px] text-slate-500 max-sm:hidden">
                    Total <span class="font-semibold text-slate-800 tabular-nums">@rupiah($weeklyTotal)</span>
                </span>
                </div>
            </div>
            <div class="flex flex-1 flex-col p-4 pt-9">
                <div class="flex flex-1 gap-2">
                    <div class="-my-1.5 flex w-8 shrink-0 flex-col justify-between pb-6 text-right text-[10px] font-medium text-slate-400 tabular-nums">
                        <span>@angka($maxWeekly / 1000) rb</span>
                        <span>@angka($maxWeekly / 2000) rb</span>
                        <span>0</span>
                    </div>

                    <div class="flex min-w-0 flex-1 flex-col">
                        <div class="relative min-h-28 flex-1">
                            <div class="pointer-events-none absolute inset-0 flex flex-col justify-between">
                                <div class="border-t border-dashed border-slate-200/80"></div>
                                <div class="border-t border-dashed border-slate-200/80"></div>
                                <div class="border-t border-dashed border-slate-200/80"></div>
                            </div>

                            <div class="absolute inset-0 flex items-end {{ $gap }}">
                                @foreach ($weekly as $day)
                                    @php($bar = $day['total'] > 0 ? max(5, (int) round($day['total'] / $maxWeekly * 100)) : 2)
                                    <a href="{{ route('transactions.index', ['from' => $day['date'], 'to' => $day['date']]) }}" aria-label="{{ $day['title'] }}: @rupiah($day['total'])"
                                       class="group relative flex h-full min-w-0 flex-1 flex-col items-center justify-end outline-none">
                                        <span class="pointer-events-none absolute z-10 rounded-lg bg-slate-900 px-2 py-1 text-center text-[10px] leading-tight whitespace-nowrap text-white opacity-0 shadow-lg transition group-hover:opacity-100 group-focus-visible:opacity-100"
                                              style="bottom: calc({{ min($bar, 85) }}% + 6px)">
                                            <span class="block text-slate-300">{{ $day['title'] }}</span>
                                            <span class="font-semibold tabular-nums">@rupiah($day['total'])</span>
                                        </span>
                                        @if ($days === 7)
                                        <span class="mb-1.5 text-[10px] font-semibold tabular-nums {{ $day['is_today'] ? 'text-cyan-700' : 'text-slate-400' }}">
                                            {{ $day['total'] > 0 ? \App\Support\Money::number($day['total'] / 1000).' rb' : '0' }}
                                        </span>
                                        @endif
                                        <div class="animate-grow-up w-full max-w-10 shrink-0 origin-bottom rounded-t-md transition-all duration-300 {{ $day['total'] === 0
                                            ? 'bg-slate-200/80'
                                            : ($day['is_today'] ? 'bg-gradient-to-t from-cyan-600 to-cyan-400 shadow-[0_4px_12px_-4px_rgba(8,145,178,0.6)]' : 'bg-cyan-200 group-hover:bg-cyan-300') }}"
                                             style="height: {{ $bar }}%"></div>
                                    </a>
                                @endforeach
                            </div>
                        </div>

                        <div class="mt-1.5 flex {{ $gap }}">
                            @foreach ($weekly as $day)
                                <span class="flex-1 text-center font-semibold whitespace-nowrap {{ $dense ? 'text-[9px]' : 'text-[11px]' }} {{ $day['is_today'] ? 'text-cyan-700' : 'text-slate-400' }}">{{ $dense && $loop->index % 5 !== 0 && ! $day['is_today'] ? '' : $day['day'] }}</span>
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
                <div class="flex rounded-lg bg-slate-100 p-0.5">
                    @foreach (['qty' => 'Terjual', 'revenue' => 'Omzet'] as $order => $label)
                        <button type="button" @click="rankBy = '{{ $order }}'" :aria-pressed="rankBy === '{{ $order }}'"
                                class="rounded-md px-2 py-0.5 text-[10px] font-semibold text-slate-500 transition hover:text-slate-700 aria-pressed:bg-white aria-pressed:text-cyan-700 aria-pressed:shadow-sm">{{ $label }}</button>
                    @endforeach
                </div>
            </div>
            @foreach ($topProducts as $order => $ranked)
            @php($maxRank = max(1, (int) $ranked->max($order === 'qty' ? 'qty_sum' : 'revenue')))
            <ul x-show="rankBy === '{{ $order }}'" @if ($order !== 'qty') x-cloak @endif class="divide-y divide-slate-100">
                @forelse ($ranked as $i => $item)
                    <li class="flex items-center gap-2.5 px-4 py-2.5 transition hover:bg-slate-50/70">
                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-[10px] font-semibold {{ $i === 0 ? 'bg-cyan-600 text-white shadow-[0_4px_10px_-4px_rgba(8,145,178,0.7)]' : 'bg-slate-100 text-slate-500' }}">
                            {{ $i + 1 }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <p class="truncate text-xs font-medium text-slate-800">{{ $item->product_name }}</p>
                                <span class="shrink-0 text-xs font-semibold text-slate-700 tabular-nums">@rupiah($item->revenue)</span>
                            </div>
                            <div class="mt-1 flex items-center gap-2">
                                <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-100">
                                    <div class="h-1.5 rounded-full bg-cyan-500" style="width: {{ max(6, round($order === 'qty' ? $item->qty_sum / $maxRank * 100 : $item->revenue / $maxRank * 100)) }}%"></div>
                                </div>
                                <span class="shrink-0 text-[10px] font-medium text-slate-400 tabular-nums">@angka($item->qty_sum) terjual</span>
                            </div>
                        </div>
                    </li>
                @empty
                    <li class="px-4 py-8 text-center text-xs text-slate-400"><x-icon name="chart-bar" class="mx-auto mb-1.5 block h-5 w-5 text-slate-300" />Belum ada penjualan dalam periode ini.</li>
                @endforelse
            </ul>
            @endforeach
        </div>
    </div>

    <div class="mt-2.5 grid items-start gap-2.5 lg:grid-cols-3">
        {{-- Stok menipis --}}
        <div class="card">
            <div class="card-head">
                <h2 class="card-title flex items-center gap-1.5"><x-icon name="exclamation-triangle" class="h-4 w-4 shrink-0 text-slate-400" /> Stok menipis</h2>
                <span class="badge badge-amber">{{ $lowStockProducts->count() }}</span>
            </div>
            <ul class="divide-y divide-slate-100">
                @forelse ($lowStockProducts as $product)
                    <li class="flex items-center gap-2.5 px-4 py-2.5 transition hover:bg-slate-50/70">
                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-[10px] font-semibold text-amber-700">
                            {{ strtoupper(substr($product->name, 0, 1)) }}
                        </span>
                        <div class="min-w-0 flex-1 leading-tight">
                            <p class="truncate text-xs font-medium text-slate-800">{{ $product->name }}</p>
                            <p class="text-[10px] text-slate-400">{{ $product->sku }}</p>
                        </div>
                        <span class="badge {{ $product->stock <= 0 ? 'badge-rose' : 'badge-amber' }} tabular-nums">
                            {{ $product->stock <= 0 ? 'habis' : 'sisa '.\App\Support\Money::number($product->stock) }}
                        </span>
                        @if (auth()->user()->isAdmin())
                            <a href="{{ route('stock-adjustments.create', ['product' => $product->id]) }}"
                               class="rounded-md px-1.5 py-1 text-[11px] font-semibold text-cyan-600 transition hover:bg-cyan-50 hover:text-cyan-700">Restock</a>
                        @endif
                    </li>
                @empty
                    <li class="px-4 py-8 text-center text-xs text-emerald-600">Semua stok aman &#10003;</li>
                @endforelse
            </ul>
        </div>

        {{-- Transaksi terakhir --}}
        <div class="card overflow-hidden lg:col-span-2">
            <div class="card-head">
                <h2 class="card-title flex items-center gap-1.5"><x-icon name="receipt" class="h-4 w-4 shrink-0 text-slate-400" /> Transaksi terakhir</h2>
                <a href="{{ route('transactions.index') }}" class="inline-flex items-center gap-1 text-[11px] font-semibold text-cyan-600 hover:text-cyan-700">Lihat semua <x-icon name="arrow-right" class="h-3 w-3" /></a>
            </div>
            <div class="overflow-x-auto">
                <table class="stack-table w-full text-left text-xs">
                    <thead class="border-b border-slate-100 bg-slate-50/50">
                        <tr>
                            <th class="th">No. Struk</th>
                            <th class="th">Waktu</th>
                            <th class="th">Item</th>
                            <th class="th">Metode</th>
                            <th class="th text-right">Total</th>
                            <th class="th text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-600">
                        @forelse ($latestTransactions as $trx)
                            <tr class="transition hover:bg-slate-50/70">
                                <td class="stack-title td font-mono text-[11px] font-medium text-slate-700">
                                    <a href="{{ route('transactions.show', $trx) }}" class="hover:text-cyan-700">{{ $trx->receipt_no }}</a>
                                </td>
                                <td data-label="Waktu" class="td whitespace-nowrap tabular-nums">@waktu($trx->created_at, 'H:i')</td>
                                <td data-label="Item" class="td">{{ $trx->items_count }} item</td>
                                <td data-label="Metode" class="td text-slate-500">{{ $trx->paymentMethodLabel() }}</td>
                                <td data-label="Total" class="td text-right font-semibold text-slate-800 tabular-nums">@rupiah($trx->total)</td>
                                <td data-label="Status" class="td text-center">
                                    @if ($trx->isVoided())
                                        <span class="badge badge-rose">Dibatalkan</span>
                                    @else
                                        <span class="badge badge-emerald">Lunas</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-10 text-center text-xs text-slate-400">
                                    <x-icon name="receipt" class="mx-auto mb-2 block h-6 w-6 text-slate-300" />
                                    Belum ada transaksi. Mulai dari menu
                                    <a href="{{ route('kasir') }}" class="font-semibold text-cyan-600 hover:text-cyan-700">Kasir</a>.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    </div>
    </div>
</x-app-layout>
