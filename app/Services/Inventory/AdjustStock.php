<?php

namespace App\Services\Inventory;

use App\Contracts\Inventory\StockRepository;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AdjustStock
{
    public function __construct(
        private readonly StockRepository $stocks,
    ) {}

    public function handle(
        int $productId,
        int $warehouseId,
        int $countedQuantity,
        string $notes,
        ?int $userId,
    ): StockMovement {
        if ($countedQuantity < 0) {
            throw ValidationException::withMessages([
                'counted_quantity' => 'Jumlah hasil stok opname tidak boleh negatif.',
            ]);
        }

        if (trim($notes) === '' || mb_strlen($notes) > 1000) {
            throw ValidationException::withMessages([
                'notes' => 'Alasan penyesuaian wajib diisi, maksimal 1.000 karakter.',
            ]);
        }

        if (!$userId) {
            throw ValidationException::withMessages([
                'adjustment' => 'Sesi pengguna tidak valid. Silakan masuk kembali.',
            ]);
        }

        return DB::transaction(function () use (
            $productId,
            $warehouseId,
            $countedQuantity,
            $notes,
            $userId,
        ): StockMovement {
            $productIsActive = Product::query()
                ->whereKey($productId)
                ->where('is_active', true)
                ->exists();
            $warehouseIsActive = Warehouse::query()
                ->whereKey($warehouseId)
                ->where('is_active', true)
                ->exists();

            if (!$productIsActive || !$warehouseIsActive) {
                throw ValidationException::withMessages([
                    'adjustment' => 'Produk atau gudang tidak ditemukan atau tidak aktif.',
                ]);
            }

            $balances = $this->stocks->lockBalances($productId, [$warehouseId]);
            $stock = $balances->get($warehouseId);

            if (!$stock) {
                throw new \RuntimeException('Saldo stok gudang tidak dapat dikunci.');
            }

            if ($countedQuantity < (int) $stock->reserved_qty) {
                throw ValidationException::withMessages([
                    'counted_quantity' => 'Jumlah fisik tidak boleh lebih kecil dari stok yang sudah dicadangkan.',
                ]);
            }

            $delta = $countedQuantity - (int) $stock->quantity;

            if ($delta === 0) {
                throw ValidationException::withMessages([
                    'counted_quantity' => 'Stok fisik sama dengan catatan sistem. Tidak ada penyesuaian.',
                ]);
            }

            $stock->quantity = $countedQuantity;
            $stock->save();

            return $this->stocks->createMovement([
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'type' => 'adjustment',
                'qty' => $delta,
                'reference' => 'ADJ-' . now()->format('Ymd') . '-' . Str::upper(Str::random(6)),
                'notes' => trim($notes),
                'created_by' => $userId,
            ]);
        });
    }
}
