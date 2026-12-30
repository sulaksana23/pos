<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Transaction;
use App\Models\TransactionReturn;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ReturnService
{
    public function __construct(private DebtService $debts, private RecipeService $recipes) {}

    /**
     * Catat retur barang untuk transaksi yang sudah dikunci dengan lockForUpdate
     * di dalam DB::transaction. Stok produk yang diretur ditambahkan kembali.
     *
     * @param  array<int, int>  $requested  transaction_item_id => qty
     */
    public function record(Transaction $locked, array $requested, string $reason, int $userId): TransactionReturn
    {
        $items = $locked->items()->get()->keyBy('id');
        $existingReturns = $locked->returns()->with('items')->get();

        $returnedQty = [];
        $returnedQtyTotal = 0;
        $returnedItemDiscountByItem = [];

        foreach ($existingReturns as $existingReturn) {
            foreach ($existingReturn->items as $returnItem) {
                $returnedQty[$returnItem->transaction_item_id] = ($returnedQty[$returnItem->transaction_item_id] ?? 0)
                    + $returnItem->qty;
                $returnedQtyTotal += $returnItem->qty;
                $returnedItemDiscountByItem[$returnItem->transaction_item_id] =
                    ($returnedItemDiscountByItem[$returnItem->transaction_item_id] ?? 0) + $returnItem->discount_share;
            }
        }

        $returnedGross = (int) $existingReturns->sum('gross_amount');
        $returnedDiscount = (int) $existingReturns->sum('discount_share');
        $returnedTax = (int) $existingReturns->sum('tax_share');
        $returnedRefund = (int) $existingReturns->sum('refund_total');
        $returnedCost = (int) $existingReturns->sum('cost_total');
        $returnedItemDiscount = (int) array_sum($returnedItemDiscountByItem);

        $itemDiscountTotal = (int) $items->sum('discount');
        $orderDiscount = max(0, (int) $locked->discount - $itemDiscountTotal);

        $grossReturn = 0;
        $costReturn = 0;
        $qtyReturnSum = 0;
        $itemDiscountReturn = 0;
        $rows = [];

        foreach ($requested as $itemId => $qty) {
            $item = $items->get($itemId);

            if (! $item) {
                throw ValidationException::withMessages([
                    'items' => 'Ada barang yang tidak ditemukan pada transaksi ini.',
                ]);
            }

            $returnedBefore = $returnedQty[$itemId] ?? 0;
            $remaining = $item->qty - $returnedBefore;

            if ($qty > $remaining) {
                throw ValidationException::withMessages([
                    'items' => "Jumlah retur {$item->product_name} melebihi sisa yang bisa diretur ({$remaining}).",
                ]);
            }

            // Porsi diskon item yang diretur proporsional terhadap qty.
            // Retur yang menghabiskan sisa item mengambil sisa diskon itemnya.
            $alreadyShared = $returnedItemDiscountByItem[$itemId] ?? 0;
            $remainingItemDiscount = max(0, (int) $item->discount - $alreadyShared);
            $returnedAfter = $returnedBefore + $qty;
            $lineDiscountShare = $returnedAfter >= $item->qty
                ? $remainingItemDiscount
                : max(0, min($remainingItemDiscount, (int) round($item->discount * $returnedAfter / $item->qty) - $alreadyShared));

            $grossReturn += $item->price * $qty;
            $costReturn += $item->cost * $qty;
            $qtyReturnSum += $qty;
            $itemDiscountReturn += $lineDiscountShare;

            $rows[] = [
                'transaction_item_id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product_name,
                'price' => $item->price,
                'cost' => $item->cost,
                'qty' => $qty,
                'subtotal' => $item->price * $qty,
                'discount_share' => $lineDiscountShare,
            ];
        }

        $originalQtyTotal = (int) $items->sum('qty');
        $remainingGross = max(0, $locked->subtotal - $returnedGross);
        $remainingDiscount = max(0, $locked->discount - $returnedDiscount);
        $remainingTax = max(0, $locked->tax - $returnedTax);
        $remainingRefund = max(0, $locked->total - $returnedRefund);

        $isFullReturn = ($returnedQtyTotal + $qtyReturnSum) >= $originalQtyTotal;

        if ($isFullReturn) {
            // Retur terakhir: habiskan sisa pembagian diskon/pajak agar totalnya pas.
            $grossReturn = $remainingGross;
            $discountShare = $remainingDiscount;
            $taxShare = $remainingTax;
            $refundTotal = $remainingRefund;
        } else {
            $returnedOrderDiscount = max(0, $returnedDiscount - $returnedItemDiscount);
            $remainingOrderDiscount = max(0, $orderDiscount - $returnedOrderDiscount);
            $orderDiscountShare = 0;
            $taxShare = 0;

            if ($locked->subtotal > 0) {
                $cumulativeGross = $returnedGross + $grossReturn;
                $cumulativeOrderDiscount = (int) round($orderDiscount * $cumulativeGross / $locked->subtotal);
                $orderDiscountShare = max(0, min($remainingOrderDiscount, $cumulativeOrderDiscount - $returnedOrderDiscount));
            }

            $discountShare = $itemDiscountReturn + $orderDiscountShare;

            $netSales = $locked->subtotal - $locked->discount;

            if ($netSales > 0 && $locked->tax > 0) {
                $cumulativeNet = ($returnedGross + $grossReturn) - ($returnedDiscount + $discountShare);
                $cumulativeTax = (int) round($locked->tax * $cumulativeNet / $netSales);
                $taxShare = max(0, min($remainingTax, $cumulativeTax - $returnedTax));
            }

            $refundTotal = max(0, $grossReturn - $discountShare + $taxShare);
            $refundTotal = min($refundTotal, $remainingRefund);
        }

        $debtReduction = $this->debts->reduceForReturn($locked, $refundTotal);

        $points = $this->settlePoints($locked, $existingReturns, $isFullReturn, $returnedGross + $grossReturn);

        $return = $locked->returns()->create([
            'user_id' => $userId,
            'reason' => $reason,
            'gross_amount' => $grossReturn,
            'discount_share' => $discountShare,
            'tax_share' => $taxShare,
            'refund_total' => $refundTotal,
            'debt_reduction' => $debtReduction,
            'cost_total' => $costReturn,
            'points_deducted' => $points['deducted'],
            'points_restored' => $points['restored'],
        ]);

        foreach ($rows as $row) {
            $return->items()->create($row);
            $this->recipes->change($row['product_id'], $row['qty'] * $items->get($row['transaction_item_id'])->unit_qty);
        }

        return $return;
    }

    /**
     * Tarik poin yang didapat dan kembalikan poin yang ditukar, sebanding dengan nilai barang yang sudah diretur.
     * Poin yang terlanjur dipakai pelanggan tidak ditagih; saldonya berhenti di 0.
     *
     * @param  Collection<int, TransactionReturn>  $earlier
     * @return array{deducted: int, restored: int}
     */
    private function settlePoints(Transaction $sale, Collection $earlier, bool $isFullReturn, int $returnedGross): array
    {
        $customer = $sale->customer_id && ($sale->points_earned > 0 || $sale->points_redeemed > 0)
            ? Customer::query()->lockForUpdate()->find($sale->customer_id)
            : null;

        if ($customer === null) {
            return ['deducted' => 0, 'restored' => 0];
        }

        $share = fn (int $points): int => $isFullReturn || $sale->subtotal <= 0
            ? $points
            : intdiv($points * $returnedGross, $sale->subtotal);

        $restored = max(0, $share($sale->points_redeemed) - (int) $earlier->sum('points_restored'));
        $due = max(0, $share($sale->points_earned) - (int) $earlier->sum('points_deducted'));
        $deducted = min($due, $customer->points + $restored);

        $customer->update(['points' => $customer->points + $restored - $deducted]);

        return ['deducted' => $deducted, 'restored' => $restored];
    }
}
