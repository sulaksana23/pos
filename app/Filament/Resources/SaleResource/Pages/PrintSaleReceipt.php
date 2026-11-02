<?php

namespace App\Filament\Resources\SaleResource\Pages;

use App\Filament\Resources\SaleResource;
use App\Models\Sale;
use Filament\Resources\Pages\Page;

class PrintSaleReceipt extends Page
{
    protected static string $resource = SaleResource::class;

    protected string $view = 'filament.resources.sale-resource.pages.print-sale-receipt';

    public Sale $sale;

    public function mount(int|string $record): void
    {
        $this->sale = Sale::query()
            ->with(['items.product', 'warehouse', 'customer', 'user'])
            ->findOrFail($record);

        abort_unless($this->sale->status === 'paid', 404);
    }
}
