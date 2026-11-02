<?php

namespace App\Data;

final readonly class CheckoutSaleData
{
    /**
     * @param array<int, array{product_id:mixed, qty:mixed, discount?:mixed}> $items
     */
    public function __construct(
        public int $warehouseId,
        public ?int $customerId,
        public int $userId,
        public string $paymentMethod,
        public array $items,
        public mixed $discount,
        public mixed $tax,
        public mixed $paidAmount,
        public string $notes = '',
    ) {}
}
