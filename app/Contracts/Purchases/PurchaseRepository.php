<?php

namespace App\Contracts\Purchases;

use App\Models\Purchase;

interface PurchaseRepository
{
    public function lockForUpdate(int $purchaseId): Purchase;

    public function updateStatus(Purchase $purchase, string $status): Purchase;
}
