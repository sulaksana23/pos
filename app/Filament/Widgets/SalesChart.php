<?php
namespace App\Filament\Widgets;

use App\Models\Sale;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SalesChart extends ChartWidget
{
    // Same as Filament's chart-widget view, plus a `fi-wi-sales-chart` class for responsive height.
    protected string $view = 'filament.widgets.sales-chart';
    protected ?string $heading = 'Tren Penjualan';
    protected static ?int $sort = 2;
    protected int | string | array $columnSpan = ['default' => 'full', 'lg' => 8];
    // Height comes from CSS (.fi-wi-sales-chart) per breakpoint; a max-height alone collapses
    // the canvas to Chart.js's 150px default when maintainAspectRatio is false.
    protected ?string $maxHeight = null;
    protected static bool $isDiscovered = false;
    public ?string $filter = '7';

    protected function getFilters(): ?array
    {
        return ['7' => '7 hari', '14' => '14 hari', '30' => '30 hari'];
    }

    public function getDescription(): ?string
    {
        return 'Omzet & jumlah transaksi (paid)';
    }

    protected function getData(): array
    {
        $n = in_array($this->filter, ['7', '14', '30']) ? (int) $this->filter : 7;
        $today = Carbon::today();
        $start = $today->copy()->subDays($n - 1);

        $rows = Sale::query()
            ->where('status', 'paid')
            ->whereBetween('sold_at', [$start, $today->copy()->endOfDay()])
            ->selectRaw('DATE(sold_at) as d, COUNT(*) as trx, SUM(total) as revenue')
            ->groupBy(DB::raw('DATE(sold_at)'))
            ->get()
            ->keyBy('d');

        $days = collect(range($n - 1, 0))->map(fn ($i) => $today->copy()->subDays($i));

        return [
            'datasets' => [
                [
                    'type' => 'line',
                    'label' => 'Omzet',
                    'data' => $days->map(fn ($d) => (float) ($rows[$d->toDateString()]->revenue ?? 0))->all(),
                    'borderColor' => '#f59e0b',
                    'backgroundColor' => 'rgba(245,158,11,0.10)',
                    'fill' => true,
                    'tension' => 0.35,
                    'borderWidth' => 2.5,
                    'pointRadius' => $n > 7 ? 0 : 3,
                    'pointHoverRadius' => 5,
                    'pointBackgroundColor' => '#fff',
                    'pointBorderColor' => '#f59e0b',
                    'yAxisID' => 'y',
                    'order' => 1,
                ],
                [
                    'type' => 'bar',
                    'label' => 'Transaksi',
                    'data' => $days->map(fn ($d) => (int) ($rows[$d->toDateString()]->trx ?? 0))->all(),
                    'backgroundColor' => 'rgba(14,165,233,0.25)',
                    'hoverBackgroundColor' => 'rgba(14,165,233,0.45)',
                    'borderRadius' => 4,
                    'barPercentage' => 0.6,
                    'yAxisID' => 'y1',
                    'order' => 2,
                ],
            ],
            'labels' => $days->map(fn ($d) => $n > 7 ? $d->format('d/m') : $d->translatedFormat('D d'))->all(),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): RawJs
    {
        // Responsive rules are applied in onResize (and once on first draw via the plugin below),
        // so they follow the chart's own width: sidebar open/closed, rotation, split-screen.
        return RawJs::make(<<<'JS'
        {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            layout: { padding: { top: 4, right: 0, bottom: 0, left: 0 } },
            onResize: (chart, size) => window.__salesChartFit(chart, size.width),
            plugins: {
                legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, padding: 16, font: { size: 11 } } },
                tooltip: {
                    callbacks: {
                        label: (ctx) => ctx.dataset.yAxisID === 'y'
                            ? ' Omzet: Rp ' + Number(ctx.parsed.y).toLocaleString('id-ID')
                            : ' Transaksi: ' + ctx.parsed.y,
                    },
                },
            },
            scales: {
                y: {
                    position: 'left',
                    beginAtZero: true,
                    border: { display: false },
                    grid: { color: 'rgba(148,163,184,0.15)' },
                    ticks: {
                        font: { size: 10 },
                        maxTicksLimit: 6,
                        callback: (v) => v >= 1e6 ? (v / 1e6).toLocaleString('id-ID') + 'jt' : v >= 1e3 ? (v / 1e3).toLocaleString('id-ID') + 'rb' : v,
                    },
                },
                y1: {
                    position: 'right',
                    beginAtZero: true,
                    border: { display: false },
                    grid: { display: false },
                    ticks: { font: { size: 10 }, precision: 0, maxTicksLimit: 6 },
                },
                x: { border: { display: false }, grid: { display: false }, ticks: { font: { size: 10 }, maxRotation: 0, autoSkip: true, autoSkipPadding: 8 } },
            },
        }
        JS);
    }
}
