<x-app-layout title="Dashboard">
    @php
        $icons = [
            'wallet' => '<path stroke-linecap="round" stroke-linejoin="round" d="M21 12a2.25 2.25 0 0 0-2.25-2.25H15a3 3 0 1 1-6 0H5.25A2.25 2.25 0 0 0 3 12m18 0v6a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 18v-6m18 0V9M3 12V9m18 0a2.25 2.25 0 0 0-2.25-2.25H5.25A2.25 2.25 0 0 0 3 9m18 0V6a2.25 2.25 0 0 0-2.25-2.25H5.25A2.25 2.25 0 0 0 3 6v3" />',
            'receipt' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25ZM6.75 12h.008v.008H6.75V12Zm0 3h.008v.008H6.75V15Zm0 3h.008v.008H6.75V18Z" />',
            'box' => '<path stroke-linecap="round" stroke-linejoin="round" d="m21 7.5-9-5.25L3 7.5m18 0-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9" />',
            'alert' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L19.05 4.877c-.918-1.593-3.232-1.593-4.15 0L4.697 16.126ZM12 15.75h.008v.008H12v-.008Z" />',
        ];
        $iconTints = [
            'wallet' => 'bg-cyan-50 text-cyan-600',
            'receipt' => 'bg-emerald-50 text-emerald-600',
            'box' => 'bg-sky-50 text-sky-600',
            'alert' => 'bg-amber-50 text-amber-600',
        ];
        $maxWeekly = max(1, $weekly->max('total'));
        $maxQty = max(1, (int) ($topProducts->max('qty_sum') ?? 0));
    @endphp

    {{-- Sapaan + aksi --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-[15px] font-semibold tracking-tight text-slate-900">
                Selamat datang, {{ explode(' ', auth()->user()->name)[0] }}
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">
                {{ now()->translatedFormat('l, d F Y') }} &middot; Ringkasan toko hari ini.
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
                <a href="{{ route('products.index') }}" class="btn btn-ghost">Produk</a>
            @endif
            <a href="{{ route('kasir') }}" class="btn btn-primary">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2Z" />
                </svg>
                Transaksi Baru
            </a>
        </div>
    </div>

    {{-- Kartu statistik --}}
    <div class="mt-3 grid grid-cols-2 gap-2.5 xl:grid-cols-4">
        @foreach ($stats as $stat)
            <div class="card p-3 transition hover:border-slate-300">
                <div class="flex items-start justify-between gap-2">
                    <p class="text-[11px] font-medium text-slate-500">{{ $stat['label'] }}</p>
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg {{ $iconTints[$stat['icon']] }}">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-3.5 w-3.5">
                            {!! $icons[$stat['icon']] !!}
                        </svg>
                    </span>
                </div>
                <p class="mt-1 text-lg font-semibold tracking-tight text-slate-900 tabular-nums">{{ $stat['value'] }}</p>
                <p class="mt-1 flex items-center gap-1 text-[11px] font-medium {{ $stat['up'] ? 'text-emerald-600' : 'text-amber-600' }}">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="h-2.5 w-2.5 {{ $stat['up'] ? '' : 'rotate-180' }}">
                        <path fill-rule="evenodd" d="M8 2a.75.75 0 0 1 .53.22l3.5 3.5a.75.75 0 0 1-1.06 1.06L8.75 4.56v7.69a.75.75 0 0 1-1.5 0V4.56L5.03 6.78a.75.75 0 0 1-1.06-1.06l3.5-3.5A.75.75 0 0 1 8 2Z" clip-rule="evenodd" />
                    </svg>
                    {{ $stat['change'] }}
                </p>
            </div>
        @endforeach
    </div>

    <div class="mt-2.5 grid gap-2.5 lg:grid-cols-3">
        {{-- Grafik penjualan 7 hari --}}
        <div class="card lg:col-span-2">
            <div class="card-head">
                <h2 class="card-title">Penjualan 7 hari terakhir</h2>
                <span class="text-[11px] text-slate-400">
                    Total <span class="font-semibold text-slate-700 tabular-nums">Rp {{ number_format($weeklyTotal, 0, ',', '.') }}</span>
                </span>
            </div>
            <div class="p-3.5">
                @php($chartHeight = 96)
                <div class="flex gap-2">
                    <div class="flex h-[120px] w-7 shrink-0 flex-col justify-between pb-4 text-right text-[10px] text-slate-400 tabular-nums">
                        <span>{{ number_format($maxWeekly / 1000, 0) }}k</span>
                        <span>{{ number_format($maxWeekly / 2000, 0) }}k</span>
                        <span>0</span>
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="relative h-[120px]">
                            <div class="pointer-events-none absolute inset-x-0 bottom-4 top-0 flex flex-col justify-between">
                                <div class="border-t border-dashed border-slate-100"></div>
                                <div class="border-t border-dashed border-slate-100"></div>
                                <div class="border-t border-dashed border-slate-100"></div>
                            </div>

                            <div class="absolute inset-0 flex items-end gap-2 sm:gap-3">
                                @foreach ($weekly as $day)
                                    @php($barPx = $day['total'] > 0 ? max(4, (int) round($day['total'] / $maxWeekly * $chartHeight)) : 2)
                                    <div class="group flex h-full flex-1 flex-col items-center justify-end">
                                        <span class="mb-1 text-[10px] font-medium tabular-nums {{ $day['is_today'] ? 'text-cyan-700' : 'text-slate-400' }}">
                                            {{ $day['total'] > 0 ? number_format($day['total'] / 1000, 0) . 'k' : '0' }}
                                        </span>
                                        <div class="w-full max-w-8 rounded-t-sm transition-all duration-300 {{ $day['total'] === 0
                                            ? 'bg-slate-200'
                                            : ($day['is_today'] ? 'bg-cyan-600' : 'bg-cyan-300 group-hover:bg-cyan-400') }}"
                                             style="height: {{ $barPx }}px"></div>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <div class="mt-1 flex gap-2 sm:gap-3">
                            @foreach ($weekly as $day)
                                <span class="flex-1 text-center text-[11px] font-medium {{ $day['is_today'] ? 'text-cyan-700' : 'text-slate-400' }}">{{ $day['day'] }}</span>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex flex-col gap-2.5">
            {{-- Produk terlaris --}}
            <div class="card">
                <div class="card-head">
                    <h2 class="card-title">Produk terlaris</h2>
                    <span class="badge badge-slate">7 hari</span>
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
                                    <span class="shrink-0 text-xs font-semibold text-slate-700 tabular-nums">Rp {{ number_format($item->revenue, 0, ',', '.') }}</span>
                                </div>
                                <div class="mt-1 flex items-center gap-2">
                                    <div class="h-1 flex-1 overflow-hidden rounded-full bg-slate-100">
                                        <div class="h-1 rounded-full bg-cyan-500" style="width: {{ max(4, round($item->qty_sum / $maxQty * 100)) }}%"></div>
                                    </div>
                                    <span class="shrink-0 text-[10px] font-medium text-slate-400 tabular-nums">{{ number_format($item->qty_sum, 0, ',', '.') }}x</span>
                                </div>
                            </div>
                        </li>
                    @empty
                        <li class="px-3.5 py-6 text-center text-xs text-slate-400">Belum ada penjualan minggu ini.</li>
                    @endforelse
                </ul>
            </div>

            {{-- Stok menipis --}}
            <div class="card">
                <div class="card-head">
                    <h2 class="card-title">Stok menipis</h2>
                    <span class="badge badge-amber">{{ $lowStockProducts->count() }}</span>
                </div>
                <ul class="divide-y divide-slate-100">
                    @forelse ($lowStockProducts as $product)
                        <li class="flex items-center gap-2.5 px-3.5 py-2 transition hover:bg-slate-50/70">
                            <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-md bg-amber-100 text-[10px] font-semibold text-amber-700">
                                {{ strtoupper(substr($product->name, 0, 1)) }}
                            </span>
                            <div class="min-w-0 flex-1 leading-tight">
                                <p class="truncate text-xs font-medium text-slate-800">{{ $product->name }}</p>
                                <p class="text-[10px] text-slate-400">{{ $product->sku }}</p>
                            </div>
                            <span class="badge badge-amber tabular-nums">sisa {{ $product->stock }}</span>
                            @if (auth()->user()->isAdmin())
                                <a href="{{ route('products.edit', $product) }}" class="text-[11px] font-semibold text-cyan-600 hover:text-cyan-700">Restock</a>
                            @endif
                        </li>
                    @empty
                        <li class="px-3.5 py-6 text-center text-xs text-emerald-600">Semua stok aman &#10003;</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>

    {{-- Transaksi terakhir --}}
    <div class="card mt-2.5 overflow-hidden">
        <div class="card-head">
            <h2 class="card-title">Transaksi terakhir</h2>
            <a href="{{ route('transactions.index') }}" class="text-[11px] font-semibold text-cyan-600 hover:text-cyan-700">Lihat semua &rarr;</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="border-b border-slate-100 bg-slate-50/50">
                    <tr>
                        <th class="th">No. Struk</th>
                        <th class="th">Waktu</th>
                        <th class="th">Item</th>
                        <th class="th text-right">Total</th>
                        <th class="th text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-600">
                    @forelse ($latestTransactions as $trx)
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="td font-mono text-[11px] font-medium text-slate-700">
                                <a href="{{ route('transactions.show', $trx) }}" class="hover:text-cyan-700">{{ $trx->receipt_no }}</a>
                            </td>
                            <td class="td tabular-nums">{{ $trx->created_at->format('H:i') }}</td>
                            <td class="td">{{ $trx->items_count }} item</td>
                            <td class="td text-right font-semibold text-slate-800 tabular-nums">Rp {{ number_format($trx->total, 0, ',', '.') }}</td>
                            <td class="td text-center">
                                @if ($trx->isVoided())
                                    <span class="badge badge-rose">Dibatalkan</span>
                                @else
                                    <span class="badge badge-emerald">Lunas</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-xs text-slate-400">
                                Belum ada transaksi. Mulai dari menu
                                <a href="{{ route('kasir') }}" class="font-semibold text-cyan-600 hover:text-cyan-700">Kasir</a>.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
