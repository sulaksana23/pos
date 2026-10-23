<?php
namespace App\Filament\Widgets;

use App\Models\Product;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Support\Facades\DB;

class TopProductsTable extends BaseWidget
{
    protected static ?string $heading = 'Produk Terlaris (30 hari)';
    protected static ?int $sort = 5;
    protected int | string | array $columnSpan = ['default' => 'full', 'lg' => 5];
    protected static bool $isDiscovered = false;

    public function table(Table $table): Table
    {
        // Only paid sales in the last 30 days count. The filter lives inside the subquery, so
        // cancelled/draft sales are excluded (the old LEFT JOIN + WHERE counted them).
        $sold = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'paid')
            ->where('sales.sold_at', '>=', now()->subDays(30))
            ->groupBy('sale_items.product_id')
            ->selectRaw('sale_items.product_id, SUM(sale_items.qty) as sold_qty, SUM(sale_items.subtotal) as revenue');

        return $table
            ->query(
                Product::query()
                    ->joinSub($sold, 'sold', 'sold.product_id', '=', 'products.id')
                    ->select('products.id', 'products.sku', 'products.name', 'sold.sold_qty', 'sold.revenue')
                    ->orderByDesc('sold.sold_qty')
                    ->limit(6)
            )
            ->columns([
                Tables\Columns\TextColumn::make('rank')->label('#')->rowIndex()->color('gray')->size('sm'),
                Tables\Columns\TextColumn::make('name')->label('Produk')->limit(22)->tooltip(fn ($record) => $record->name)->weight('medium')->size('sm')
                    ->description(fn ($record) => $record->sku),
                Tables\Columns\TextColumn::make('sold_qty')->label('Terjual')->badge()->color('success')->alignCenter(),
                Tables\Columns\TextColumn::make('revenue')->label('Omzet')->money('IDR')->alignEnd()->size('sm'),
            ])
            ->paginated(false)
            ->emptyStateHeading('Belum ada penjualan')
            ->emptyStateIcon('heroicon-o-chart-bar');
    }
}
