<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Struk {{ $transaction->receipt_no }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #f1f5f9;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, "Liberation Mono", monospace;
            color: #0f172a;
            font-size: 12px;
            line-height: 1.45;
        }
        .toolbar {
            display: flex;
            justify-content: center;
            gap: 8px;
            padding: 14px;
        }
        /* Halaman cetak tanpa Tailwind: ukuran ikon diatur manual. */
        .toolbar svg { width: 14px; height: 14px; flex-shrink: 0; }
        .toolbar button, .toolbar a {
            gap: 6px;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            height: 34px;
            padding: 0 14px;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
            background: #fff;
            color: #334155;
            font-family: inherit;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
        }
        .toolbar button.primary {
            background: #0891b2;
            border-color: #0891b2;
            color: #fff;
        }
        .paper {
            width: 80mm;
            max-width: 100%;
            margin: 0 auto 24px;
            padding: 14px 12px 18px;
            background: #fff;
            box-shadow: 0 1px 3px rgba(15, 23, 42, .1);
        }
        .center { text-align: center; }
        .store { font-size: 14px; font-weight: 700; letter-spacing: .02em; }
        .muted { color: #64748b; font-size: 11px; }
        .dashed { border: 0; border-top: 1px dashed #cbd5e1; margin: 8px 0; }
        .meta { display: flex; justify-content: space-between; font-size: 11px; color: #475569; }
        table { width: 100%; border-collapse: collapse; font-size: 11px; }
        td { padding: 3px 0; vertical-align: top; }
        .right { text-align: right; white-space: nowrap; }
        .item-name { font-weight: 600; }
        .item-detail { color: #64748b; font-size: 10px; }
        .totals { font-size: 11px; }
        .totals .row { display: flex; justify-content: space-between; padding: 2px 0; }
        .totals .grand { font-size: 13px; font-weight: 700; }
        .totals .change { font-weight: 700; }
        .foot { margin-top: 10px; font-size: 10px; color: #64748b; text-align: center; }
        .void-mark {
            margin: 10px 0 2px;
            padding: 6px 8px;
            border: 2px solid #e11d48;
            border-radius: 6px;
            color: #be123c;
            font-size: 15px;
            font-weight: 800;
            letter-spacing: .16em;
            text-align: center;
        }
        .void-note { margin-top: 4px; font-size: 10px; color: #be123c; text-align: center; }
        .toolbar form { margin: 0; }
        .flash { max-width: 80mm; margin: 0 auto 10px; padding: 8px 10px; border-radius: 8px; background: #ecfdf5; color: #047857; font-size: 11px; text-align: center; }
        .flash-error { background: #fff1f2; color: #be123c; }
        @media print { .flash { display: none; } }
        @media print {
            @page { margin: 0; width: 80mm; }
            body { background: #fff; }
            .toolbar { display: none; }
            .paper { margin: 0; box-shadow: none; width: 80mm; padding: 6px 4px; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ route('transactions.show', $transaction) }}"><x-icon name="arrow-left" class="inline h-3 w-3" /> Kembali</a>
        <button type="button" class="primary" onclick="window.print()"><x-icon name="printer" class="inline h-3 w-3" /> Cetak Struk</button>
        @if (\App\Models\Setting::printerEnabled())
            <form method="POST" action="{{ route('transactions.print-thermal', $transaction) }}">
                @csrf
                <button type="submit"><x-icon name="printer" class="inline h-3 w-3" /> Cetak ke Printer</button>
            </form>
        @endif
    </div>

    @if (session('success') || session('error'))
        <div class="flash {{ session('error') ? 'flash-error' : '' }}">{{ session('error') ?? session('success') }}</div>
    @endif

    @php
        $storeName = \App\Models\Setting::storeName();
        $storeAddress = \App\Models\Branch::currentAddress();
        $storePhone = \App\Models\Branch::currentPhone();
        $receiptFooter = (string) \App\Models\Setting::get('receipt_footer', 'Terima kasih sudah berbelanja!');
    @endphp
    <div class="paper">
        <div class="center">
            <div class="store">{{ $storeName }}</div>
            @if ($storeAddress !== '')
                <div class="muted">{{ $storeAddress }}</div>
            @endif
            @if ($storePhone !== '')
                <div class="muted">{{ $storePhone }}</div>
            @endif
            <div class="muted">Struk Pembayaran</div>
        </div>

        <hr class="dashed">

        <div class="meta"><span>No. Struk</span><span>{{ $transaction->receipt_no }}</span></div>
        <div class="meta"><span>Tanggal</span><span>@waktu($transaction->created_at, 'd/m/Y H:i')</span></div>
        <div class="meta"><span>Kasir</span><span>{{ $transaction->user->name ?? '—' }}</span></div>
        <div class="meta"><span>Metode</span><span>{{ $transaction->paymentMethodLabel() }}</span></div>
        <div class="meta"><span>Tipe</span><span>{{ $transaction->orderLabel() }}</span></div>
        @if (filled($transaction->order_note))
            <div class="meta"><span>Catatan</span><span>{{ $transaction->order_note }}</span></div>
        @endif
        @if ($transaction->exchangeOf)
            <div class="meta"><span>Tukar dari</span><span>{{ $transaction->exchangeOf->receipt_no }}</span></div>
        @endif

        @if ($transaction->isVoided())
            <div class="void-mark">DIBATALKAN</div>
            <div class="void-note">
                @waktu($transaction->voided_at, 'd/m/Y H:i') — {{ $transaction->void_reason }}
            </div>
        @endif

        <hr class="dashed">

        <table>
            <tbody>
                @foreach ($transaction->items as $item)
                    <tr>
                        <td>
                            <div class="item-name">{{ $item->product_name }}</div>
                            @if ($item->modifiers)
                                <div class="item-detail">+ {{ $item->modifierSummary() }}</div>
                            @endif
                            <div class="item-detail">{{ $item->qty }} x @rupiah($item->price)</div>
                            @if ($item->discount > 0)
                                <div class="item-detail">{{ $item->promotion ? 'Promo '.$item->promotion : 'Diskon item' }} - @rupiah($item->discount)</div>
                            @endif
                            @if (filled($item->note))
                                <div class="item-detail">Catatan: {{ $item->note }}</div>
                            @endif
                        </td>
                        <td class="right">@rupiah($item->subtotal)</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <hr class="dashed">

        <div class="totals">
            <div class="row"><span>Subtotal</span><span>@rupiah($transaction->subtotal)</span></div>
            @if ($transaction->shownDiscount() > 0)
                <div class="row"><span>Diskon</span><span>- @rupiah($transaction->shownDiscount())</span></div>
            @endif
            @if ($transaction->rounding() > 0)
                <div class="row"><span>Pembulatan</span><span>- @rupiah($transaction->rounding())</span></div>
            @endif
            @if ($transaction->tax > 0)
                <div class="row"><span>PPN {{ rtrim(rtrim(number_format($transaction->tax_rate, 2, ',', '.'), '0'), ',') }}%</span><span>@rupiah($transaction->tax)</span></div>
            @endif
            <div class="row grand"><span>Total</span><span>@rupiah($transaction->total)</span></div>
            @if (($returnedTotal ?? 0) > 0)
                <div class="row"><span>Retur</span><span>- @rupiah($returnedTotal)</span></div>
            @endif
            @if ($transaction->payments->count() > 1)
                @foreach ($transaction->payments as $payment)
                    <div class="row"><span>{{ $payment->methodLabel() }}</span><span>@rupiah($payment->amount)</span></div>
                @endforeach
                @if ($transaction->change > 0)
                    <div class="row change"><span>Kembalian</span><span>@rupiah($transaction->change)</span></div>
                @endif
            @else
                <div class="row"><span>{{ $transaction->paidLabel() }}</span><span>@rupiah($transaction->cash)</span></div>
                @if ($transaction->payment_method === 'cash')
                    <div class="row change"><span>Kembalian</span><span>@rupiah($transaction->change)</span></div>
                @endif
            @endif
        </div>

        @if ($transaction->voucher_code)
            <hr class="dashed">
            <div class="totals">
                <div class="row"><span>Voucher {{ $transaction->voucher_code }}</span><span>- @rupiah($transaction->voucher_discount)</span></div>
            </div>
        @endif

        @if ($transaction->customer)
            <hr class="dashed">
            <div class="totals">
                <div class="row"><span>Member</span><span>{{ $transaction->customer->name }}</span></div>
                @if ($transaction->points_redeemed > 0)
                    <div class="row"><span>Poin ditukar</span><span>{{ $transaction->points_redeemed }} (@rupiah($transaction->points_discount))</span></div>
                @endif
                @if ($transaction->points_earned > 0)
                    <div class="row"><span>Poin didapat</span><span>+{{ $transaction->points_earned }}</span></div>
                @endif
                <div class="row"><span>Saldo poin</span><span>{{ $transaction->customer->points }}</span></div>
                @if ($transaction->customer->debt > 0)
                    <div class="row"><span>Sisa kasbon</span><span>@rupiah($transaction->customer->debt)</span></div>
                @endif
            </div>
        @endif

        <hr class="dashed">

        <div class="foot">
            {{ $receiptFooter !== '' ? $receiptFooter : 'Terima kasih sudah berbelanja!' }}<br>
            Barang yang sudah dibeli tidak dapat ditukar tanpa struk.
        </div>
    </div>
</body>
</html>
