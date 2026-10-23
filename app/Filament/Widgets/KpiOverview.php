<?php
namespace App\Filament\Widgets;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Stock;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class KpiOverview extends BaseWidget
{
    protected static ?int $sort = 1;
    protected int | string | array $columnSpan = 'full';
    protected static bool $isLazy = false;
    protected static bool $isDiscovered = false;

    protected function getColumns(): int
    {
        return 4;
    }

    protected function getStats(): array
    {
        $today = Carbon::today();
        $start = $today->copy()->subDays(6);

        // One grouped query for the last 7 days of paid sales.
        $daily = Sale::query()
            ->where('status', 'paid')
            ->whereBetween('sold_at', [$start, $today->copy()->endOfDay()])
            ->selectRaw('DATE(sold_at) as d, COUNT(*) as trx, SUM(total) as revenue')
            ->groupBy(DB::raw('DATE(sold_at)'))
            ->get()
            ->keyBy('d');

        $days = collect(range(6, 0))->map(fn ($i) => $today->copy()->subDays($i)->toDateString());
        $revenueSeries = $days->map(fn ($d) => (float) ($daily[$d]->revenue ?? 0))->all();
        $trxSeries = $days->map(fn ($d) => (int) ($daily[$d]->trx ?? 0))->all();

        $todayRevenue = end($revenueSeries);
        $yesterdayRevenue = $revenueSeries[5];
        $todayTrx = end($trxSeries);
        $trend = $yesterdayRevenue > 0 ? round(($todayRevenue - $yesterdayRevenue) / $yesterdayRevenue * 100, 1) : null;

        $monthStart = $today->copy()->startOfMonth();
        $monthEnd = $today->copy()->endOfMonth();
        $monthRevenue = (float) Sale::where('status', 'paid')->whereBetween('sold_at', [$monthStart, $monthEnd->copy()->endOfDay()])->sum('total');
        $monthCost = (float) Purchase::where('status', 'received')->whereBetween('purchased_at', [$monthStart->toDateString(), $monthEnd->toDateString()])->sum('total');
        $profit = $monthRevenue - $monthCost;
        $margin = $monthRevenue > 0 ? round($profit / $monthRevenue * 100, 1) : 0;

        $avgTicket = $todayTrx > 0 ? $todayRevenue / $todayTrx : 0;

        $lowStock = Stock::whereHas('product', fn ($q) => $q->whereColumn('stocks.quantity', '<=', 'products.stock_alert'))->count();
        $activeProducts = Product::where('is_active', true)->count();
        $draftPo = Purchase::where('status', 'draft')->count();
        $customers = Customer::count();

        return [
            Stat::make('Penjualan Hari Ini', $this->rupiah($todayRevenue))
                ->description($trend === null ? 'Belum ada data kemarin' : (($trend >= 0 ? '+' : '') . $trend . '% vs kemarin'))
                ->descriptionIcon($trend === null ? 'heroicon-m-minus' : ($trend >= 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down'))
                ->color($trend === null ? 'gray' : ($trend >= 0 ? 'success' : 'danger'))
                ->chart($revenueSeries),

            Stat::make('Transaksi Hari Ini', number_format($todayTrx))
                ->description('Rata-rata ' . $this->rupiah($avgTicket) . ' / trx')
                ->descriptionIcon('heroicon-m-receipt-percent')
                ->color('info')
                ->chart($trxSeries),

            Stat::make('Omzet ' . $today->translatedFormat('F'), $this->rupiah($monthRevenue))
                ->description('Profit ' . $this->rupiah($profit) . " ({$margin}%)")
                ->descriptionIcon($profit >= 0 ? 'heroicon-m-banknotes' : 'heroicon-m-exclamation-circle')
                ->color($profit >= 0 ? 'primary' : 'danger'),

            Stat::make('Stok Menipis', number_format($lowStock))
                ->description("{$activeProducts} produk aktif · {$draftPo} PO draft · {$customers} pelanggan")
                ->descriptionIcon($lowStock > 0 ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-check-circle')
                ->color($lowStock > 0 ? 'danger' : 'success')
                ->url(\App\Filament\Resources\StockResource::getUrl()),
        ];
    }

    private function rupiah(float $v): string
    {
        if ($v >= 1_000_000_000) return 'Rp ' . number_format($v / 1_000_000_000, 1, ',', '.') . ' M';
        if ($v >= 1_000_000) return 'Rp ' . number_format($v / 1_000_000, 1, ',', '.') . ' jt';
        return 'Rp ' . number_format($v, 0, ',', '.');
    }
}
