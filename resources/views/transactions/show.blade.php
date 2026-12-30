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
                <p class="mt-0.5 text-xs text-slate-500">
                    @waktu($transaction->created_at, 'l, d F Y · H:i')
                    <span class="text-slate-300">·</span>
                    <span class="font-medium text-slate-600">{{ $transaction->orderLabel() }}</span>
                    @if (filled($transaction->order_note))
                        <span class="text-slate-300">·</span>
                        <span>{{ $transaction->order_note }}</span>
                    @endif
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
        @if (\App\Models\Setting::printerEnabled())
            <form method="POST" action="{{ route('transactions.print-thermal', $transaction) }}">
                @csrf
                <button type="submit" class="btn btn-ghost"><x-icon name="printer" class="h-3.5 w-3.5" /> Cetak ke Printer</button>
            </form>
        @endif
        <a href="{{ route('transactions.labels', $transaction) }}" target="_blank" rel="noopener" class="btn btn-ghost"><x-icon name="tag" class="h-3.5 w-3.5" /> Label</a>
        @unless ($transaction->isVoided())
            <a href="{{ \App\Support\WhatsApp::receipt($transaction) }}" target="_blank" rel="noopener" class="btn btn-ghost text-emerald-700">Kirim WA</a>
        @endunless
        <a href="{{ route('transactions.receipt', $transaction) }}" target="_blank" rel="noopener" class="btn btn-primary">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" class="h-3.5 w-3.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0 .229 2.523a1.125 1.125 0 0 1-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0 0 21 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 0 0-1.913-.247M6.34 18H5.25A2.25 2.25 0 0 1 3 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 0 1 1.913-.247m10.5 0a48.536 48.536 0 0 0-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5Zm-3 0h.008v.008H15V10.5Z" />
            </svg>
            Cetak Struk
        </a>
        </div>
    </div>

    @if ($transaction->isVoided())
        <div class="mt-3 flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-3 text-xs text-rose-800">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="mt-0.5 h-4 w-4 shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
            </svg>
            <div>
                <p class="font-semibold">Transaksi dibatalkan</p>
                <p class="mt-0.5 text-rose-700">
                    @waktu($transaction->voided_at, 'd F Y · H:i')
                    @if ($transaction->voidedBy) · oleh {{ $transaction->voidedBy->name }} @endif
                    — {{ $transaction->void_reason }}
                </p>
                <p class="mt-0.5 text-[11px] text-rose-600">Stok produk sudah dikembalikan dan transaksi ini tidak dihitung di omzet/laporan.</p>
            </div>
        </div>
    @endif

    @if ($transaction->exchangeOf)
        <div class="mt-3 rounded-xl border border-cyan-200 bg-cyan-50 px-3.5 py-2.5 text-xs text-cyan-800">
            <p class="font-semibold">Transaksi tukar barang</p>
            <p class="mt-0.5 text-cyan-700">
                Transaksi pengganti dari
                <a href="{{ route('transactions.show', $transaction->exchangeOf) }}" class="font-mono font-semibold underline decoration-cyan-300 underline-offset-2 hover:text-cyan-900">{{ $transaction->exchangeOf->receipt_no }}</a>.
            </p>
        </div>
    @endif

    @if ($transaction->exchanges->isNotEmpty())
        <div class="mt-3 flex flex-wrap items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs text-slate-600">
            <span class="font-semibold text-slate-700">Sudah ditukar ke:</span>
            @foreach ($transaction->exchanges as $exchange)
                <a href="{{ route('transactions.show', $exchange) }}" class="rounded-full border border-cyan-200 bg-cyan-50 px-2 py-0.5 font-mono text-[11px] font-semibold text-cyan-700 hover:bg-cyan-100">{{ $exchange->receipt_no }}</a>
            @endforeach
        </div>
    @endif

    <div class="mt-3 grid items-start gap-2.5 lg:grid-cols-[minmax(0,1fr)_300px]">
        <div class="card overflow-hidden">
            <div class="card-head">
                <h2 class="card-title flex items-center gap-1.5"><x-icon name="shopping-cart" class="h-4 w-4 shrink-0 text-slate-400" /> Rincian Item</h2>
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
                                    @if ($item->modifiers)
                                        <span class="mt-0.5 block text-[10px] font-normal text-cyan-700">{{ $item->modifierSummary() }}</span>
                                    @endif
                                    @if ($item->discount > 0)
                                        <span class="mt-0.5 block text-[10px] font-normal text-rose-500 tabular-nums">{{ $item->promotion ? 'Promo '.$item->promotion : 'Diskon item' }} - @rupiah($item->discount)</span>
                                    @endif
                                    @if (filled($item->note))
                                        <span class="mt-0.5 block text-[10px] font-normal text-slate-500">Catatan: {{ $item->note }}</span>
                                    @endif
                                </td>
                                <td class="td text-right tabular-nums">@rupiah($item->price)</td>
                                <td class="td text-center tabular-nums">{{ $item->qty }}</td>
                                <td class="td text-center tabular-nums {{ ($returnedQty[$item->id] ?? 0) > 0 ? 'font-semibold text-amber-600' : 'text-slate-300' }}">
                                    {{ $returnedQty[$item->id] ?? 0 }}
                                </td>
                                <td class="td text-right font-semibold text-slate-800 tabular-nums">@rupiah($item->subtotal)</td>
                                @if (auth()->user()->isAdmin())
                                    <td class="td text-right tabular-nums text-emerald-700">@rupiah($item->netSubtotal() - $item->cost * $item->qty)</td>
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
                    <h2 class="card-title flex items-center gap-1.5"><x-icon name="banknotes" class="h-4 w-4 shrink-0 text-slate-400" /> Pembayaran</h2>
                </div>
                <dl class="space-y-1.5 p-3.5 text-xs">
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Kasir</dt>
                        <dd class="font-medium text-slate-800">{{ $transaction->user->name ?? '—' }}</dd>
                    </div>
                    @if ($transaction->customer)
                        <div class="flex justify-between">
                            <dt class="text-slate-500">Pelanggan</dt>
                            <dd class="font-medium"><a href="{{ route('customers.show', $transaction->customer) }}" class="text-cyan-700 hover:text-cyan-800">{{ $transaction->customer->name }}</a></dd>
                        </div>
                    @endif
                    @if ($transaction->voucher_code)
                        <div class="flex justify-between">
                            <dt class="text-slate-500">Voucher</dt>
                            <dd class="font-medium text-violet-700"><span class="font-mono">{{ $transaction->voucher_code }}</span> · @rupiah($transaction->voucher_discount)</dd>
                        </div>
                    @endif
                    @if ($transaction->points_earned > 0 || $transaction->points_redeemed > 0)
                        <div class="flex justify-between">
                            <dt class="text-slate-500">Poin</dt>
                            <dd class="font-medium text-slate-800 tabular-nums">
                                @if ($transaction->points_earned > 0)<span class="text-emerald-600">+{{ $transaction->points_earned }}</span>@endif
                                @if ($transaction->points_redeemed > 0)<span class="ml-1 text-rose-600">-{{ $transaction->points_redeemed }} (@rupiah($transaction->points_discount))</span>@endif
                            </dd>
                        </div>
                    @endif
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Waktu</dt>
                        <dd class="font-medium text-slate-800 tabular-nums">@waktu($transaction->created_at, 'd/m/Y H:i')</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Metode</dt>
                        <dd class="font-medium text-slate-800">{{ $transaction->paymentMethodLabel() }}</dd>
                    </div>
                    <div class="border-t border-dashed border-slate-200 pt-1.5"></div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500">Subtotal</dt>
                        <dd class="font-medium text-slate-800 tabular-nums">@rupiah($transaction->subtotal)</dd>
                    </div>
                    @if ($transaction->shownDiscount() > 0)
                        <div class="flex justify-between">
                            <dt class="text-slate-500">Diskon</dt>
                            <dd class="font-medium text-rose-600 tabular-nums">- @rupiah($transaction->shownDiscount())</dd>
                        </div>
                    @endif
                    @if ($transaction->rounding() > 0)
                        <div class="flex justify-between">
                            <dt class="text-slate-500">Pembulatan</dt>
                            <dd class="font-medium text-slate-800 tabular-nums">- @rupiah($transaction->rounding())</dd>
                        </div>
                    @endif
                    @if ($transaction->tax > 0)
                        <div class="flex justify-between">
                            <dt class="text-slate-500">PPN {{ rtrim(rtrim(number_format($transaction->tax_rate, 2, ',', '.'), '0'), ',') }}%</dt>
                            <dd class="font-medium text-slate-800 tabular-nums">@rupiah($transaction->tax)</dd>
                        </div>
                    @endif
                    <div class="flex justify-between border-t border-slate-100 pt-1">
                        <dt class="text-slate-500">Total</dt>
                        <dd class="font-semibold text-slate-900 tabular-nums">@rupiah($transaction->total)</dd>
                    </div>
                    @if ($transaction->payments->count() > 1)
                        @foreach ($transaction->payments as $payment)
                            <div class="flex justify-between">
                                <dt class="text-slate-500">{{ $payment->methodLabel() }}</dt>
                                <dd class="font-medium text-slate-800 tabular-nums">@rupiah($payment->amount)</dd>
                            </div>
                        @endforeach
                        @if ($transaction->change > 0)
                            <div class="flex justify-between">
                                <dt class="text-slate-500">Kembalian</dt>
                                <dd class="font-semibold text-emerald-700 tabular-nums">@rupiah($transaction->change)</dd>
                            </div>
                        @endif
                    @else
                        <div class="flex justify-between">
                            <dt class="text-slate-500">{{ $transaction->payment_method === 'cash' ? 'Tunai' : 'Dibayar' }}</dt>
                            <dd class="font-medium text-slate-800 tabular-nums">@rupiah($transaction->cash)</dd>
                        </div>
                        @if ($transaction->payment_method === 'cash')
                            <div class="flex justify-between">
                                <dt class="text-slate-500">Kembalian</dt>
                                <dd class="font-semibold text-emerald-700 tabular-nums">@rupiah($transaction->change)</dd>
                            </div>
                        @endif
                    @endif
                    @if ($returnedTotal > 0)
                        <div class="border-t border-dashed border-slate-200 pt-1.5"></div>
                        <div class="flex justify-between text-amber-700">
                            <dt>Sudah diretur</dt>
                            <dd class="font-semibold tabular-nums">- @rupiah($returnedTotal)</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">Sisa bersih</dt>
                            <dd class="font-semibold text-slate-900 tabular-nums">@rupiah(max(0, $transaction->total - $returnedTotal))</dd>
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
                            <button type="submit" class="btn w-full btn-danger">
                                <x-icon name="trash" /> Batalkan Transaksi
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
                <h2 class="card-title flex items-center gap-1.5"><x-icon name="arrow-uturn-left" class="h-4 w-4 shrink-0 text-slate-400" /> Retur Barang</h2>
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
                                    <td class="td text-right tabular-nums">@rupiah($item->price)</td>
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
                    <button type="submit" class="btn btn-primary"><x-icon name="arrow-uturn-left" /> Proses Retur</button>
                </div>
                @error('items')<p class="mt-2 text-[11px] font-medium text-rose-600">{{ $message }}</p>@enderror
                @error('reason')<p class="mt-2 text-[11px] font-medium text-rose-600">{{ $message }}</p>@enderror
            </form>
        </div>
    @endif

    {{-- Form tukar barang (admin) --}}
    @if (auth()->user()->isAdmin() && ! $transaction->isVoided() && $hasRemaining && $exchangeProducts->isNotEmpty())
        <div class="card mt-2.5 overflow-hidden" x-data="exchangeForm()">
            <div class="card-head">
                <h2 class="card-title flex items-center gap-1.5"><x-icon name="arrows-right-left" class="h-4 w-4 shrink-0 text-slate-400" /> Tukar Barang</h2>
                <span class="badge badge-cyan">Retur + transaksi baru</span>
            </div>
            <form method="POST" action="{{ route('transactions.exchange', $transaction) }}" class="p-3.5"
                  onsubmit="return confirm('Proses tukar barang? Barang lama diretur dan transaksi pengganti dibuat.')">
                @csrf

                <p class="text-[11px] text-slate-500">
                    Pilih barang lama yang dikembalikan, lalu tambahkan barang pengganti. Retur dicatat dan transaksi pengganti dibuat sekaligus.
                </p>

                <div class="mt-2 overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-slate-100 bg-slate-50/50">
                            <tr>
                                <th class="th">Barang dikembalikan</th>
                                <th class="th text-right">Harga</th>
                                <th class="th text-center">Sisa bisa diretur</th>
                                <th class="th w-28 text-center">Qty tukar</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-600">
                            @foreach ($transaction->items as $item)
                                @continue($remainingQty[$item->id] <= 0)
                                <tr>
                                    <td class="td font-medium text-slate-800">{{ $item->product_name }}</td>
                                    <td class="td text-right tabular-nums">@rupiah($item->price)</td>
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

                <div class="mt-3">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Barang pengganti</p>
                        <button type="button" @click="addRow()" class="btn btn-ghost btn-sm"><x-icon name="plus" /> Baris</button>
                    </div>
                    <div class="mt-1.5 space-y-1.5">
                        <template x-for="(row, index) in rows" :key="index">
                            <div>
                            <div class="flex items-center gap-1.5">
                                <select x-model="row.product_id" @change="row.options = {}" :name="`replacement[${index}][product_id]`" required
                                        class="input h-8 min-w-0 flex-1 text-xs">
                                    <option value="">— Pilih produk pengganti —</option>
                                    <template x-for="product in products" :key="product.id">
                                        <option :value="product.id" x-text="`${product.name} — Rp ${numberFormat(product.price)} (stok ${numberFormat(product.stock)})`"></option>
                                    </template>
                                </select>
                                <input type="number" x-model.number="row.qty" :name="`replacement[${index}][qty]`" min="1" max="999" step="1" required
                                       class="input h-8 w-16 text-center tabular-nums" />
                                <button type="button" @click="removeRow(index)" x-show="rows.length > 1"
                                        class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-rose-50 hover:text-rose-600"><x-icon name="x-mark" class="h-4 w-4" /></button>
                            </div>
                            <template x-for="group in groups(row)" :key="row.product_id + '-' + group.id">
                                <fieldset class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 pl-2 text-[11px] text-slate-600">
                                    <legend class="float-left mr-1 font-semibold" x-text="group.name + (group.is_required ? ' *' : '')"></legend>
                                    <template x-for="option in group.options" :key="option.id">
                                        <label class="flex items-center gap-1">
                                            <input :type="group.is_multiple ? 'checkbox' : 'radio'" :name="`pilihan-${index}-${group.id}`" :value="option.id"
                                                   :required="group.is_required && (row.options[group.id] || []).length === 0"
                                                   :checked="(row.options[group.id] || []).includes(option.id)"
                                                   @change="pick(row, group, option, $event.target.checked)" />
                                            <span x-text="option.name + (option.price > 0 ? ` (+Rp ${numberFormat(option.price)})` : '')"></span>
                                        </label>
                                    </template>
                                </fieldset>
                            </template>
                            <template x-for="id in Object.values(row.options).flat()" :key="id">
                                <input type="hidden" :name="`replacement[${index}][modifier_ids][]`" :value="id" />
                            </template>
                            </div>
                        </template>
                    </div>
                    <p class="mt-1.5 text-right text-[11px] text-slate-500">
                        Total pengganti: <span class="font-semibold text-slate-800 tabular-nums" x-text="'Rp ' + numberFormat(total())"></span>
                    </p>
                </div>

                <div class="mt-2 grid gap-2 sm:grid-cols-3">
                    <div class="sm:col-span-2">
                        <label for="exchange-reason" class="label">Alasan tukar <span class="text-rose-500">*</span></label>
                        <input id="exchange-reason" type="text" name="reason" required maxlength="255" value="{{ old('reason') }}"
                               placeholder="mis. pelanggan tukar ukuran / varian" class="input" />
                    </div>
                    <div>
                        <label for="exchange-method" class="label">Pembayaran pengganti</label>
                        <select id="exchange-method" name="payment_method" x-model="paymentMethod" class="input">
                            <option value="cash">Tunai</option>
                            <option value="qris">QRIS</option>
                            <option value="transfer">Transfer</option>
                            <option value="card">Kartu</option>
                        </select>
                    </div>
                </div>

                <div class="mt-2 flex flex-wrap items-end gap-2" x-show="paymentMethod === 'cash'">
                    <div class="w-56">
                        <label for="exchange-cash" class="label">Uang tunai diterima (Rp)</label>
                        <input id="exchange-cash" type="text" inputmode="numeric" x-number name="cash" x-model.number="cashInput"
                               class="input tabular-nums" />
                    </div>
                    <button type="button" @click="cashInput = total()" class="btn btn-ghost btn-sm"><x-icon name="banknotes" /> Isi pas</button>
                </div>

                <div class="mt-3 flex flex-wrap items-center justify-end gap-2">
                    <button type="submit" class="btn btn-primary"><x-icon name="arrows-right-left" /> Proses Tukar Barang</button>
                </div>

                @error('items')<p class="mt-2 text-[11px] font-medium text-rose-600">{{ $message }}</p>@enderror
                @error('reason')<p class="mt-2 text-[11px] font-medium text-rose-600">{{ $message }}</p>@enderror
                @error('cash')<p class="mt-2 text-[11px] font-medium text-rose-600">{{ $message }}</p>@enderror
                @error('exchange')<p class="mt-2 text-[11px] font-medium text-rose-600">{{ $message }}</p>@enderror
                @error('replacement')<p class="mt-2 text-[11px] font-medium text-rose-600">{{ $message }}</p>@enderror
                @error('replacement.*')<p class="mt-2 text-[11px] font-medium text-rose-600">{{ $message }}</p>@enderror
            </form>
        </div>

        <script>
            function exchangeForm() {
                return {
                    products: @json($exchangeProducts),
                    rows: [{ product_id: '', qty: 1, options: {} }],
                    paymentMethod: 'cash',
                    cashInput: {{ (int) old('cash', 0) }},

                    addRow() {
                        this.rows.push({ product_id: '', qty: 1, options: {} });
                    },

                    groups(row) {
                        return this.products.find(p => p.id === Number(row.product_id))?.modifier_groups || [];
                    },

                    pick(row, group, option, checked) {
                        const others = group.is_multiple ? (row.options[group.id] || []).filter(id => id !== option.id) : [];
                        row.options = { ...row.options, [group.id]: checked ? [...others, option.id] : others };
                    },

                    removeRow(index) {
                        if (this.rows.length > 1) this.rows.splice(index, 1);
                    },

                    total() {
                        return this.rows.reduce((sum, row) => {
                            const product = this.products.find(p => p.id === Number(row.product_id));
                            const extra = this.groups(row).flatMap(group => group.options)
                                .filter(option => Object.values(row.options).flat().includes(option.id))
                                .reduce((total, option) => total + option.price, 0);
                            return sum + (product ? (product.price + extra) * (Number(row.qty) || 0) : 0);
                        }, 0);
                    },

                    numberFormat(value) {
                        return Number(value || 0).toLocaleString('id-ID');
                    },
                };
            }
        </script>
    @endif

    {{-- Riwayat retur --}}
    @if ($transaction->returns->isNotEmpty())
        <div class="card mt-2.5 overflow-hidden">
            <div class="card-head">
                <h2 class="card-title flex items-center gap-1.5"><x-icon name="clipboard" class="h-4 w-4 shrink-0 text-slate-400" /> Riwayat Retur</h2>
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
                                <td class="td whitespace-nowrap tabular-nums">@waktu($return->created_at, 'd/m/Y H:i')</td>
                                <td class="td">{{ $return->user->name ?? '—' }}</td>
                                <td class="td">
                                    @foreach ($return->items as $returnItem)
                                        <span class="inline-block">{{ $returnItem->product_name }} &times;{{ $returnItem->qty }}</span>@if (! $loop->last)<span class="text-slate-300">, </span>@endif
                                    @endforeach
                                </td>
                                <td class="td text-slate-500">{{ $return->reason }}</td>
                                <td class="td text-right font-semibold text-amber-700 tabular-nums">
                                    @rupiah($return->refund_total)
                                    @if ($return->points_deducted > 0)<span class="block text-[10px] font-normal text-slate-500">Poin ditarik {{ $return->points_deducted }}</span>@endif
                                    @if ($return->points_restored > 0)<span class="block text-[10px] font-normal text-slate-500">Poin kembali {{ $return->points_restored }}</span>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</x-app-layout>
