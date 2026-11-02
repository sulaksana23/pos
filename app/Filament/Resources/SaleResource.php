<?php
namespace App\Filament\Resources;
use App\Filament\Resources\SaleResource\Pages;
use App\Models\Sale;
use App\Services\Sales\CancelSale;
use Filament\Forms;
use Filament\Schemas;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Actions;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Notifications\Notification;

class SaleResource extends Resource
{
    protected static string|\UnitEnum|null $navigationGroup = "POS";
    protected static ?string $model = Sale::class;
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shopping-cart';
    protected static ?string $navigationLabel = 'Transaksi POS';
    protected static ?string $recordTitleAttribute = 'invoice_no';

    public static function getNavigationBadge(): ?string
    {
        $count = Sale::whereDate('sold_at', today())->where('status', 'paid')->count();
        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string { return 'success'; }

    public static function getNavigationBadgeTooltip(): ?string { return 'Transaksi hari ini'; }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Schemas\Components\Section::make('Transaksi')
                    ->compact()
                    ->columns(3)
                    ->schema([
                        Forms\Components\TextInput::make('invoice_no')->label('Invoice')->required()->maxLength(255)->default('AUTO')->placeholder('AUTO'),
                        Forms\Components\Select::make('warehouse_id')->relationship('warehouse', 'name')->required()->searchable()->preload()->label('Gudang'),
                        Forms\Components\Select::make('customer_id')->relationship('customer', 'name')->searchable()->preload()->label('Customer')->placeholder('Walk-in'),
                        Forms\Components\TextInput::make('barcode')->label('Barcode')->maxLength(255)->placeholder('Opsional'),
                        Forms\Components\DateTimePicker::make('sold_at')->label('Tanggal')->default(now())->required(),
                        Forms\Components\Select::make('status')->options(['draft'=>'Draft','paid'=>'Paid','cancelled'=>'Cancelled'])->required()->default('draft'),
                    ]),
                Schemas\Components\Section::make('Pembayaran')
                    ->compact()
                    ->columns(4)
                    ->schema([
                        Forms\Components\TextInput::make('subtotal')->numeric()->prefix('Rp')->default(0)->readOnly(),
                        Forms\Components\TextInput::make('discount')->label('Diskon')->numeric()->prefix('Rp')->default(0),
                        Forms\Components\TextInput::make('tax')->label('Pajak')->numeric()->prefix('Rp')->default(0),
                        Forms\Components\TextInput::make('total')->numeric()->prefix('Rp')->required()->default(0),
                        Forms\Components\Select::make('payment_method')->label('Metode')->options(['cash'=>'Cash','transfer'=>'Transfer','qris'=>'QRIS','credit'=>'Credit'])->required()->default('cash'),
                        Forms\Components\TextInput::make('paid_amount')->label('Bayar')->numeric()->prefix('Rp')->default(0),
                        Forms\Components\TextInput::make('change_amount')->label('Kembali')->numeric()->prefix('Rp')->default(0)->readOnly(),
                    ]),
                Forms\Components\Textarea::make('notes')->label('Catatan')->columnSpanFull()->rows(1)->placeholder('Catatan opsional'),
                Forms\Components\Repeater::make('items')
                    ->relationship('items')
                    ->schema([
                        Forms\Components\Select::make('product_id')->relationship('product','name')->searchable()->preload()->required()->reactive()
                            ->afterStateUpdated(fn($state, callable $set) => $set('price', \App\Models\Product::find($state)?->sell_price ?? 0)),
                        Forms\Components\TextInput::make('qty')->numeric()->default(1)->minValue(1)->required()->reactive(),
                        Forms\Components\TextInput::make('price')->label('Harga')->numeric()->prefix('Rp')->required()->readOnly(),
                        Forms\Components\TextInput::make('discount')->label('Diskon')->numeric()->prefix('Rp')->default(0),
                        Forms\Components\TextInput::make('subtotal')->numeric()->prefix('Rp')->readOnly(),
                    ])->columns(5)->columnSpanFull()->collapsible()
                    ->mutateRelationshipDataBeforeCreateUsing(function(array $data): array {
                        $data['subtotal'] = ($data['price'] - ($data['discount'] ?? 0)) * $data['qty'];
                        return $data;
                    }),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->striped()
            ->defaultSort('sold_at','desc')
            ->columns([
                Tables\Columns\TextColumn::make('invoice_no')->label('Invoice')->searchable()->copyable()->weight('bold')->limit(14)->size('sm'),
                Tables\Columns\TextColumn::make('user.name')->label('Kasir')->badge()->color('gray')->toggleable()->placeholder('-')->limit(12)->size('sm'),
                Tables\Columns\TextColumn::make('warehouse.name')->label('Gudang')->badge()->color('primary')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('customer.name')->label('Customer')->placeholder('Walk-in')->toggleable()->limit(12)->size('sm'),
                Tables\Columns\TextColumn::make('total')->money('IDR')->weight('bold')->color('success')->sortable(),
                Tables\Columns\TextColumn::make('discount')->label('Diskon')->money('IDR')->toggleable(isToggledHiddenByDefault: true)->sortable(),
                Tables\Columns\TextColumn::make('payment_method')->label('Bayar')->badge()
                    ->color(fn(string $state) => match($state) { 'cash'=>'success', 'transfer'=>'info', 'qris'=>'warning', 'credit'=>'danger', default=>'gray' }),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->color(fn(string $state) => match($state) { 'paid'=>'success', 'draft'=>'warning', 'cancelled'=>'danger', default=>'gray' }),
                Tables\Columns\TextColumn::make('sold_at')->label('Tanggal')->dateTime('d M H:i')->sortable()->size('sm'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(['draft'=>'Draft','paid'=>'Paid','cancelled'=>'Cancelled']),
                Tables\Filters\SelectFilter::make('payment_method')->label('Metode')->options(['cash'=>'Cash','transfer'=>'Transfer','qris'=>'QRIS','credit'=>'Credit','debit'=>'Debit']),
                Tables\Filters\SelectFilter::make('user_id')->label('Kasir')->relationship('user', 'name')->searchable()->preload(),
                Tables\Filters\Filter::make('today')->query(fn($q)=>$q->whereDate('sold_at', now()))->label('Hari ini'),
            ])
            ->recordActions([
                Actions\ViewAction::make()->iconButton(),
                Actions\Action::make('retur')
                    ->label('Batalkan + pulihkan stok')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('danger')
                    ->iconButton()
                    ->tooltip('Batalkan dan pulihkan stok')
                    ->modalHeading('Batalkan transaksi dan pulihkan stok')
                    ->modalDescription('Seluruh item akan dicatat kembali ke stok. Proses pengembalian dana dilakukan terpisah sesuai metode pembayaran.')
                    ->modalSubmitActionLabel('Batalkan transaksi')
                    ->requiresConfirmation()
                    ->visible(fn (Sale $record): bool => $record->status === 'paid')
                    ->action(function (Sale $record): void {
                        try {
                            app(CancelSale::class)->handle((int) $record->getKey());
                        } catch (\Illuminate\Validation\ValidationException $exception) {
                            Notification::make()
                                ->title('Transaksi tidak dapat dibatalkan')
                                ->body(collect($exception->errors())->flatten()->first() ?? 'Periksa status transaksi.')
                                ->danger()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('Transaksi dibatalkan dan stok dipulihkan')
                            ->success()
                            ->send();
                    }),
                Actions\Action::make('print')
                    ->icon('heroicon-o-printer')
                    ->color('gray')
                    ->iconButton()
                    ->tooltip('Cetak struk')
                    ->url(fn (Sale $record): string => static::getUrl('receipt', ['record' => $record]))
                    ->openUrlInNewTab()
                    ->visible(fn (Sale $record): bool => $record->status === 'paid'),
            ])
            ->toolbarActions([
                Actions\BulkActionGroup::make([
                    Actions\BulkAction::make('export')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->label('Export CSV')
                        ->action(function($records){
                            $csv = "invoice,warehouse,customer,total,status,sold_at\n";
                            foreach($records as $r) $csv .= "{$r->invoice_no},{$r->warehouse->name},".($r->customer?->name ?? 'Walk-in').",{$r->total},{$r->status},{$r->sold_at}\n";
                            $file = 'sales_export_'.now()->format('Ymd_His').'.csv';
                            \Storage::disk('local')->put($file, $csv);
                            Notification::make()->title('Export: storage/app/'.$file)->success()->send();
                        }),
                ]),
            ])
            ->headerActions([
                Actions\Action::make('laporan_harian')
                    ->icon('heroicon-o-chart-bar')
                    ->color('warning')
                    ->label('Hari Ini')
                    ->size('sm')
                    ->action(function(){
                        $today = \Illuminate\Support\Carbon::today();
                        $total = Sale::whereDate('sold_at',$today)->where('status','paid')->sum('total');
                        $count = Sale::whereDate('sold_at',$today)->where('status','paid')->count();
                        Notification::make()->title("{$count} trx, Rp ".number_format($total,0,',','.'))->success()->send();
                    }),
            ]);
    }

    public static function getRelations(): array { return []; }
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSales::route('/'),
            'receipt' => Pages\PrintSaleReceipt::route('/{record}/receipt'),
        ];
    }
}
