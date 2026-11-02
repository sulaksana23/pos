<?php

namespace App\Services\Inventory;

use App\Contracts\Inventory\StockRepository;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TransferStock
{
    public function __construct(
        private readonly StockRepository $stocks,
    ) {}

    public function handle(
        int $productId,
        int $fromWarehouseId,
        int $toWarehouseId,
        int $quantity,
        ?string $notes,
        ?int $userId,
    ): StockMovement {
        if ($fromWarehouseId === $toWarehouseId) {
            throw ValidationException::withMessages([
                'to_warehouse_id' => 'Gudang asal dan tujuan harus berbeda.',
            ]);
        }

        if ($quantity < 1) {
            throw ValidationException::withMessages([
                'quantity' => 'Jumlah transfer minimal 1.',
            ]);
        }

        if (!$userId) {
            throw ValidationException::withMessages([
                'transfer' => 'Sesi pengguna tidak valid. Silakan masuk kembali.',
            ]);
        }

        return DB::transaction(function () use (
            $productId,
            $fromWarehouseId,
            $toWarehouseId,
            $quantity,
            $notes,
            $userId,
        ): StockMovement {
            $product = Product::query()
                ->whereKey($productId)
                ->where('is_active', true)
                ->first();

            if (!$product) {
                throw ValidationException::withMessages([
                    'product_id' => 'Produk tidak ditemukan atau sudah nonaktif.',
                ]);
            }

            $activeWarehouseIds = Warehouse::query()
                ->whereIn('id', [$fromWarehouseId, $toWarehouseId])
                ->where('is_active', true)
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            if (count($activeWarehouseIds) !== 2) {
                throw ValidationException::withMessages([
                    'from_warehouse_id' => 'Pilih gudang asal dan tujuan yang aktif.',
                ]);
            }

            $balances = $this->stocks->lockBalances(
                $productId,
                [$fromWarehouseId, $toWarehouseId],
            );
            $source = $balances->get($fromWarehouseId);
            $destination = $balances->get($toWarehouseId);

            if (!$source || !$destination) {
                throw new \RuntimeException('Saldo stok gudang tidak dapat dikunci.');
            }

            $available = (int) $source->quantity - (int) $source->reserved_qty;

            if ($available < $quantity) {
                throw ValidationException::withMessages([
                    'quantity' => "Stok tersedia hanya {$available}.",
                ]);
            }

            $source->quantity = (int) $source->quantity - $quantity;
            $destination->quantity = (int) $destination->quantity + $quantity;
            $source->save();
            $destination->save();

            return $this->stocks->createMovement([
                'product_id' => $productId,
                'warehouse_id' => $fromWarehouseId,
                'from_warehouse_id' => $fromWarehouseId,
                'to_warehouse_id' => $toWarehouseId,
                'type' => 'transfer',
                'qty' => $quantity,
                'reference' => 'TRF-' . now()->format('Ymd') . '-' . Str::upper(Str::random(6)),
                'notes' => $notes,
                'created_by' => $userId,
            ]);
        });
    }
}
