<?php

namespace App\Observers;

use App\Models\Purchase;
use App\Models\PurchaseItem;
use Illuminate\Validation\ValidationException;

class PurchaseItemObserver
{
    public function creating(PurchaseItem $item): void
    {
        $this->ensureDraftPurchase($item);
    }

    public function updating(PurchaseItem $item): void
    {
        $this->ensureDraftPurchase($item);
    }

    public function deleting(PurchaseItem $item): void
    {
        $this->ensureDraftPurchase($item);
    }

    private function ensureDraftPurchase(PurchaseItem $item): void
    {
        $purchase = $item->purchase ?? Purchase::query()->find($item->purchase_id);

        if ($purchase && $purchase->status !== 'draft') {
            throw ValidationException::withMessages([
                'purchase' => 'Item hanya dapat diubah selama pembelian masih berstatus draft.',
            ]);
        }
    }
}
