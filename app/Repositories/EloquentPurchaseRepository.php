<?php

namespace App\Repositories;

use App\Contracts\Purchases\PurchaseRepository;
use App\Models\Purchase;

final class EloquentPurchaseRepository implements PurchaseRepository
{
    public function lockForUpdate(int $purchaseId): Purchase
    {
        return Purchase::query()
            ->lockForUpdate()
            ->findOrFail($purchaseId);
    }

    public function updateStatus(Purchase $purchase, string $status): Purchase
    {
        $purchase->update(['status' => $status]);

        return $purchase->fresh(['items']);
    }
}
