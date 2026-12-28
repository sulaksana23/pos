@php
    $hasPrice = $rows->contains(fn (array $row) => isset($row['price']));
    $hasSubtotal = $rows->contains(fn (array $row) => isset($row['subtotal']));
    $hasExpiry = $rows->contains(fn (array $row) => isset($row['expires_at']));
    $cell = 'border border-slate-300 px-2 py-1.5';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $title }} {{ $code }}</title>
        <link rel="icon" href="/favicon.ico" sizes="any">
        @fonts
        @vite(['resources/css/app.css'])
    </head>
    <body class="min-h-screen bg-slate-100 py-6 font-sans text-slate-900 antialiased print:bg-white print:py-0" onload="setTimeout(() => window.print(), 300)">
        <div class="mx-auto mb-4 flex max-w-[210mm] justify-end gap-2 px-4 print:hidden">
            <a href="{{ route('purchases.show', $purchase) }}" class="btn btn-ghost">Kembali</a>
            <button type="button" onclick="window.print()" class="btn btn-primary"><x-icon name="printer" /> Cetak</button>
        </div>

        <div class="mx-auto max-w-[210mm] bg-white p-8 text-xs shadow print:p-0 print:shadow-none">
            <div class="flex justify-between gap-6 border-b-2 border-slate-800 pb-3">
                <div>
                    <p class="text-base font-bold">{{ \App\Models\Setting::storeName() }}</p>
                    @foreach (array_filter([\App\Models\Branch::currentAddress(), \App\Models\Branch::currentPhone()]) as $line)
                        <p>{{ $line }}</p>
                    @endforeach
                </div>
                <div class="text-right">
                    <h1 class="text-base font-bold">{{ $title }}</h1>
                    <p class="font-mono text-sm">{{ $code }}</p>
                </div>
            </div>

            <div class="mt-4 flex justify-between gap-6">
                <div>
                    <p class="text-slate-500">Supplier</p>
                    <p class="font-semibold">{{ $purchase->supplier->name }}</p>
                    @foreach (array_filter([$purchase->supplier->address, $purchase->supplier->phone]) as $line)
                        <p>{{ $line }}</p>
                    @endforeach
                </div>
                <dl class="grid h-fit grid-cols-[auto_auto] gap-x-4 gap-y-0.5">
                    @foreach ($details as $label => $value)
                        <dt class="text-slate-500">{{ $label }}</dt>
                        <dd class="text-right font-medium">{{ $value }}</dd>
                    @endforeach
                </dl>
            </div>

            <table class="mt-4 w-full border-collapse">
                <thead>
                    <tr class="bg-slate-100 text-left">
                        <th class="{{ $cell }}">Barang</th>
                        <th class="{{ $cell }} text-right">Jumlah</th>
                        @if ($hasPrice)<th class="{{ $cell }} text-right">Harga</th>@endif
                        @if ($hasExpiry)<th class="{{ $cell }}">Kedaluwarsa</th>@endif
                        @if ($hasSubtotal)<th class="{{ $cell }} text-right">Subtotal</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr class="break-inside-avoid">
                            <td class="{{ $cell }}">{{ $row['name'] }}</td>
                            <td class="{{ $cell }} text-right tabular-nums">{{ $row['qty'] }}</td>
                            @if ($hasPrice)<td class="{{ $cell }} text-right tabular-nums">@rupiah($row['price'])</td>@endif
                            @if ($hasExpiry)<td class="{{ $cell }}">{{ $row['expires_at'] ?? '-' }}</td>@endif
                            @if ($hasSubtotal)<td class="{{ $cell }} text-right tabular-nums">@rupiah($row['subtotal'])</td>@endif
                        </tr>
                    @endforeach
                </tbody>
                @if ($total !== null)
                    <tfoot>
                        <tr class="font-bold">
                            <td colspan="{{ 2 + (int) $hasPrice + (int) $hasExpiry }}" class="{{ $cell }} text-right">Total</td>
                            <td class="{{ $cell }} text-right tabular-nums">@rupiah($total)</td>
                        </tr>
                    </tfoot>
                @endif
            </table>

            @if ($note)
                <p class="mt-3">Catatan: {{ $note }}</p>
            @endif

            <div class="mt-10 grid break-inside-avoid grid-cols-2 gap-10 text-center">
                @foreach ($signatures as $name)
                    <div>
                        <p>{{ $name }}</p>
                        <div class="mx-auto mt-16 w-40 border-t border-slate-500"></div>
                    </div>
                @endforeach
            </div>
        </div>
    </body>
</html>
