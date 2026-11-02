<?php

namespace App\Filament\Resources\StockMovementResource\Pages;

use App\Filament\Resources\StockMovementResource;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Inventory\TransferStock;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListStockMovements extends ListRecords
{
    protected static string $resource = StockMovementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('transferStock')
                ->label('Transfer stok')
                ->icon('heroicon-o-arrow-right-circle')
                ->color('primary')
                ->modalHeading('Transfer stok antar gudang')
                ->modalSubmitActionLabel('Transfer stok')
                ->schema([
                    Forms\Components\Select::make('product_id')
                        ->label('Produk')
                        ->options(fn (): array => Product::query()
                            ->where('is_active', true)
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all())
                        ->searchable()
                        ->required(),
                    Forms\Components\Select::make('from_warehouse_id')
                        ->label('Gudang asal')
                        ->options(fn (): array => Warehouse::query()
                            ->where('is_active', true)
                            ->orderBy('name')
                            ->get()
                            ->mapWithKeys(fn (Warehouse $warehouse): array => [
                                $warehouse->id => $warehouse->code . ' · ' . $warehouse->name,
                            ])
                            ->all())
                        ->searchable()
                        ->required(),
                    Forms\Components\Select::make('to_warehouse_id')
                        ->label('Gudang tujuan')
                        ->options(fn (): array => Warehouse::query()
                            ->where('is_active', true)
                            ->orderBy('name')
                            ->get()
                            ->mapWithKeys(fn (Warehouse $warehouse): array => [
                                $warehouse->id => $warehouse->code . ' · ' . $warehouse->name,
                            ])
                            ->all())
                        ->searchable()
                        ->different('from_warehouse_id')
                        ->required(),
                    Forms\Components\TextInput::make('quantity')
                        ->label('Jumlah')
                        ->numeric()
                        ->integer()
                        ->minValue(1)
                        ->required(),
                    Forms\Components\Textarea::make('notes')
                        ->label('Catatan')
                        ->rows(2)
                        ->maxLength(1000)
                        ->columnSpanFull(),
                ])
                ->action(function (array $data): void {
                    $movement = app(TransferStock::class)->handle(
                        productId: (int) $data['product_id'],
                        fromWarehouseId: (int) $data['from_warehouse_id'],
                        toWarehouseId: (int) $data['to_warehouse_id'],
                        quantity: (int) $data['quantity'],
                        notes: filled($data['notes'] ?? null) ? trim($data['notes']) : null,
                        userId: (int) (auth()->id() ?? 0),
                    );

                    Notification::make()
                        ->title('Transfer stok berhasil')
                        ->body('Referensi: ' . $movement->reference)
                        ->success()
                        ->send();
                }),
        ];
    }
}
