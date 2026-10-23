<?php
namespace App\Filament\Widgets;

use App\Models\Warehouse;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

class StockChart extends ChartWidget
{
    protected ?string $heading = 'Distribusi Stok';
    protected static ?int $sort = 3;
    protected int | string | array $columnSpan = ['default' => 'full', 'lg' => 4];
    protected ?string $maxHeight = '280px';
    protected static bool $isDiscovered = false;

    public function getDescription(): ?string
    {
        $total = (int) Warehouse::withSum('stocks', 'quantity')->get()->sum('stocks_sum_quantity');
        return number_format($total, 0, ',', '.') . ' pcs di semua gudang';
    }

    protected function getData(): array
    {
        $warehouses = Warehouse::withSum('stocks', 'quantity')->get();
        $palette = ['#f59e0b', '#0ea5e9', '#10b981', '#8b5cf6', '#f43f5e', '#14b8a6', '#6366f1', '#84cc16'];

        return [
            'datasets' => [[
                'label' => 'Qty',
                'data' => $warehouses->pluck('stocks_sum_quantity')->map(fn ($v) => (int) $v)->all(),
                'backgroundColor' => array_slice($palette, 0, max(1, $warehouses->count())),
                'borderWidth' => 0,
                'hoverOffset' => 6,
                'spacing' => 2,
            ]],
            'labels' => $warehouses->pluck('name')->map(fn ($n) => mb_strimwidth($n, 0, 18, '…'))->all(),
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
        {
            maintainAspectRatio: false,
            cutout: '68%',
            scales: { x: { display: false }, y: { display: false } },
            plugins: {
                legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, padding: 12, font: { size: 11 } } },
                tooltip: { callbacks: { label: (ctx) => ' ' + ctx.label + ': ' + Number(ctx.parsed).toLocaleString('id-ID') + ' pcs' } },
            },
        }
        JS);
    }
}
