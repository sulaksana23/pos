<?php

namespace App\Filament\Resources\PurchaseResource\Pages;

use App\Filament\Resources\PurchaseResource;
use App\Models\Purchase;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditPurchase extends EditRecord
{
    protected static string $resource = PurchaseResource::class;

    public function mount(int|string $record): void
    {
        abort_unless(
            Purchase::query()->whereKey($record)->where('status', 'draft')->exists(),
            404,
        );

        parent::mount($record);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['total'] = collect($data['items'] ?? [])->sum(fn (array $item): float => (float) ($item['price'] ?? 0) * (int) ($item['qty'] ?? 0));

        return $data;
    }

}
