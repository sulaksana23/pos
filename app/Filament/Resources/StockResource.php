<?php
namespace App\Filament\Resources;
use App\Filament\Resources\StockResource\Pages;
use App\Models\Stock;
use Filament\Forms;
use Filament\Schemas;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Actions;
use Filament\Tables;
use Filament\Tables\Table;

class StockResource extends Resource
{
    protected static string|\UnitEnum|null $navigationGroup = "Warehouse";
    protected static ?string $model = Stock::class;
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-archive-box';

    public static function getNavigationBadge(): ?string
    {
        $count = Stock::whereHas('product', fn($q) => $q->whereColumn('stocks.quantity', '<=', 'products.stock_alert'))->count();
        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string { return 'danger'; }

    public static function getNavigationBadgeTooltip(): ?string { return 'Stok menipis'; }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Schemas\Components\Section::make()
                    ->compact()
                    ->columns(2)
                    ->schema([
                        Forms\Components\Select::make('warehouse_id')->relationship('warehouse', 'name')->required()->searchable()->preload()->label('Gudang'),
                        Forms\Components\Select::make('product_id')->relationship('product', 'name')->required()->searchable()->preload()->label('Produk'),
                        Forms\Components\TextInput::make('quantity')->label('Qty')->numeric()->default(0)->required()->suffix('pcs'),
                        Forms\Components\TextInput::make('reserved_qty')->label('Reserved')->numeric()->default(0)->suffix('pcs'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->striped()
            ->columns([
                Tables\Columns\TextColumn::make('product.sku')->label('SKU')->searchable()->weight('bold')->size('sm')->copyable(),
                Tables\Columns\TextColumn::make('product.name')->label('Produk')->searchable()->limit(25),
                Tables\Columns\TextColumn::make('warehouse.name')->label('Gudang')->badge()->color('info'),
                Tables\Columns\TextColumn::make('quantity')->label('Qty')->numeric()->sortable()
                    ->badge()->color(fn($record) => $record->quantity <= ($record->product?->stock_alert ?? 10) ? 'danger' : 'success'),
                Tables\Columns\TextColumn::make('reserved_qty')->label('Reserved')->numeric()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('warehouse_id')->relationship('warehouse', 'name')->label('Gudang')->preload(),
            ])
            ->recordActions([
                Actions\EditAction::make()->iconButton(),
            ])
            ->toolbarActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array { return []; }
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStocks::route('/'),
            'create' => Pages\CreateStock::route('/create'),
            'edit' => Pages\EditStock::route('/{record}/edit'),
        ];
    }
}
