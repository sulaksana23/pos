<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Label {{ $number }}</title>
    <style id="page-size"></style>
    <style>
        body { margin: 0; padding: 20px; background: #f1f5f9; color: #0f172a; font-family: Arial, sans-serif; }
        .bar { display: flex; flex-wrap: wrap; justify-content: center; align-items: center; gap: 10px; margin-bottom: 16px; font-size: 13px; }
        .bar select, .bar button { height: 36px; padding: 0 12px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; font-size: 13px; }
        .bar button { border-color: #0891b2; background: #0891b2; color: #fff; font-weight: 600; }
        .label { box-sizing: border-box; display: flex; flex-direction: column; width: var(--w); height: var(--h); margin: 0 auto 12px; padding: 2mm 2.5mm; overflow: hidden; background: #fff; box-shadow: 0 1px 4px rgba(15, 23, 42, .2); line-height: 1.2; }
        .row { display: flex; justify-content: space-between; gap: 1mm; font-size: 7pt; color: #334155; }
        .row span:first-child { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .row span:last-child { flex-shrink: 0; }
        .label p { margin: 0; font-size: 8pt; }
        .label .name { margin-top: 1mm; font-size: 11pt; font-weight: 700; }
        .label .row:last-child { margin-top: auto; }
        @media print {
            body { padding: 0; background: #fff; }
            .bar { display: none; }
            .label { margin: 0; box-shadow: none; break-after: page; }
        }
    </style>
</head>
<body>
    <div class="bar">
        <label>Ukuran label
            <select id="size">
                <option value="58x40">58 × 40 mm</option>
                <option value="50x30">50 × 30 mm</option>
                <option value="40x30">40 × 30 mm</option>
            </select>
        </label>
        <button type="button" onclick="window.print()">Cetak {{ count($labels) }} label</button>
    </div>
    @forelse ($labels as $label)
        <div class="label">
            <div class="row"><span>{{ $storeName }}</span><span>{{ $label['number'] }}/{{ $total }}</span></div>
            <p class="name">{{ $label['name'] }}</p>
            @if ($label['options'] !== '')<p>{{ $label['options'] }}</p>@endif
            @if ($label['note'] !== '')<p><em>“{{ $label['note'] }}”</em></p>@endif
            <div class="row"><span>{{ $orderLabel }}</span><span>{{ substr($number, -4) }} · {{ $time }}</span></div>
        </div>
    @empty
        <p style="text-align: center">Tidak ada barang untuk dilabeli.</p>
    @endforelse
    <script>
        const size = document.getElementById('size');
        const apply = () => {
            const [width, height] = size.value.split('x');
            document.body.style.setProperty('--w', width + 'mm');
            document.body.style.setProperty('--h', height + 'mm');
            document.getElementById('page-size').textContent = `@@page { size: ${width}mm ${height}mm; margin: 0; }`;
        };
        const saved = localStorage.getItem('pos-label-size');
        if ([...size.options].some((option) => option.value === saved)) size.value = saved;
        size.addEventListener('change', () => { localStorage.setItem('pos-label-size', size.value); apply(); });
        apply();
        window.addEventListener('load', () => setTimeout(() => window.print(), 400));
    </script>
</body>
</html>
