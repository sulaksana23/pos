<x-app-layout title="Riwayat Transaksi">
    <div class="flex flex-wrap items-end justify-between gap-2.5">
        <div>
            <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900 max-md:hidden"><span class="flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-50 text-cyan-600"><x-icon name="receipt" class="h-4 w-4" /></span> Riwayat Transaksi</h2>
            <p class="mt-0.5 text-xs text-slate-500">
                @if (auth()->user()->isAdmin())
                    Semua transaksi toko, terbaru di atas.
                @else
                    Transaksi yang kamu catat, terbaru di atas.
                @endif
            </p>
        </div>

        <div class="flex items-center gap-1.5 text-[11px] font-medium text-slate-500">
            <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1">
                <span class="h-1.5 w-1.5 rounded-full bg-cyan-500"></span>
                @angka($summary['count']) transaksi
            </span>
            <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-1">
                <span class="h-1.5 w-1.5 rounded-full bg-slate-300"></span>
                @angka($summary['items']) item
            </span>
            <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2 py-1 text-emerald-700">
                Omzet @rupiah($summary['total'])
            </span>
            @if ($summary['void_count'] > 0)
                <span class="inline-flex items-center gap-1.5 rounded-full border border-rose-200 bg-rose-50 px-2 py-1 text-rose-700">
                    {{ $summary['void_count'] }} dibatalkan
                </span>
            @endif
        </div>
    </div>

    <form method="GET" action="{{ route('transactions.index') }}" class="card mt-3 p-3">
        <div class="flex flex-wrap items-end gap-2">
            <div class="min-w-[180px] flex-1">
                <label for="q" class="label">Cari nomor struk</label>
                <input id="q" type="text" name="q" value="{{ request('q') }}" placeholder="mis. TRX-20261217" class="input" />
            </div>
            <div>
                <label for="from" class="label">Dari tanggal</label>
                <input id="from" type="date" name="from" value="{{ $from?->format('Y-m-d') }}" class="input tabular-nums" />
            </div>
            <div>
                <label for="to" class="label">Sampai tanggal</label>
                <input id="to" type="date" name="to" value="{{ $to?->format('Y-m-d') }}" class="input tabular-nums" />
            </div>
            <div>
                <label for="status" class="label">Status</label>
                <select id="status" name="status" class="input w-32">
                    <option value="">Semua</option>
                    <option value="completed" @selected(request('status') === 'completed')>Lunas</option>
                    <option value="voided" @selected(request('status') === 'voided')>Dibatalkan</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary"><x-icon name="filter" /> Filter</button>
            @if (request()->hasAny(['q', 'from', 'to', 'status']))
                <a href="{{ route('transactions.index') }}" class="btn btn-ghost"><x-icon name="refresh" /> Reset</a>
            @endif
        </div>
    </form>

    <div class="card mt-2.5 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="stack-table w-full text-left text-xs">
                <thead class="border-b border-slate-100 bg-slate-50/50">
                    <tr>
                        <th class="th">No. Struk</th>
                        <th class="th">Waktu</th>
                        <th class="th">Kasir</th>
                        <th class="th text-center">Item</th>
                        <th class="th text-center">Status</th>
                        <th class="th text-right">Total</th>
                        <th class="th text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-600">
                    @forelse ($transactions as $transaction)
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="stack-title td font-mono text-[11px] font-medium text-slate-700">
                                <a href="{{ route('transactions.show', $transaction) }}" class="hover:text-cyan-700">{{ $transaction->receipt_no }}</a>
                                <span class="mt-0.5 block font-sans text-[10px] font-normal text-slate-400">{{ $transaction->orderLabel() }}</span>
                            </td>
                            <td data-label="Waktu" class="td whitespace-nowrap tabular-nums">
                                @waktu($transaction->created_at, 'd/m/Y')
                                <span class="text-slate-400">@waktu($transaction->created_at, 'H:i')</span>
                            </td>
                            <td data-label="Kasir" class="td">{{ $transaction->user->name ?? '—' }}</td>
                            <td data-label="Item" class="td text-center tabular-nums">{{ $transaction->items_qty ?? 0 }} item</td>
                            <td data-label="Status" class="td text-center">
                                @if ($transaction->isVoided())
                                    <span class="badge badge-rose">Dibatalkan</span>
                                @else
                                    <span class="badge badge-emerald">Lunas</span>
                                    @if (($transaction->refund_total ?? 0) > 0)
                                        <span class="badge badge-amber ml-1">Retur</span>
                                    @endif
                                @endif
                            </td>
                            <td data-label="Total" class="td text-right font-semibold tabular-nums {{ $transaction->isVoided() ? 'text-slate-400 line-through' : 'text-slate-800' }}">@rupiah($transaction->total)</td>
                            <td class="stack-actions td text-right whitespace-nowrap">
                                <div class="inline-flex items-center overflow-hidden rounded-lg border border-slate-200 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.03)]">
                                    <a href="{{ route('transactions.show', $transaction) }}" class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold text-cyan-700 transition hover:bg-cyan-50"><x-icon name="document-text" class="h-3 w-3" /> Detail</a>
                                    <span class="h-4 w-px bg-slate-200"></span>
                                    <a href="{{ route('transactions.receipt', $transaction) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold text-slate-600 transition hover:bg-slate-50"><x-icon name="printer" class="h-3 w-3" /> Struk</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-xs text-slate-400">
                                <x-icon name="search" class="mx-auto mb-2 block h-6 w-6 text-slate-300" />
                                @if (request()->hasAny(['q', 'from', 'to', 'status']))
                                    Tidak ada transaksi yang cocok dengan filter.
                                @else
                                    Belum ada transaksi. Mulai dari menu
                                    <a href="{{ route('kasir') }}" class="font-semibold text-cyan-600 hover:text-cyan-700">Kasir</a>.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($transactions->hasPages())
        <div class="mt-3">{{ $transactions->links('components.pagination') }}</div>
    @endif
</x-app-layout>
