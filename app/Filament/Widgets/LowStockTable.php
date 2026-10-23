<?php
namespace App\Filament\Widgets;

use App\Filament\Resources\StockResource;
use App\Models\Stock;
use Filament\Actions;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class LowStockTable extends BaseWidget
{
    protected static ?string $heading = 'Stok Menipis';
    protected static ?int $sort = 6;
    protected int | string | array $columnSpan = ['default' => 'full', 'lg' => 6];
    protected static bool $isDiscovered = false;

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Stock::query()
                    ->with(['product', 'warehouse'])
                    ->whereHas('product', fn ($q) => $q->whereColumn('stocks.quantity', '<=', 'products.stock_alert'))
                    ->orderBy('quantity')
            )
            ->columns([
                Tables\Columns\TextColumn::make('product.name')->label('Produk')->limit(24)->tooltip(fn ($record) => $record->product?->name)->weight('medium')->size('sm')
                    ->description(fn ($record) => $record->product?->sku),
                Tables\Columns\TextColumn::make('warehouse.name')->label('Gudang')->badge()->color('gray'),
                Tables\Columns\TextColumn::make('quantity')->label('Sisa')->badge()->alignCenter()
                    ->color(fn ($record): string => $record->quantity <= 0 ? 'danger' : 'warning'),
                Tables\Columns\TextColumn::make('product.stock_alert')->label('Min')->alignCenter()->color('gray')->size('sm'),
            ])
            ->paginated([5])
            ->defaultPaginationPageOption(5)
            ->headerActions([
                Actions\Action::make('all')->label('Kelola stok')->link()->url(StockResource::getUrl()),
            ])
            ->emptyStateHeading('Stok aman')
            ->emptyStateDescription('Tidak ada produk di bawah batas minimum')
            ->emptyStateIcon('heroicon-o-check-circle');
    }
}
