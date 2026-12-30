@php
    $statusBadge = ['ordered' => 'badge-amber', 'partially_received' => 'badge-cyan', 'received' => 'badge-emerald', 'cancelled' => 'badge-rose'][$purchase->status] ?? 'badge-slate';
    $refunding = $purchase->overpaid() > 0;
    $due = $refunding ? $purchase->overpaid() : $purchase->outstanding();
    $canReceive = $purchase->awaitsGoods() && ! $purchase->isPastNotAfter();
    $canReturn = $purchase->items->contains(fn ($item) => $item->returnableQty() > 0);
    $goodsConfig = [
        'panel' => $errors->has('items') || $errors->has('qty.*') ? (old('reason') ? 'return' : 'receive') : null,
        'lines' => $purchase->items->map(fn ($item) => [
            'id' => $item->id,
            'name' => $item->product_name,
            'qty' => $item->qty,
            'subtotal' => $item->subtotal,
            'returned' => $item->returned_qty,
            'outstanding' => $item->outstandingQty(),
            'returnable' => $item->returnableQty(),
            'unit_name' => $item->unit_name,
            'unit_qty' => $item->unit_qty,
            'expires_at' => $item->expires_at?->toDateString() ?? '',
        ]),
    ];
    $cancelQuestion = match (true) {
        $purchase->status === \App\Models\Purchase::STATUS_PARTIALLY_RECEIVED => "Tutup sisa PO {$purchase->code}? Barang yang belum datang tidak ditunggu lagi dan tagihan disesuaikan.",
        $purchase->paid_amount > 0 => "Batalkan pembelian {$purchase->code}? ".\App\Support\Money::rupiah($purchase->paid_amount).' yang sudah dibayar perlu ditagih kembali ke supplier.',
        default => "Batalkan pembelian {$purchase->code}?",
    };
@endphp

