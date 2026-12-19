<x-app-layout :title="'Transaksi '.$transaction->receipt_no">
    @php
        $remainingQty = [];
        $hasRemaining = false;
        foreach ($transaction->items as $item) {
            $remaining = $item->qty - ($returnedQty[$item->id] ?? 0);
            $remainingQty[$item->id] = $remaining;
            if ($remaining > 0) {
                $hasRemaining = true;
            }
        }
    @endphp

    <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div class="flex items-center gap-2">
            <a href="{{ route('transactions.index') }}" class="btn btn-ghost btn-sm" title="Kembali">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
                </svg>
                Kembali
            </a>
            <div>
                <h2 class="font-mono text-[14px] font-semibold tracking-tight text-slate-900">{{ $transaction->receipt_no }}</h2>
                <p class="mt-0.5 text-xs text-slate-500">{{ $transaction->created_at->translatedFormat('l, d F Y · H:i') }}</p>
            </div>
        </div>

        <a href="{{ route('transactions.receipt', $transaction) }}" target="_blank" rel="noopener" class="btn btn-primary">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-3.5 w-3.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0 .229 2.523a1.125 1.125 0 0 1-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0 0 21 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 0 0-1.913-.247M6.34 18H5.25A2.25 2.25 0 0 1 3 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 0 1 1.913-.247m10.5 0a48.536 48.536 0 0 0-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5Zm-3 0h.008v.008H15V10.5Z" />
            </svg>
            Cetak Struk
        </a>
    </div>

    @if ($transaction->isVoided())
        <div class="mt-3 flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-3 text-xs text-rose-800">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="mt-0.5 h-4 w-4 shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
            </svg>
            <div>
                <p class="font-semibold">Transaksi dibatalkan</p>
                <p class="mt-0.5 text-rose-700">
                    {{ $transaction->voided_at?->translatedFormat('d F Y · H:i') }}
                    @if ($transaction->voidedBy) · oleh {{ $transaction->voidedBy->name }} @endif
                    — {{ $transaction->void_reason }}
                </p>
                <p class="mt-0.5 text-[11px] text-rose-600">Stok produk sudah dikembalikan dan transaksi ini tidak dihitung di omzet/laporan.</p>
            </div>
        </div>
    @endif

    <div class="mt-3 grid items-start gap-2.5 lg:grid-cols-[minmax(0,1fr)_300px]">
        <div class="card overflow-hidden">
            <div class="card-head">
                <h2 class="card-title">Rincian Item</h2>
                @if ($transaction->isVoided())
                    <span class="badge badge-rose">Dibatalkan</span>
                @elseif ($isFullyReturned)
                    <span class="badge badge-amber">Retur penuh</span>
                @elseif ($returnedTotal > 0)
                    <span class="badge badge-amber">Retur sebagian</span>
                @else
                    <span class="badge badge-emerald">Lunas</span>
                @endif
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-100 bg-slate-50/50">
                        <tr>
                            <th class="th">Produk</th>
                            <th class="th text-right">Harga</th>
                            <th class="th text-center">Qty</th>
                            <th class="th text-center">Diretur</th>
                            <th class="th text-right">Subtotal</th>
                            @if (auth()->user()->isAdmin())
                                <th class="th text-right">Laba</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-600">
                        @foreach ($transaction->items as $item)
                            <tr>
                                <td class="td font-medium text-slate-800">
                                    {{ $item->product_name }}
                                    @if ($item->discount > 0)
                                        <span class="mt-0.5 block text-[10px] font-normal text-rose-500 tabular-nums">Diskon item - Rp {{ number_format($item->discount, 0, ',', '.') }}</span>
                                    @endif
                                </td>
                                <td class="td text-right tabular-nums">Rp {{ number_format($item->price, 0, ',', '.') }}</td>
                                <td class="td text-center tabular-nums">{{ $item->qty }}</td>
                                <td class="td text-center tabular-nums {{ ($returnedQty[$item->id] ?? 0) > 0 ? 'font-semibold text-amber-600' : 'text-slate-300' }}">
                                    {{ $returnedQty[$item->id] ?? 0 }}
                                </td>
                                <td class="td text-right font-semibold text-slate-800 tabular-nums">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</td>
                                @if (auth()->user()->isAdmin())
                                    <td class="td text-right tabular-nums text-emerald-700">Rp {{ number_format($item->netSubtotal() - $item->cost * $item->qty, 0, ',', '.') }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="flex flex-col gap-2.5">
            <div class="card">
                <div class="card-head">
                    <h2 class="card-title">Pembayaran</h2>
                </div>
                <dl class="space-y-1.5 p-3.5 text-xs">
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Kasir</dt>
                        <dd class="font-medium text-slate-800">{{ $transaction->user->name ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Waktu</dt>
                        <dd class="font-medium text-slate-800 tabular-nums">{{ $transaction->created_at->format('d/m/Y H:i') }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Metode</dt>
                        <dd class="font-medium text-slate-800">{{ $transaction->paymentMethodLabel() }}</dd>
                    </div>
                    <div class="border-t border-dashed border-slate-200 pt-1.5"></div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Subtotal</dt>
                        <dd class="font-medium text-slate-800 tabular-nums">Rp {{ number_format($transaction->subtotal, 0, ',', '.') }}</dd>
                    </div>
                    @if ($transaction->discount > 0)
                        <div class="flex justify-between">
                            <dt class="text-slate-500">Diskon</dt>
                            <dd class="font-medium text-rose-600 tabular-nums">- Rp {{ number_format($transaction->discount, 0, ',', '.') }}</dd>
                        </div>
                    @endif
                    @if ($transaction->tax > 0)
                        <div class="flex justify-between">
                            <dt class="text-slate-500">PPN {{ rtrim(rtrim(number_format($transaction->tax_rate, 2, ',', '.'), '0'), ',') }}%</dt>
                            <dd class="font-medium text-slate-800 tabular-nums">Rp {{ number_format($transaction->tax, 0, ',', '.') }}</dd>
                        </div>
                    @endif
                    <div class="flex justify-between border-t border-slate-100 pt-1">
                        <dt class="text-slate-500">Total</dt>
                        <dd class="font-semibold text-slate-900 tabular-nums">Rp {{ number_format($transaction->total, 0, ',', '.') }}</dd>
                    </div>
                    @if ($transaction->payments->count() > 1)
                        @foreach ($transaction->payments as $payment)
                            <div class="flex justify-between">
                                <dt class="text-slate-500">{{ $payment->methodLabel() }}</dt>
                                <dd class="font-medium text-slate-800 tabular-nums">Rp {{ number_format($payment->amount, 0, ',', '.') }}</dd>
                            </div>
                        @endforeach
                        @if ($transaction->change > 0)
                            <div class="flex justify-between">
                                <dt class="text-slate-500">Kembalian</dt>
                                <dd class="font-semibold text-emerald-700 tabular-nums">Rp {{ number_format($transaction->change, 0, ',', '.') }}</dd>
                            </div>
                        @endif
                    @else
                        <div class="flex justify-between">
                            <dt class="text-slate-500">{{ $transaction->payment_method === 'cash' ? 'Tunai' : 'Dibayar' }}</dt>
                            <dd class="font-medium text-slate-800 tabular-nums">Rp {{ number_format($transaction->cash, 0, ',', '.') }}</dd>
                        </div>
                        @if ($transaction->payment_method === 'cash')
                            <div class="flex justify-between">
                                <dt class="text-slate-500">Kembalian</dt>
                                <dd class="font-semibold text-emerald-700 tabular-nums">Rp {{ number_format($transaction->change, 0, ',', '.') }}</dd>
                            </div>
                        @endif
                    @endif
                    @if ($returnedTotal > 0)
                        <div class="border-t border-dashed border-slate-200 pt-1.5"></div>
                        <div class="flex justify-between text-amber-700">
                            <dt>Sudah diretur</dt>
                            <dd class="font-semibold tabular-nums">- Rp {{ number_format($returnedTotal, 0, ',', '.') }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">Sisa bersih</dt>
                            <dd class="font-semibold text-slate-900 tabular-nums">Rp {{ number_format(max(0, $transaction->total - $returnedTotal), 0, ',', '.') }}</dd>
                        </div>
                    @endif
                </dl>
            </div>

            @if (auth()->user()->isAdmin() && ! $transaction->isVoided())
                @if ($transaction->returns->isEmpty())
                    <div class="card border-rose-200 p-3.5">
                        <h2 class="text-[13px] font-semibold text-rose-700">Batalkan transaksi</h2>
                        <p class="mt-1 text-[11px] text-slate-500">Stok produk akan dikembalikan dan transaksi dikeluarkan dari laporan.</p>
                        <form method="POST" action="{{ route('transactions.void', $transaction) }}" class="mt-2 space-y-2"
                              onsubmit="return confirm('Batalkan transaksi {{ $transaction->receipt_no }}? Stok produk akan dikembalikan.')">
                            @csrf
                            <input type="text" name="reason" required maxlength="255" placeholder="Alasan pembatalan, mis. salah input" class="input" />
                            @error('reason')<p class="text-[11px] text-rose-600">{{ $message }}</p>@enderror
                            <button type="submit" class="btn w-full border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100">
                                Batalkan Transaksi
                            </button>
                        </form>
                    </div>
                @else
                    <div class="card p-3.5">
                        <h2 class="text-[13px] font-semibold text-slate-700">Sudah ada retur</h2>
                        <p class="mt-1 text-[11px] text-slate-500">Transaksi yang sudah diretur tidak dapat dibatalkan. Retur sisa barangnya lewat form retur di bawah.</p>
                    </div>
                @endif
            @endif
        </div>
    </div>

    {{-- Form retur sebagian (admin) --}}
    @if (auth()->user()->isAdmin() && ! $transaction->isVoided() && $hasRemaining)
        <div class="card mt-2.5 overflow-hidden">
            <div class="card-head">
                <h2 class="card-title">Retur Barang</h2>
                <span class="badge badge-amber">Stok dikembalikan</span>
            </div>
            <form method="POST" action="{{ route('transactions.returns.store', $transaction) }}" class="p-3.5"
                  onsubmit="return confirm('Proses retur barang terpilih? Stok produk akan dikembalikan.')">
                @csrf
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-slate-100 bg-slate-50/50">
                            <tr>
                                <th class="th">Produk</th>
                                <th class="th text-right">Harga</th>
                                <th class="th text-center">Dibeli</th>
                                <th class="th text-center">Sudah diretur</th>
                                <th class="th text-center">Sisa bisa diretur</th>
                                <th class="th text-center w-28">Qty retur</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-600">
                            @foreach ($transaction->items as $item)
                                @continue($remainingQty[$item->id] <= 0)
                                <tr>
                                    <td class="td font-medium text-slate-800">{{ $item->product_name }}</td>
                                    <td class="td text-right tabular-nums">Rp {{ number_format($item->price, 0, ',', '.') }}</td>
                                    <td class="td text-center tabular-nums">{{ $item->qty }}</td>
                                    <td class="td text-center tabular-nums">{{ $returnedQty[$item->id] ?? 0 }}</td>
                                    <td class="td text-center font-semibold text-slate-800 tabular-nums">{{ $remainingQty[$item->id] }}</td>
                                    <td class="td text-center">
                                        <input type="number" name="items[{{ $item->id }}]" min="0" max="{{ $remainingQty[$item->id] }}" step="1"
                                               value="{{ old('items.'.$item->id, 0) }}"
                                               class="input h-8 w-20 text-center tabular-nums" />
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="mt-3 flex flex-wrap items-end gap-2">
                    <div class="min-w-[220px] flex-1">
                        <label for="return-reason" class="label">Alasan retur <span class="text-rose-500">*</span></label>
                        <input id="return-reason" type="text" name="reason" required maxlength="255" value="{{ old('reason') }}"
                               placeholder="mis. barang rusak / pelanggan salah beli" class="input" />
                    </div>
                    <button type="submit" class="btn btn-primary">Proses Retur</button>
                </div>
                @error('items')<p class="mt-2 text-[11px] font-medium text-rose-600">{{ $message }}</p>@enderror
                @error('reason')<p class="mt-2 text-[11px] font-medium text-rose-600">{{ $message }}</p>@enderror
            </form>
        </div>
    @endif

    {{-- Riwayat retur --}}
    @if ($transaction->returns->isNotEmpty())
        <div class="card mt-2.5 overflow-hidden">
            <div class="card-head">
                <h2 class="card-title">Riwayat Retur</h2>
                <span class="badge badge-amber">{{ $transaction->returns->count() }} retur</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-100 bg-slate-50/50">
                        <tr>
                            <th class="th">Waktu</th>
                            <th class="th">Petugas</th>
                            <th class="th">Barang</th>
                            <th class="th">Alasan</th>
                            <th class="th text-right">Refund</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-600">
                        @foreach ($transaction->returns as $return)
                            <tr>
                                <td class="td whitespace-nowrap tabular-nums">{{ $return->created_at->format('d/m/Y H:i') }}</td>
                                <td class="td">{{ $return->user->name ?? '—' }}</td>
                                <td class="td">
                                    @foreach ($return->items as $returnItem)
                                        <span class="inline-block">{{ $returnItem->product_name }} &times;{{ $returnItem->qty }}</span>@if (! $loop->last)<span class="text-slate-300">, </span>@endif
                                    @endforeach
                                </td>
                                <td class="td text-slate-500">{{ $return->reason }}</td>
                                <td class="td text-right font-semibold text-amber-700 tabular-nums">Rp {{ number_format($return->refund_total, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</x-app-layout>
