<?php
namespace App\Filament\Pages;

use App\Filament\Widgets;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Dashboard';
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    public function getColumns(): int | array
    {
        return ['default' => 1, 'md' => 12];
    }

    public function getWidgets(): array
    {
        return [
            Widgets\DashboardHero::class,
            Widgets\KpiOverview::class,
            Widgets\SalesChart::class,
            Widgets\StockChart::class,
            Widgets\RecentSalesTable::class,
            Widgets\TopProductsTable::class,
            Widgets\LowStockTable::class,
            Widgets\RecentPurchasesTable::class,
        ];
    }
}
