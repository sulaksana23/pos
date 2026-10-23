<?php
namespace App\Filament\Resources;
use App\Filament\Resources\CustomerResource\Pages;
use App\Models\Customer;
use Filament\Forms;
use Filament\Schemas;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Actions;
use Filament\Tables;
use Filament\Tables\Table;

class CustomerResource extends Resource
{
    protected static string|\UnitEnum|null $navigationGroup = "Master Data";
    protected static ?string $model = Customer::class;
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';
    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Schemas\Components\Section::make()
                    ->compact()
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('code')->label('Kode')->required()->maxLength(50)->placeholder('CUST-001'),
                        Forms\Components\TextInput::make('name')->label('Nama')->required()->maxLength(255)->placeholder('Nama pelanggan'),
                        Forms\Components\TextInput::make('phone')->label('Telepon')->tel()->maxLength(20)->placeholder('08xx'),
                        Forms\Components\TextInput::make('email')->email()->maxLength(255)->placeholder('email@contoh.com'),
                        Forms\Components\Select::make('type')->label('Tipe')->options(['retail' => 'Retail', 'wholesale' => 'Wholesale', 'member' => 'Member'])->required()->default('retail'),
                        Forms\Components\Toggle::make('is_active')->label('Aktif')->default(true),
                        Forms\Components\Textarea::make('address')->label('Alamat')->rows(2)->columnSpanFull()->placeholder('Alamat lengkap'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->striped()
            ->columns([
                Tables\Columns\TextColumn::make('code')->label('Kode')->searchable()->weight('bold')->size('sm'),
                Tables\Columns\TextColumn::make('name')->label('Nama')->searchable(),
                Tables\Columns\TextColumn::make('phone')->label('Telp')->searchable()->size('sm')->toggleable(),
                Tables\Columns\TextColumn::make('email')->searchable()->size('sm')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('type')->label('Tipe')->badge()->color(fn(string $state) => match($state) { 'wholesale' => 'info', 'member' => 'success', default => 'gray' }),
                Tables\Columns\IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')->options(['retail' => 'Retail', 'wholesale' => 'Wholesale', 'member' => 'Member']),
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
            'index' => Pages\ListCustomers::route('/'),
            'create' => Pages\CreateCustomer::route('/create'),
            'edit' => Pages\EditCustomer::route('/{record}/edit'),
        ];
    }
}
