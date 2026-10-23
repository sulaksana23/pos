<?php
namespace App\Filament\Widgets;

use App\Filament\Resources\SaleResource;
use App\Models\Sale;
use Filament\Actions;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class RecentSalesTable extends BaseWidget
{
    protected static ?string $heading = 'Transaksi Terbaru';
    protected static ?int $sort = 4;
    protected int | string | array $columnSpan = ['default' => 'full', 'lg' => 7];
    protected static bool $isDiscovered = false;

    public function table(Table $table): Table
    {
        return $table
            ->query(Sale::query()->with('customer')->latest('sold_at'))
            ->columns([
                Tables\Columns\TextColumn::make('invoice_no')->label('Invoice')->weight('medium')->size('sm')->limit(18)->tooltip(fn ($record) => $record->invoice_no)
                    ->description(fn ($record) => $record->customer?->name ?? 'Walk-in'),
                Tables\Columns\TextColumn::make('total')->money('IDR')->weight('bold')->alignEnd(),
                Tables\Columns\TextColumn::make('payment_method')->label('Bayar')->badge()
                    ->color(fn (string $state): string => match ($state) { 'cash' => 'success', 'transfer' => 'info', 'qris' => 'warning', 'credit' => 'danger', default => 'gray' }),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->color(fn (string $state): string => match ($state) { 'paid' => 'success', 'draft' => 'warning', 'cancelled' => 'danger', default => 'gray' }),
                Tables\Columns\TextColumn::make('sold_at')->label('Waktu')->since()->size('sm')->color('gray')->tooltip(fn ($record) => $record->sold_at?->format('d M Y H:i')),
            ])
            ->recordUrl(fn (Sale $record) => SaleResource::getUrl('edit', ['record' => $record]))
            ->paginated([6])
            ->defaultPaginationPageOption(6)
            ->headerActions([
                Actions\Action::make('all')->label('Lihat semua')->link()->url(SaleResource::getUrl()),
            ])
            ->emptyStateHeading('Belum ada transaksi')
            ->emptyStateIcon('heroicon-o-shopping-cart');
    }
}
