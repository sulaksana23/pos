<?php
namespace App\Filament\Resources;
use App\Filament\Resources\PurchaseResource\Pages;
use App\Models\Purchase;
use App\Services\Purchases\UpdatePurchaseStatus;
use Filament\Forms;
use Filament\Schemas;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Actions;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Notifications\Notification;

class PurchaseResource extends Resource
{
    protected static string|\UnitEnum|null $navigationGroup = "Warehouse";
    protected static ?string $model = Purchase::class;
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-down-tray';
    protected static ?string $navigationLabel = 'Pembelian';
    protected static ?string $recordTitleAttribute = 'invoice_no';

    public static function getNavigationBadge(): ?string
    {
        $count = Purchase::where('status', 'draft')->count();
        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string { return 'warning'; }

    public static function getNavigationBadgeTooltip(): ?string { return 'PO draft'; }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Schemas\Components\Section::make('Info Pembelian')
                    ->compact()
                    ->columns(4)
                    ->schema([
                        Forms\Components\TextInput::make('invoice_no')->label('No. Invoice')->required()->maxLength(255)->placeholder('PO-001'),
                        Forms\Components\Select::make('supplier_id')->relationship('supplier', 'name')->required()->searchable()->preload()->label('Supplier'),
                        Forms\Components\Select::make('warehouse_id')->relationship('warehouse', 'name')->required()->searchable()->preload()->label('Gudang'),
                        Forms\Components\TextInput::make('total')->numeric()->prefix('Rp')->default(0)->readOnly()->helperText('Dihitung dari item'),
                        Forms\Components\DatePicker::make('purchased_at')->label('Tanggal'),
                    ]),
                Forms\Components\Textarea::make('notes')->label('Catatan')->rows(2)->columnSpanFull()->placeholder('Catatan opsional'),
                Schemas\Components\Section::make('Item Pembelian')
                    ->compact()
                    ->schema([
                        Forms\Components\Repeater::make('items')
                            ->relationship('items')
                            ->defaultItems(1)
                            ->addActionLabel('Tambah produk')
                            ->schema([
                                Forms\Components\Select::make('product_id')
                                    ->relationship('product', 'name')
                                    ->searchable()
                                    ->preload()
                                    ->required()
                                    ->reactive()
                                    ->afterStateUpdated(fn ($state, callable $set) => $set('price', (float) (\App\Models\Product::find($state)?->cost_price ?? 0))),
                                Forms\Components\TextInput::make('qty')->numeric()->integer()->default(1)->minValue(1)->required()->reactive(),
                                Forms\Components\TextInput::make('price')->label('Harga beli')->numeric()->minValue(0)->prefix('Rp')->required()->reactive(),
                                Forms\Components\TextInput::make('subtotal')->numeric()->prefix('Rp')->readOnly(),
                            ])
                            ->columns(4)
                            ->collapsible()
                            ->mutateRelationshipDataBeforeCreateUsing(function (array $data): array {
                                $data['subtotal'] = (float) ($data['price'] ?? 0) * (int) ($data['qty'] ?? 0);
                                return $data;
                            })
                            ->mutateRelationshipDataBeforeSaveUsing(function (array $data): array {
                                $data['subtotal'] = (float) ($data['price'] ?? 0) * (int) ($data['qty'] ?? 0);
                                return $data;
                            }),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->striped()
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('invoice_no')->label('Invoice')->searchable()->copyable()->weight('bold')->size('sm')->limit(16),
                Tables\Columns\TextColumn::make('supplier.name')->label('Supplier')->badge()->color('warning')->limit(14),
                Tables\Columns\TextColumn::make('warehouse.name')->label('Gudang')->badge()->color('info')->toggleable(),
                Tables\Columns\TextColumn::make('total')->money('IDR')->sortable()->weight('bold'),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->color(fn(string $state) => match($state) { 'received' => 'success', 'ordered' => 'info', 'draft' => 'warning', 'cancelled' => 'danger', default => 'gray' }),
                Tables\Columns\TextColumn::make('purchased_at')->label('Tanggal')->date('d M Y')->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(['draft' => 'Draft', 'ordered' => 'Ordered', 'received' => 'Received', 'cancelled' => 'Cancelled']),
                Tables\Filters\SelectFilter::make('supplier_id')->relationship('supplier', 'name')->label('Supplier')->preload(),
            ])
            ->recordActions([
                Actions\ViewAction::make()->iconButton(),
                Actions\EditAction::make()
                    ->iconButton()
                    ->visible(fn (Purchase $record): bool => $record->status === 'draft'),
                Actions\Action::make('markOrdered')
                    ->label('Tandai dipesan')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('info')
                    ->requiresConfirmation()
                    ->modalDescription('PO akan dikunci dari perubahan item sampai barang diterima atau pesanan dibatalkan.')
                    ->visible(fn (Purchase $record): bool => $record->status === 'draft')
                    ->action(function (Purchase $record): void {
                        app(UpdatePurchaseStatus::class)->transition((int) $record->getKey(), 'ordered');

                        Notification::make()->title('Pembelian ditandai dipesan')->success()->send();
                    }),
                Actions\Action::make('receive')
                    ->label('Terima barang')
                    ->icon('heroicon-o-archive-box-arrow-down')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('Gunakan setelah barang secara fisik diterima. Jumlah item akan ditambahkan ke stok gudang satu kali.')
                    ->visible(fn (Purchase $record): bool => $record->status === 'ordered')
                    ->action(function (Purchase $record): void {
                        app(UpdatePurchaseStatus::class)->transition((int) $record->getKey(), 'received');

                        Notification::make()->title('Barang diterima dan stok diperbarui')->success()->send();
                    }),
                Actions\Action::make('cancel')
                    ->label('Batalkan PO')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('PO yang dibatalkan tetap disimpan sebagai riwayat dan tidak mengubah stok.')
                    ->visible(fn (Purchase $record): bool => in_array($record->status, ['draft', 'ordered'], true))
                    ->action(function (Purchase $record): void {
                        app(UpdatePurchaseStatus::class)->transition((int) $record->getKey(), 'cancelled');

                        Notification::make()->title('Pembelian dibatalkan')->success()->send();
                    }),
            ])
            ->toolbarActions([]);
    }

    public static function getRelations(): array { return []; }
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPurchases::route('/'),
            'create' => Pages\CreatePurchase::route('/create'),
            'edit' => Pages\EditPurchase::route('/{record}/edit'),
        ];
    }
}
