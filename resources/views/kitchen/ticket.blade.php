<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tiket Dapur {{ $ticket->ticket_no }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #f1f5f9;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, "Liberation Mono", monospace;
            color: #0f172a;
            font-size: 13px;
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
        .title { font-size: 16px; font-weight: 800; letter-spacing: .12em; }
        .muted { color: #64748b; font-size: 11px; }
        .dashed { border: 0; border-top: 1px dashed #cbd5e1; margin: 8px 0; }
        .meta { display: flex; justify-content: space-between; font-size: 11px; color: #475569; }
        .big { font-size: 15px; font-weight: 700; }
        .item { padding: 5px 0; border-bottom: 1px dotted #e2e8f0; }
        .item:last-child { border-bottom: 0; }
        .item-qty { font-weight: 800; font-size: 14px; }
        .item-name { font-weight: 600; font-size: 13px; }
        .item-modifiers { margin-top: 2px; font-size: 12px; font-weight: 700; }
        .item-note { margin-top: 2px; padding: 2px 5px; background: #fef3c7; color: #92400e; font-size: 11px; font-weight: 600; border-radius: 4px; display: inline-block; }
        .order-note { margin-top: 8px; padding: 6px 8px; border: 1px solid #fcd34d; background: #fffbeb; color: #92400e; font-size: 11px; border-radius: 6px; }
        .foot { margin-top: 10px; font-size: 10px; color: #64748b; text-align: center; }
        .toolbar form { margin: 0; }
        .flash { max-width: 80mm; margin: 0 auto 10px; padding: 8px 10px; border-radius: 8px; background: #ecfdf5; color: #047857; font-size: 11px; text-align: center; }
        .flash-error { background: #fff1f2; color: #be123c; }
        @media print { .flash { display: none; } }
        @media print {
            @page { margin: 0; width: 80mm; }
            body { background: #fff; }
            .toolbar { display: none; }
            .paper { margin: 0; box-shadow: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ route('kitchen.index') }}"><x-icon name="arrow-left" class="inline h-3 w-3" /> Kembali</a>
        <button type="button" class="primary" onclick="window.print()"><x-icon name="printer" class="inline h-3 w-3" /> Cetak Tiket</button>
        @if (\App\Models\Setting::printerEnabled())
            <form method="POST" action="{{ route('kitchen.print-thermal', $ticket) }}">
                @csrf
                <button type="submit"><x-icon name="printer" class="inline h-3 w-3" /> Cetak ke Printer</button>
            </form>
        @endif
    </div>

    @if (session('success') || session('error'))
        <div class="flash {{ session('error') ? 'flash-error' : '' }}">{{ session('error') ?? session('success') }}</div>
    @endif

    <div class="paper">
        <div class="center">
            <div class="store">{{ \App\Models\Setting::storeName() }}</div>
            <div class="title">TIKET DAPUR</div>
            <div class="muted">Status: {{ $ticket->statusLabel() }}</div>
        </div>

        <hr class="dashed">

        <div class="meta"><span>No. Tiket</span><span>{{ $ticket->ticket_no }}</span></div>
        <div class="meta"><span>Waktu</span><span>{{ $ticket->created_at->format('d/m/Y H:i') }}</span></div>
        <div class="meta"><span>Pesanan</span><span>{{ $ticket->orderLabel() }}</span></div>
        <div class="meta"><span>Kasir</span><span>{{ $ticket->user->name ?? '—' }}</span></div>
        @if ($ticket->transaction)
            <div class="meta"><span>Struk</span><span>{{ $ticket->transaction->receipt_no }}</span></div>
        @elseif ($ticket->openBill)
            <div class="meta"><span>Pesanan</span><span>{{ $ticket->openBill->code }}</span></div>
        @endif

        <hr class="dashed">

        @foreach ($ticket->items as $item)
            <div class="item">
                <div><span class="item-qty">{{ $item->qty }}x</span> <span class="item-name">{{ $item->product_name }}</span></div>
                @if ($item->modifiers)
                    <div class="item-modifiers">+ {{ collect($item->modifiers)->pluck('name')->implode(', ') }}</div>
                @endif
                @if (filled($item->note))
                    <div class="item-note">CATATAN: {{ $item->note }}</div>
                @endif
            </div>
        @endforeach

        @if (filled($ticket->note))
            <div class="order-note">CATATAN PESANAN: {{ $ticket->note }}</div>
        @endif

        <hr class="dashed">

        <div class="center big">{{ $ticket->items->sum('qty') }} item</div>
        <div class="foot">Tiket dapur {{ $ticket->ticket_no }}</div>
    </div>
</body>
</html>
