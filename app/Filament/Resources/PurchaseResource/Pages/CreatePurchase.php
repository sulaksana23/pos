<?php

namespace App\Filament\Resources\PurchaseResource\Pages;

use App\Filament\Resources\PurchaseResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreatePurchase extends CreateRecord
{
    protected static string $resource = PurchaseResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['total'] = collect($data['items'] ?? [])->sum(fn (array $item): float => (float) ($item['price'] ?? 0) * (int) ($item['qty'] ?? 0));
        $data['status'] = 'draft';

        return $data;
    }
}
