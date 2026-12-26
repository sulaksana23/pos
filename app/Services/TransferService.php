<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockAdjustment;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kiriman stok antarcabang, beserta tanggal kedaluwarsanya. Selama di jalan, barang tidak masuk
 * stok cabang mana pun.
 */
class TransferService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly ExpiryService $expiry,
    ) {}

    /**
     * Keluarkan barang dari cabang yang dibuka untuk dikirim ke cabang lain.
     *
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
                'status' => StockTransfer::SENT,
                'note' => $note,
            ]);

            foreach ($quantities as $productId => $qty) {
                $product = Product::query()->lockForUpdate()->findOrFail($productId);
                $here = $this->stock->here($product);

                if ($qty > $here) {
                    throw ValidationException::withMessages(['items' => "Stok {$product->name} di {$origin->name} hanya {$here}."]);
                }

                $dated = $this->expiry->take($product, $qty);
                $transfer->items()
                    ->create(['product_id' => $product->id, 'product_name' => $product->name, 'qty' => $qty])
                    ->batches()
                    ->createMany($dated);

                $this->adjust($product, $here, -$qty, "Dikirim ke {$destination->name}", $userId);
            }

            return $transfer;
        });
    }

    /**
     * Masukkan barang yang benar-benar sampai ke stok cabang yang dibuka.
     *
     * @param  array<int, int>  $counted  jumlah per id barang kiriman
     */
    public function receive(StockTransfer $transfer, array $counted, int $userId): void
    {
        DB::transaction(function () use ($transfer, $counted, $userId) {
            $transfer = $this->lockSent($transfer);

            foreach ($transfer->items as $item) {
                $qty = $counted[$item->id] ?? $item->qty;

                if ($qty < 0 || $qty > $item->qty) {
                    throw ValidationException::withMessages(['received' => "Jumlah {$item->product_name} harus antara 0 dan {$item->qty}."]);
                }

                $short = $item->qty - $qty;
                $this->unload($item, $qty, "Diterima dari {$transfer->fromBranch->name}".($short > 0 ? ", kurang {$short}" : ''), $userId);
                $item->update(['qty_received' => $qty]);
            }

            $this->finish($transfer, StockTransfer::RECEIVED, $userId);
        });
    }

    /**
     * Kembalikan barang yang masih di jalan ke cabang pengirim.
     */
    public function cancel(StockTransfer $transfer, int $userId): void
    {
        DB::transaction(function () use ($transfer, $userId) {
            $transfer = $this->lockSent($transfer);

            foreach ($transfer->items as $item) {
                $this->unload($item, $item->qty, "Batal dikirim ke {$transfer->toBranch->name}", $userId);
            }

            $this->finish($transfer, StockTransfer::CANCELLED, $userId);
        });
    }

    private function lockSent(StockTransfer $transfer): StockTransfer
    {
        $locked = StockTransfer::query()->lockForUpdate()->findOrFail($transfer->id);

        if (! $locked->isOnTheWay()) {
            throw ValidationException::withMessages(['transfer' => 'Kiriman ini sudah diterima atau dibatalkan.']);
        }

        return $locked->load(['fromBranch', 'toBranch', 'items' => fn ($query) => $query->with('batches')->orderBy('product_id')]);
    }

    /**
     * Tambah barang ke cabang yang dibuka. Bila ada yang kurang, tanggal terlama yang dicatat, agar
     * peringatan kedaluwarsa datang lebih awal, bukan terlambat.
     */
    private function unload(StockTransferItem $item, int $qty, string $note, int $userId): void
    {
        if ($item->product_id === null || $qty === 0) {
            return;
        }

        $product = Product::query()->lockForUpdate()->findOrFail($item->product_id);
        $before = $this->stock->here($product);
        $left = $qty;
        $this->expiry->settle($product);

        foreach ($item->batches as $batch) {
            $arrived = min($batch->qty, $left);

            if ($arrived === 0) {
                break;
            }

            $left -= $arrived;
            ProductBatch::create([
                'product_id' => $product->id,
                'purchase_id' => $batch->purchase_id,
                'expires_at' => $batch->expires_at,
                'qty' => $arrived,
            ]);
        }

        $this->adjust($product, $before, $qty, $note, $userId);
    }

    private function adjust(Product $product, int $before, int $change, string $note, int $userId): void
    {
        $this->stock->change($product->id, $change);

        StockAdjustment::create([
            'product_id' => $product->id,
            'user_id' => $userId,
            'qty_before' => $before,
            'qty_change' => $change,
            'qty_after' => $before + $change,
            'reason' => 'transfer',
            'note' => $note,
        ]);
    }

    private function finish(StockTransfer $transfer, string $status, int $userId): void
    {
        $transfer->update(['status' => $status, 'received_by' => $userId, 'received_at' => now()]);
    }
}
