<x-app-layout :title="$purchase->code">
    <a href="{{ route('purchases.index') }}" class="inline-flex items-center gap-1 text-xs font-medium text-slate-500 transition hover:text-slate-800">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-3.5 w-3.5">
            <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
        </svg>
        Kembali ke pembelian
    </a>

    <div class="mt-2.5 flex flex-wrap items-start justify-between gap-2.5">
        <div>
            <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900">
                <span class="font-mono">{{ $purchase->code }}</span>
                <span class="badge {{ ['ordered' => 'badge-amber', 'received' => 'badge-emerald', 'cancelled' => 'badge-rose'][$purchase->status] ?? 'badge-slate' }}">{{ $purchase->statusLabel() }}</span>
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">
                {{ $purchase->supplier->name }} · {{ $purchase->ordered_at->format('d/m/Y') }} · dibuat {{ $purchase->user?->name }}
                @if ($purchase->received_at)
                    · diterima @waktu($purchase->received_at, 'd/m/Y H:i') oleh {{ $purchase->receivedBy?->name }}
                @endif
            </p>
            @if ($purchase->note)
                <p class="mt-0.5 text-[11px] text-slate-500">Catatan: {{ $purchase->note }}</p>
            @endif
        </div>
        @if ($purchase->status === \App\Models\Purchase::STATUS_ORDERED)
            <div class="flex items-center gap-1.5">
                <form id="receive-form" method="POST" action="{{ route('purchases.receive', $purchase) }}" onsubmit="return confirm('Terima barang dan tambahkan ke stok?')">
                    @csrf
                    <button type="submit" class="btn btn-primary"><x-icon name="check-circle" /> Terima Barang</button>
                </form>
                @if ($purchase->paid_amount === 0)
                    <form method="POST" action="{{ route('purchases.cancel', $purchase) }}" onsubmit="return confirm('Batalkan pembelian {{ $purchase->code }}?')">
                        @csrf
                        <button type="submit" class="btn btn-danger"><x-icon name="x-circle" /> Batalkan</button>
                    </form>
                @endif
            </div>
        @endif
    </div>

    <div class="mt-3 grid gap-2.5 lg:grid-cols-[minmax(0,1fr)_320px]">
        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-100 bg-slate-50/50">
                        <tr>
                            <th class="th">Produk</th>
                            <th class="th text-right">Qty</th>
                            <th class="th text-right">Harga beli</th>
                            <th class="th text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($purchase->items as $item)
                            <tr>
                                <td class="td font-medium text-slate-800">
                                    {{ $item->product_name }}
                                    @if ($purchase->status === \App\Models\Purchase::STATUS_ORDERED)
                                        <label class="mt-1 flex flex-wrap items-center gap-1.5 text-[11px] font-normal text-slate-500">
                                            Kedaluwarsa
                                            <input type="date" form="receive-form" name="expires[{{ $item->id }}]" value="{{ $item->expires_at?->toDateString() }}" class="input h-7 w-36 tabular-nums" />
                                        </label>
                                    @elseif ($item->expires_at)
                                        <span class="block text-[11px] font-normal text-slate-500">Kedaluwarsa {{ $item->expires_at->format('d/m/Y') }}</span>
                                    @endif
                                </td>
                                <td class="td text-right tabular-nums">@angka($item->qty)</td>
                                <td class="td text-right tabular-nums">@rupiah($item->cost)</td>
                                <td class="td text-right tabular-nums">@rupiah($item->subtotal)</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="border-t border-slate-200">
                        <tr>
                            <td colspan="3" class="td text-right font-semibold text-slate-700">Total</td>
                            <td class="td text-right font-semibold text-slate-900 tabular-nums">@rupiah($purchase->total)</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="space-y-2.5">
            <div class="card p-3.5 text-xs">
                <div class="flex justify-between"><span class="text-slate-500">Total</span><span class="font-semibold tabular-nums">@rupiah($purchase->total)</span></div>
                <div class="mt-1 flex justify-between"><span class="text-slate-500">Dibayar</span><span class="font-semibold text-emerald-700 tabular-nums">@rupiah($purchase->paid_amount)</span></div>
                <div class="mt-1 flex justify-between border-t border-dashed border-slate-200 pt-1">
                    <span class="text-slate-500">Sisa hutang</span>
                    <span class="font-bold {{ $purchase->outstanding() > 0 ? 'text-rose-600' : 'text-slate-400' }} tabular-nums">@rupiah($purchase->outstanding())</span>
                </div>
                @if ($purchase->due_date)
                    <p class="mt-1 text-[11px] {{ $purchase->isOverdue() ? 'font-semibold text-rose-600' : 'text-slate-400' }}">
                        Jatuh tempo {{ $purchase->due_date->format('d/m/Y') }}{{ $purchase->isOverdue() ? ' (terlambat)' : '' }}
                    </p>
                @endif
            </div>

            @if ($purchase->outstanding() > 0)
                <div class="card">
                    <div class="card-head"><h2 class="card-title">Catat Pembayaran</h2></div>
                    <form method="POST" action="{{ route('purchases.payments.store', $purchase) }}" class="space-y-2 p-3.5">
                        @csrf
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label for="amount" class="label">Jumlah (Rp)</label>
                                <input id="amount" type="number" name="amount" value="{{ old('amount', $purchase->outstanding()) }}" min="1" max="{{ $purchase->outstanding() }}" required class="input tabular-nums" />
                            </div>
                            <div>
                                <label for="paid_at" class="label">Tanggal</label>
                                <input id="paid_at" type="date" name="paid_at" value="{{ old('paid_at', \App\Support\StoreClock::today()->toDateString()) }}" required class="input tabular-nums" />
                            </div>
                        </div>
                        <div>
                            <label for="payment_method" class="label">Metode</label>
                            <select id="payment_method" name="payment_method" class="input">
                                @foreach ($paymentMethods as $value => $label)
                                    <option value="{{ $value }}" @selected(old('payment_method', 'transfer') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-[11px] text-slate-400">Pembayaran tunai ikut mengurangi kas di tutup kasir.</p>
                        </div>
                        <input type="text" name="note" value="{{ old('note') }}" maxlength="255" placeholder="Catatan (opsional)" aria-label="Catatan" class="input" />
                        @error('amount')<p class="text-[11px] text-rose-600">{{ $message }}</p>@enderror
                        <button type="submit" class="btn btn-primary w-full"><x-icon name="banknotes" /> Simpan Pembayaran</button>
                    </form>
                </div>
            @endif

            <div class="card">
                <div class="card-head"><h2 class="card-title">Riwayat Pembayaran</h2></div>
                <div class="divide-y divide-slate-100 text-xs">
                    @forelse ($purchase->payments as $payment)
                        <div class="flex items-start justify-between gap-2 px-3.5 py-2">
                            <div>
                                <p class="font-medium text-slate-700">{{ $payment->paid_at->format('d/m/Y') }} · {{ $payment->methodLabel() }}</p>
                                <p class="text-[11px] text-slate-400">{{ $payment->user?->name }}{{ $payment->note ? ' · '.$payment->note : '' }}</p>
                            </div>
                            <span class="font-semibold text-emerald-700 tabular-nums">@rupiah($payment->amount)</span>
                        </div>
                    @empty
                        <p class="px-3.5 py-6 text-center text-xs text-slate-400"><x-icon name="banknotes" class="mx-auto mb-1.5 block h-5 w-5 text-slate-300" />Belum ada pembayaran.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
