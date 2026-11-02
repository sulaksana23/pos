<?php
namespace App\Filament\Resources;
use App\Filament\Resources\StockMovementResource\Pages;
use App\Models\StockMovement;
use Filament\Forms;
use Filament\Schemas;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Actions;
use Filament\Tables;
use Filament\Tables\Table;

class StockMovementResource extends Resource
{
    protected static string|\UnitEnum|null $navigationGroup = "Warehouse";
    protected static ?string $model = StockMovement::class;
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';
    protected static ?string $navigationLabel = 'Mutasi Stok';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Schemas\Components\Section::make()
                    ->compact()
                    ->columns(2)
                    ->schema([
                        Forms\Components\Select::make('product_id')->relationship('product', 'name')->required()->searchable()->preload()->label('Produk'),
                        Forms\Components\Select::make('warehouse_id')->relationship('warehouse', 'name')->required()->searchable()->preload()->label('Gudang'),
                        Forms\Components\Select::make('type')->label('Tipe')->options(['in' => 'Masuk', 'out' => 'Keluar', 'transfer' => 'Transfer', 'adjustment' => 'Adjustment'])->required(),
                        Forms\Components\TextInput::make('qty')->label('Qty')->numeric()->required()->suffix('pcs'),
                        Forms\Components\TextInput::make('reference')->label('Referensi')->maxLength(255)->placeholder('No. invoice/PO'),
                        Forms\Components\TextInput::make('created_by')->label('Oleh (User ID)')->numeric(),
                        Forms\Components\Textarea::make('notes')->label('Catatan')->rows(2)->columnSpanFull()->placeholder('Catatan opsional'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->striped()
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('product.name')->label('Produk')->searchable()->limit(20),
                Tables\Columns\TextColumn::make('warehouse.name')->label('Gudang')->badge()->color('info')->placeholder('-'),
                Tables\Columns\TextColumn::make('fromWarehouse.name')->label('Dari')->placeholder('-')->toggleable(),
                Tables\Columns\TextColumn::make('toWarehouse.name')->label('Ke')->placeholder('-')->toggleable(),
                Tables\Columns\TextColumn::make('type')->label('Tipe')->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'in' => 'Masuk',
                        'out' => 'Keluar',
                        'transfer' => 'Transfer',
                        'adjustment' => 'Penyesuaian',
                        default => $state,
                    })
                    ->color(fn(string $state) => match($state) { 'in' => 'success', 'out' => 'danger', 'transfer' => 'info', default => 'warning' }),
                Tables\Columns\TextColumn::make('qty')->label('Qty')->numeric()->sortable()->weight('bold'),
                Tables\Columns\TextColumn::make('reference')->label('Ref')->searchable()->size('sm')->limit(16)->toggleable(),
                Tables\Columns\TextColumn::make('created_at')->label('Tanggal')->dateTime('d M y H:i')->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')->options(['in' => 'Masuk', 'out' => 'Keluar', 'transfer' => 'Transfer', 'adjustment' => 'Adjustment']),
                Tables\Filters\SelectFilter::make('warehouse_id')->relationship('warehouse', 'name')->label('Gudang')->preload(),
            ])
            ->recordActions([
                Actions\ViewAction::make()->iconButton(),
            ])
            ->toolbarActions([]);
    }

    public static function getRelations(): array { return []; }
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStockMovements::route('/'),
        ];
    }
}
