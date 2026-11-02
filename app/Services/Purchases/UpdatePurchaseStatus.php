<?php

namespace App\Services\Purchases;

use App\Contracts\Purchases\PurchaseRepository;
use App\Models\Purchase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdatePurchaseStatus
{
    private const TRANSITIONS = [
        'draft' => ['ordered', 'cancelled'],
        'ordered' => ['received', 'cancelled'],
    ];

    public function __construct(
        private readonly PurchaseRepository $purchases,
    ) {}

    public function transition(int $purchaseId, string $targetStatus): Purchase
    {
        return DB::transaction(function () use ($purchaseId, $targetStatus): Purchase {
            $purchase = $this->purchases->lockForUpdate($purchaseId);
            $allowed = self::TRANSITIONS[$purchase->status] ?? [];

            if (!in_array($targetStatus, $allowed, true)) {
                throw ValidationException::withMessages([
                    'purchase' => 'Perubahan status pembelian tidak valid.',
                ]);
            }

            // PurchaseObserver adds stock when the ordered purchase becomes received.
            return $this->purchases->updateStatus($purchase, $targetStatus);
        });
    }
}
