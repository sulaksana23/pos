<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockTransfer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pindahkan stok, beserta tanggal kedaluwarsanya, dari cabang yang dibuka ke cabang lain.
 */
class TransferService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly ExpiryService $expiry,
    ) {}

    /**
     * @param  array<int, int>  $quantities  jumlah per id produk
     */
    public function send(Branch $destination, array $quantities, ?string $note, int $userId): StockTransfer
    {
        $origin = Branch::current();
        ksort($quantities);

        return DB::transaction(function () use ($origin, $destination, $quantities, $note, $userId) {
            $transfer = StockTransfer::create([
                'from_branch_id' => $origin->id,
                'to_branch_id' => $destination->id,
                'user_id' => $userId,
                'note' => $note,
            ]);

            foreach ($quantities as $productId => $qty) {
                $product = Product::query()->lockForUpdate()->findOrFail($productId);
                $here = $this->stock->at($origin->id, $product);
                $there = $this->stock->at($destination->id, $product);

                if ($qty > $here) {
                    throw ValidationException::withMessages(['items' => "Stok {$product->name} di {$origin->name} hanya {$here}."]);
                }

                $this->expiry->handOver($product, $qty, $destination->id);
                $this->stock->shift($origin->id, $product->id, -$qty);
                $this->stock->shift($destination->id, $product->id, $qty);

                $transfer->items()->create(['product_id' => $product->id, 'product_name' => $product->name, 'qty' => $qty]);

                foreach ([
                    [$origin->id, $here, -$qty, "Dikirim ke {$destination->name}"],
                    [$destination->id, $there, $qty, "Dikirim dari {$origin->name}"],
                ] as [$branchId, $before, $change, $reason]) {
                    StockAdjustment::create([
                        'branch_id' => $branchId,
                        'product_id' => $product->id,
                        'user_id' => $userId,
                        'qty_before' => $before,
                        'qty_change' => $change,
                        'qty_after' => $before + $change,
                        'reason' => 'transfer',
                        'note' => $reason,
                    ]);
                }
            }

            return $transfer;
        });
    }
}
