<?php
namespace App\Filament\Widgets;

use App\Filament\Resources\PurchaseResource;
use App\Models\Purchase;
use Filament\Actions;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class RecentPurchasesTable extends BaseWidget
{
    protected static ?string $heading = 'Pembelian Terbaru';
    protected static ?int $sort = 7;
    protected int | string | array $columnSpan = ['default' => 'full', 'lg' => 6];
    protected static bool $isDiscovered = false;

    public function table(Table $table): Table
    {
        return $table
            ->query(Purchase::query()->with('supplier')->latest())
            ->columns([
                Tables\Columns\TextColumn::make('invoice_no')->label('Invoice')->weight('medium')->size('sm')->limit(16)->tooltip(fn ($record) => $record->invoice_no)
                    ->description(fn ($record) => $record->supplier?->name),
                Tables\Columns\TextColumn::make('total')->money('IDR')->weight('bold')->alignEnd(),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->color(fn (string $state): string => match ($state) { 'received' => 'success', 'ordered' => 'info', 'draft' => 'warning', 'cancelled' => 'danger', default => 'gray' }),
                Tables\Columns\TextColumn::make('purchased_at')->label('Tanggal')->date('d M')->size('sm')->color('gray'),
            ])
            ->recordUrl(fn (Purchase $record) => PurchaseResource::getUrl('edit', ['record' => $record]))
            ->paginated([5])
            ->defaultPaginationPageOption(5)
            ->headerActions([
                Actions\Action::make('all')->label('Lihat semua')->link()->url(PurchaseResource::getUrl()),
            ])
            ->emptyStateHeading('Belum ada pembelian')
            ->emptyStateIcon('heroicon-o-arrow-down-tray');
    }
}
