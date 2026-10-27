<x-filament-panels::page>
    <div class="space-y-4">
        {{-- Header Bar --}}
        <div class="pos-card p-4 flex flex-col sm:flex-row sm:items-end gap-3">
            <div class="flex-1 max-w-xs">{{ $this->form }}</div>
            <div class="flex gap-2 sm:ml-auto">
                <button wire:click="exportCsv" wire:loading.attr="disabled"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white dark:bg-gray-800 text-sm font-medium text-gray-700 dark:text-gray-300 ring-1 ring-gray-200 dark:ring-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700 transition-all shadow-sm">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                    <span>Export CSV</span>
                </button>
                <button onclick="window.print()"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-gradient-to-r from-gray-900 to-gray-800 dark:from-white dark:to-gray-100 text-sm font-medium text-white dark:text-gray-900 hover:from-gray-800 dark:hover:from-gray-50 dark:hover:to-gray-200 transition-all shadow-md">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                    </svg>
                    <span>Cetak</span>
                </button>
            </div>
        </div>

        @php $data = $this->getData(); @endphp

        {{-- Hero Banner --}}
        <div class="laporan-banner relative overflow-hidden">
            <div class="absolute inset-0 bg-gradient-to-br from-white/10 to-transparent"></div>
            <div class="relative flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <div class="text-[10px] uppercase tracking-widest font-semibold text-white/70">Laporan Harian</div>
                    <div class="text-xl sm:text-2xl font-bold mt-1 text-white">{{ $data['tanggal'] }}</div>
                </div>
                <div class="sm:text-right">
                    <div class="text-sm text-white/80">{{ $data['total_transaksi'] }} trx &middot; {{ $data['total_items'] }} pcs</div>
                    <div class="text-2xl sm:text-3xl font-bold font-mono text-white">Rp {{ number_format($data['total_pendapatan'],0,',','.') }}</div>
                </div>
            </div>
        </div>

        {{-- Stats Cards --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="laporan-stat-card">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center text-white flex-shrink-0 shadow-lg shadow-blue-500/20">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <div class="text-[10px] uppercase tracking-widest font-semibold text-gray-400">Transaksi</div>
                        <div class="text-xl font-bold text-gray-900 dark:text-white leading-none mt-0.5">{{ $data['total_transaksi'] }}</div>
                    </div>
                </div>
            </div>

            <div class="laporan-stat-card">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-emerald-500 to-teal-600 flex items-center justify-center text-white flex-shrink-0 shadow-lg shadow-emerald-500/20">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <div class="text-[10px] uppercase tracking-widest font-semibold text-gray-400">Pendapatan</div>
                        <div class="text-xl font-bold text-emerald-600 dark:text-emerald-400 leading-none mt-0.5">Rp {{ number_format($data['total_pendapatan']/1000,0) }}k</div>
                        <div class="text-[11px] text-gray-500 mt-0.5 hidden sm:block">Diskon {{ number_format($data['total_diskon']/1000,0) }}k</div>
                    </div>
                </div>
            </div>

            <div class="laporan-stat-card">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-sky-500 to-blue-600 flex items-center justify-center text-white flex-shrink-0 shadow-lg shadow-sky-500/20">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10m0 0l8-4m0 0l-8-4"/>
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <div class="text-[10px] uppercase tracking-widest font-semibold text-gray-400">Item Terjual</div>
                        <div class="text-xl font-bold text-gray-900 dark:text-white leading-none mt-0.5">{{ $data['total_items'] }} <span class="text-sm font-normal text-gray-400">pcs</span></div>
                    </div>
                </div>
            </div>

            <div class="laporan-stat-card">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl {{ $data['stock_alert']>0 ? 'bg-gradient-to-br from-rose-500 to-red-600' : 'bg-gradient-to-br from-emerald-500 to-teal-600' }} flex items-center justify-center text-white flex-shrink-0 shadow-lg {{ $data['stock_alert']>0 ? 'shadow-rose-500/20' : 'shadow-emerald-500/20' }}">
                        @if($data['stock_alert']>0)
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                        @else
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        @endif
                    </div>
                    <div class="min-w-0">
                        <div class="text-[10px] uppercase tracking-widest font-semibold text-gray-400">Stok Alert</div>
                        <div class="text-xl font-bold leading-none mt-0.5 {{ $data['stock_alert']>0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }}">{{ $data['stock_alert'] }}</div>
                        <div class="text-[11px] text-gray-500 mt-0.5 hidden sm:block">PO: {{ $data['purchases_draft'] }}</div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Payment & Transactions --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            {{-- Payment Methods --}}
            <div class="lg:col-span-1 pos-card p-4">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-[10px] font-semibold uppercase tracking-widest text-gray-400">Pembayaran</h3>
                    <span class="text-[10px] px-2.5 py-1 rounded-full bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-400 font-semibold">
                        {{ $data['total_transaksi'] }} trx
                    </span>
                </div>
                <div class="grid grid-cols-3 gap-2">
                    @php
                        $methods = [
                            'cash' => ['label' => 'Cash', 'color' => 'emerald', 'icon' => 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z'],
                            'transfer' => ['label' => 'Transfer', 'color' => 'sky', 'icon' => 'M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z'],
                            'qris' => ['label' => 'QRIS', 'color' => 'amber', 'icon' => 'M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z'],
                        ];
                    @endphp
                    @foreach($methods as $key => $meta)
                        @php $info = $data['pembayaran'][$key] ?? ['count' => 0, 'total' => 0]; @endphp
                        <div class="laporan-payment-card">
                            <div class="w-9 h-9 mx-auto rounded-xl bg-gradient-to-br from-{{ $meta['color'] }}-500 to-{{ $meta['color'] }}-600 flex items-center justify-center text-white mb-2 shadow-md">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="{{ $meta['icon'] }}"/>
                                </svg>
                            </div>
                            <div class="text-[9px] uppercase tracking-widest font-semibold text-gray-400">{{ $meta['label'] }}</div>
                            <div class="text-sm font-bold text-gray-900 dark:text-white mt-0.5">{{ $info['count'] }}</div>
                            <div class="text-[11px] font-mono text-gray-600 dark:text-gray-300">Rp {{ number_format($info['total'],0,',','.') }}</div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-3 pt-3 border-t border-gray-100 dark:border-gray-800 flex justify-between items-center text-sm">
                    <span class="text-gray-500 dark:text-gray-400">Total</span>
                    <span class="font-bold text-gray-900 dark:text-white">Rp {{ number_format($data['total_pendapatan'],0,',','.') }}</span>
                </div>
            </div>

            {{-- Recent Transactions --}}
            <div class="lg:col-span-2 pos-card overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-100 dark:border-gray-800 flex items-center justify-between bg-gradient-to-r from-gray-50 to-white dark:from-gray-900 dark:to-gray-900/50">
                    <h3 class="text-[10px] font-semibold uppercase tracking-widest text-gray-400">Transaksi Terbaru</h3>
                    <span class="text-[10px] px-2.5 py-1 rounded-full bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-400 font-semibold">
                        {{ $data['tanggal'] }}
                    </span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-800/50 text-[10px] uppercase tracking-wider text-gray-500 dark:text-gray-400">
                            <tr>
                                <th class="px-4 py-2.5 text-left font-semibold">Invoice</th>
                                <th class="px-4 py-2.5 text-right font-semibold">Total</th>
                                <th class="px-4 py-2.5 text-center font-semibold hidden sm:table-cell">Bayar</th>
                                <th class="px-4 py-2.5 text-center font-semibold">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse($data['recent_sales'] as $s)
                                <tr class="hover:bg-gray-50/50 dark:hover:bg-gray-800/30 transition-colors">
                                    <td class="px-4 py-3 font-mono text-xs font-medium text-gray-900 dark:text-white">{{ Str::limit($s->invoice_no, 14) }}</td>
                                    <td class="px-4 py-3 text-right font-bold text-gray-900 dark:text-white">Rp {{ number_format($s->total,0,',','.') }}</td>
                                    <td class="px-4 py-3 text-center hidden sm:table-cell">
                                        <span class="inline-flex px-2.5 py-1 rounded-lg bg-gray-100 dark:bg-gray-800 text-xs font-medium text-gray-700 dark:text-gray-300">
                                            {{ $s->payment_method }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-50 dark:bg-emerald-950/30 text-emerald-700 dark:text-emerald-400">
                                            {{ $s->status }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-4 py-12 text-center">
                                        <div class="flex flex-col items-center gap-2">
                                            <div class="w-12 h-12 rounded-xl bg-gray-100 dark:bg-gray-800 flex items-center justify-center text-gray-400">
                                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                                                </svg>
                                            </div>
                                            <p class="text-sm text-gray-500 dark:text-gray-400">Tidak ada transaksi</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-filament-panels::page>
