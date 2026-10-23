<?php
namespace App\Filament\Resources;
use App\Filament\Resources\ProductResource\Pages;
use App\Models\Product;
use Filament\Forms;
use Filament\Schemas;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Actions;
use Filament\Tables;
use Filament\Tables\Table;

class ProductResource extends Resource
{
    protected static string|\UnitEnum|null $navigationGroup = "POS";
    protected static ?string $model = Product::class;
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cube';
    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Schemas\Components\Section::make('Informasi Produk')
                    ->compact()
                    ->columns(3)
                    ->schema([
                        Forms\Components\TextInput::make('sku')->label('SKU')->required()->maxLength(50)->placeholder('PRD-001'),
                        Forms\Components\TextInput::make('barcode')->maxLength(50)->placeholder('8901234567890'),
                        Forms\Components\TextInput::make('name')->label('Nama Produk')->required()->maxLength(255)->placeholder('Nama produk')->columnSpan(2),
                        Forms\Components\Select::make('category_id')->relationship('category', 'name')->searchable()->preload()->placeholder('Pilih kategori'),
                    ]),
                Schemas\Components\Section::make('Harga & Stok')
                    ->compact()
                    ->columns(4)
                    ->schema([
                        Forms\Components\TextInput::make('cost_price')->label('Harga Beli')->numeric()->prefix('Rp')->default(0)->required(),
                        Forms\Components\TextInput::make('sell_price')->label('Harga Jual')->numeric()->prefix('Rp')->default(0)->required(),
                        Forms\Components\TextInput::make('unit')->label('Satuan')->default('pcs')->maxLength(20)->required(),
                        Forms\Components\TextInput::make('stock_alert')->label('Alert Stok')->numeric()->default(10)->required(),
                    ]),
                Schemas\Components\Section::make('Detail')
                    ->compact()
                    ->collapsed()
                    ->columns(2)
                    ->schema([
                        Forms\Components\Textarea::make('description')->label('Deskripsi')->rows(2)->columnSpanFull(),
                        Forms\Components\FileUpload::make('image')->label('Gambar')->image()->maxSize(2048),
                        Forms\Components\Toggle::make('is_active')->label('Aktif')->default(true),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->striped()
            ->columns([
                Tables\Columns\ImageColumn::make('image')->label('')->circular()->size(32)->toggleable(),
                Tables\Columns\TextColumn::make('sku')->label('SKU')->searchable()->copyable()->weight('bold')->size('sm'),
                Tables\Columns\TextColumn::make('name')->label('Produk')->searchable()->limit(25)->tooltip(fn($record) => $record->name),
                Tables\Columns\TextColumn::make('category.name')->label('Kategori')->badge()->color('gray')->toggleable(),
                Tables\Columns\TextColumn::make('cost_price')->label('Beli')->money('IDR')->sortable()->toggleable(isToggledHiddenByDefault: true)->size('sm'),
                Tables\Columns\TextColumn::make('sell_price')->label('Jual')->money('IDR')->sortable()->color('success')->weight('bold')->size('sm'),
                Tables\Columns\TextColumn::make('unit')->label('Satuan')->badge()->color('info')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('stock_alert')->label('Alert')->numeric()->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('category_id')->relationship('category', 'name')->label('Kategori')->preload(),
                Tables\Filters\TernaryFilter::make('is_active')->label('Status'),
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
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }
}