<x-app-layout :title="$purchase->code">
<div x-data="purchaseGoods(@js($goodsConfig))">
    <a href="{{ route('purchases.index') }}" class="inline-flex items-center gap-1 text-xs font-medium text-slate-500 transition hover:text-slate-800">
        <x-icon name="arrow-left" class="h-3.5 w-3.5" /> Kembali ke pembelian
    </a>

    <div class="mt-2.5 flex flex-wrap items-start justify-between gap-2.5">
        <div>
            <h2 class="flex items-center gap-2 text-[15px] font-semibold tracking-tight text-slate-900">
                <span class="font-mono">{{ $purchase->code }}</span>
                <span class="badge {{ $statusBadge }}">{{ $purchase->statusLabel() }}</span>
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">
                {{ $purchase->supplier->name }} · {{ $purchase->ordered_at->format('d/m/Y') }} · dibuat {{ $purchase->user?->name }}
                @if ($purchase->received_at)
                    · diterima @waktu($purchase->received_at, 'd/m/Y H:i') oleh {{ $purchase->receivedBy?->name }}
                @endif
                @if ($purchase->not_after)
                    · batas terima {{ $purchase->not_after->format('d/m/Y') }}
                    @if ($purchase->isPastNotAfter())
                        <span class="font-semibold text-rose-600">(lewat batas)</span>
                    @endif
                @endif
            </p>
            @if ($purchase->note)
                <p class="mt-0.5 text-[11px] text-slate-500">Catatan: {{ $purchase->note }}</p>
            @endif
            @if ($purchase->isPastNotAfter())
                <p class="mt-0.5 text-[11px] text-rose-600">Barang tidak bisa diterima lagi. Ubah batas terimanya, atau {{ $purchase->status === \App\Models\Purchase::STATUS_ORDERED ? 'batalkan' : 'tutup sisa' }} PO ini.</p>
            @endif
        </div>
        <div class="flex flex-wrap items-center gap-1.5">
            <a href="{{ route('purchases.print', $purchase) }}" target="_blank" rel="noopener" class="btn btn-ghost"><x-icon name="printer" /> Cetak PO</a>
            @if ($purchase->awaitsGoods())
                <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="btn btn-ghost">Kirim WhatsApp</a>
                <a href="{{ route('purchases.edit', $purchase) }}" class="btn btn-ghost"><x-icon name="pencil" /> Ubah</a>
            @endif
            @if ($canReceive)
                <button type="button" @click="toggle('receive')" class="btn btn-primary"><x-icon name="inbox" /> Terima Barang</button>
            @endif
            @if ($canReturn)
                <button type="button" @click="toggle('return')" class="btn btn-ghost"><x-icon name="arrow-uturn-left" /> Retur ke Supplier</button>
            @endif
            @if ($purchase->awaitsGoods())
                <form method="POST" action="{{ route('purchases.cancel', $purchase) }}" data-question="{{ $cancelQuestion }}" onsubmit="return confirm(this.dataset.question)">
                    @csrf
                    <button type="submit" class="btn btn-danger"><x-icon name="x-circle" /> {{ $purchase->status === \App\Models\Purchase::STATUS_ORDERED ? 'Batalkan' : 'Tutup Sisa PO' }}</button>
                </form>
            @endif
        </div>
    </div>

    @if ($canReceive)
        <form x-show="panel === 'receive'" x-cloak x-transition method="POST" action="{{ route('purchases.receipts.store', $purchase) }}" class="card mt-3 p-3.5">
            @csrf
            <h3 class="card-title">Penerimaan barang (GRN)</h3>
            <p class="text-[11px] text-slate-500">Isi jumlah yang benar-benar datang. Sisanya tetap ditunggu sampai diterima atau PO ditutup.</p>
            <div class="mt-2 space-y-1.5">
                <template x-for="line in lines.filter(line => line.outstanding > 0)" :key="line.id">
                    <div class="flex flex-wrap items-center gap-2 border-t border-slate-100 pt-1.5 text-xs">
                        <span class="min-w-40 flex-1 font-medium text-slate-800">
                            <span x-text="line.name"></span>
                            <span class="block text-[11px] font-normal text-slate-500">sisa <span x-text="Number(line.outstanding).toLocaleString('id-ID')"></span></span>
                        </span>
                        <input type="hidden" :name="'qty[' + line.id + ']'" :value="line.arriving" />
                        @include('purchases._pack-qty', ['field' => 'arriving', 'limit' => 'outstanding', 'label' => 'Datang'])
                        <label class="flex items-center gap-1.5 text-[11px] text-slate-500">
                            Kedaluwarsa
                            <input type="date" :name="'expires[' + line.id + ']'" x-model="line.expires_at" class="input h-8 w-36 tabular-nums" />
                        </label>
                    </div>
                </template>
            </div>
            <div class="mt-2.5 flex flex-wrap items-center gap-2">
                <input type="text" name="note" maxlength="255" placeholder="Catatan (no. surat jalan, kondisi barang)" aria-label="Catatan penerimaan" class="input max-w-sm flex-1" />
                <button type="submit" class="btn btn-primary"><x-icon name="check" /> Simpan Penerimaan</button>
            </div>
            @error('items')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
        </form>
    @endif

    @if ($canReturn)
        <form x-show="panel === 'return'" x-cloak x-transition method="POST" action="{{ route('purchases.returns.store', $purchase) }}" class="card mt-3 p-3.5">
            @csrf
            <h3 class="card-title">Retur ke supplier (RTV)</h3>
            <p class="text-[11px] text-slate-500">Stok berkurang dan hutang ke supplier dipotong senilai harga beli barang yang dikembalikan.</p>
            <div class="mt-2 space-y-1.5">
                <template x-for="line in lines.filter(line => line.returnable > 0)" :key="line.id">
                    <div class="flex flex-wrap items-center gap-2 border-t border-slate-100 pt-1.5 text-xs">
                        <span class="min-w-40 flex-1 font-medium text-slate-800">
                            <span x-text="line.name"></span>
                            <span class="block text-[11px] font-normal text-slate-500">bisa diretur <span x-text="line.returnable"></span></span>
                        </span>
                        <input type="hidden" :name="'qty[' + line.id + ']'" :value="line.returning" />
                        @include('purchases._pack-qty', ['field' => 'returning', 'limit' => 'returnable', 'label' => 'Retur'])
                        <span class="w-28 text-right text-slate-600 tabular-nums" x-text="format(returnValue(line))"></span>
                    </div>
                </template>
            </div>
            <div class="mt-2.5 flex flex-wrap items-center gap-2">
                <select name="reason" aria-label="Alasan retur" class="input w-44">
                    @foreach ($returnReasons as $value => $label)
                        <option value="{{ $value }}" @selected(old('reason') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <input type="text" name="note" maxlength="255" placeholder="Catatan" aria-label="Catatan retur" class="input max-w-sm flex-1" />
                <button type="submit" :disabled="returnTotal() === 0" class="btn btn-primary">Retur <span x-text="format(returnTotal())"></span></button>
            </div>
            @error('items')<p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>@enderror
        </form>
    @endif

    <div class="mt-3 grid gap-2.5 lg:grid-cols-[minmax(0,1fr)_320px]">
        <div class="space-y-2.5">
        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-100 bg-slate-50/50">
                        <tr>
                            <th class="th">Produk</th>
                            <th class="th text-right">Qty</th>
                            <th class="th text-right">Diterima</th>
                            <th class="th text-right">Diretur</th>
                            <th class="th text-right">Harga beli</th>
                            <th class="th text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($purchase->items as $item)
                            <tr>
                                <td class="td font-medium text-slate-800">
                                    {{ $item->product_name }}
                                    @if ($item->expires_at)
                                        <span class="block text-[11px] font-normal text-slate-500">Kedaluwarsa {{ $item->expires_at->format('d/m/Y') }}</span>
                                    @endif
                                </td>
                                <td class="td text-right tabular-nums">{{ $item->qtyLabel($item->qty) }}</td>
                                <td class="td text-right tabular-nums {{ $item->outstandingQty() > 0 ? 'text-amber-700' : 'text-emerald-700' }}">@angka($item->received_qty)</td>
                                <td class="td text-right tabular-nums text-slate-500">{{ $item->returned_qty ?: '—' }}</td>
                                <td class="td text-right tabular-nums">
                                    @rupiah($item->unitCost())
                                    @if ($item->unit_name)
                                        <span class="text-slate-400">/{{ $item->unit_name }}</span>
                                    @endif
                                </td>
                                <td class="td text-right tabular-nums">@rupiah($item->subtotal)</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="border-t border-slate-200">
                        <tr>
                            <td colspan="5" class="td text-right font-semibold text-slate-700">Total</td>
                            <td class="td text-right font-semibold text-slate-900 tabular-nums">@rupiah($purchase->total)</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        @if ($purchase->receipts->isNotEmpty())
            <div class="card">
                <div class="card-head"><h2 class="card-title">Penerimaan Barang</h2></div>
                <ul class="divide-y divide-slate-100 text-xs">
                    @foreach ($purchase->receipts as $receipt)
                        <li class="px-3.5 py-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-mono text-[11px] font-semibold text-emerald-700">{{ $receipt->code }}</span>
                                <span class="text-[11px] text-slate-500">
                                    @waktu($receipt->created_at, 'd/m/Y H:i') · {{ $receipt->user?->name }} ·
                                    <a href="{{ route('purchases.receipts.print', [$purchase, $receipt]) }}" target="_blank" rel="noopener" class="font-semibold text-cyan-600">Cetak</a>
                                </span>
                            </div>
                            <p class="mt-0.5 text-slate-600">{{ $receipt->items->map(fn ($line) => $line->purchaseItem->product_name.' ×'.$line->purchaseItem->qtyLabel($line->qty).($line->expires_at ? ' (ED '.$line->expires_at->format('d/m/Y').')' : ''))->implode(', ') }}</p>
                            @if ($receipt->note)
                                <p class="text-[11px] text-slate-400">{{ $receipt->note }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($purchase->returns->isNotEmpty())
            <div class="card">
                <div class="card-head"><h2 class="card-title">Retur ke Supplier</h2></div>
                <ul class="divide-y divide-slate-100 text-xs">
                    @foreach ($purchase->returns as $return)
                        <li class="px-3.5 py-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-mono text-[11px] font-semibold text-amber-700">{{ $return->code }}</span>
                                <span class="font-semibold text-slate-800 tabular-nums">- @rupiah($return->total)</span>
                            </div>
                            <p class="mt-0.5 text-slate-600">{{ $return->items->map(fn ($line) => $line->product_name.' ×'.$line->purchaseItem->qtyLabel($line->qty))->implode(', ') }}</p>
                            <p class="text-[11px] text-slate-400">
                                {{ $return->reasonLabel() }} · @waktu($return->created_at, 'd/m/Y H:i') · {{ $return->user?->name }}{{ $return->note ? ' · '.$return->note : '' }} ·
                                <a href="{{ route('purchases.returns.print', [$purchase, $return]) }}" target="_blank" rel="noopener" class="font-semibold text-cyan-600">Cetak</a>
                            </p>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
        </div>

        <div class="space-y-2.5">
            <div class="card p-3.5 text-xs">
                <div class="flex justify-between"><span class="text-slate-500">Total</span><span class="font-semibold tabular-nums">@rupiah($purchase->total)</span></div>
                @if ($purchase->returned_total > 0)
                    <div class="mt-1 flex justify-between"><span class="text-slate-500">Retur ke supplier</span><span class="font-semibold text-amber-700 tabular-nums">- @rupiah($purchase->returned_total)</span></div>
                @endif
                <div class="mt-1 flex justify-between"><span class="text-slate-500">Dibayar</span><span class="font-semibold text-emerald-700 tabular-nums">@rupiah($purchase->paid_amount)</span></div>
                <div class="mt-1 flex justify-between border-t border-dashed border-slate-200 pt-1">
                    <span class="text-slate-500">Sisa hutang</span>
                    <span class="font-bold {{ $purchase->outstanding() > 0 ? 'text-rose-600' : 'text-slate-400' }} tabular-nums">@rupiah($purchase->outstanding())</span>
                </div>
                @if ($refunding)
                    <div class="mt-1 flex justify-between"><span class="text-slate-500">Kelebihan bayar (tagih ke supplier)</span><span class="font-bold text-emerald-700 tabular-nums">@rupiah($purchase->overpaid())</span></div>
                @endif
                @if ($purchase->due_date)
                    <p class="mt-1 text-[11px] {{ $purchase->isOverdue() ? 'font-semibold text-rose-600' : 'text-slate-400' }}">
                        Jatuh tempo {{ $purchase->due_date->format('d/m/Y') }}{{ $purchase->isOverdue() ? ' (terlambat)' : '' }}
                    </p>
                @endif
            </div>

            @if ($due > 0)
                <div class="card">
                    <div class="card-head"><h2 class="card-title">{{ $refunding ? 'Catat Uang Kembali' : 'Catat Pembayaran' }}</h2></div>
                    <form method="POST" action="{{ $refunding ? route('purchases.refunds.store', $purchase) : route('purchases.payments.store', $purchase) }}" class="space-y-2 p-3.5">
                        @csrf
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label for="amount" class="label">Jumlah (Rp)</label>
                                <input id="amount" type="text" inputmode="numeric" x-number name="amount" value="{{ old('amount', $due) }}" required class="input tabular-nums" />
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
                            <p class="mt-1 text-[11px] text-slate-400">{{ $refunding ? 'Uang tunai masuk lagi ke laci kasir.' : 'Pembayaran tunai ikut mengurangi kas di tutup kasir.' }}</p>
                        </div>
                        <input type="text" name="note" value="{{ old('note') }}" maxlength="255" placeholder="Catatan (opsional)" aria-label="Catatan" class="input" />
                        @error('amount')<p class="text-[11px] text-rose-600">{{ $message }}</p>@enderror
                        <button type="submit" class="btn btn-primary w-full"><x-icon name="banknotes" /> {{ $refunding ? 'Simpan Uang Kembali' : 'Simpan Pembayaran' }}</button>
                    </form>
                </div>
            @endif

            <div class="card">
                <div class="card-head"><h2 class="card-title">Riwayat Pembayaran</h2></div>
                <div class="divide-y divide-slate-100 text-xs">
                    @forelse ($purchase->payments as $payment)
                        <div class="flex items-start justify-between gap-2 px-3.5 py-2">
                            <div>
                                <p class="font-medium text-slate-700">{{ $payment->paid_at->format('d/m/Y') }} · {{ $payment->methodLabel() }}{{ $payment->amount < 0 ? ' · uang kembali' : '' }}</p>
                                <p class="text-[11px] text-slate-400">{{ $payment->user?->name }}{{ $payment->note ? ' · '.$payment->note : '' }}</p>
                            </div>
                            <span class="font-semibold {{ $payment->amount < 0 ? 'text-amber-700' : 'text-emerald-700' }} tabular-nums">@rupiah($payment->amount)</span>
                        </div>
                    @empty
                        <p class="px-3.5 py-6 text-center text-xs text-slate-400"><x-icon name="banknotes" class="mx-auto mb-1.5 block h-5 w-5 text-slate-300" />Belum ada pembayaran.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
</x-app-layout>
