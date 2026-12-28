<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductUnit;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReturn;
use App\Models\StockAdjustment;
use App\Support\RetryOnDuplicate;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Isi PO, penerimaan bertahap (GRN), penutupan sisa, dan retur ke supplier (RTV).
 */
class PurchasingService
{
    public function __construct(private readonly StockService $stock, private readonly ExpiryService $expiry) {}

    /**
     * Simpan isi PO, satuan pak diubah ke biji, lalu kembalikan totalnya. Harus di dalam DB::transaction.
     *
     * @param  array<int, array{product_id: int|string, qty: int|string, cost: int|string, expires_at?: ?string, unit_id?: int|string|null}>  $rows
     */
    public function writeItems(Purchase $purchase, array $rows): int
    {
        $units = ProductUnit::forLines($rows);
        $names = Product::query()->whereIn('id', collect($rows)->pluck('product_id'))->pluck('name', 'id');
        $total = 0;

        foreach ($rows as $row) {
            $unit = $units->get((int) ($row['unit_id'] ?? 0));

            $size = $unit->qty ?? 1;
            $subtotal = (int) $row['qty'] * (int) $row['cost'];
            $total += $subtotal;

            $purchase->items()->create([
                'product_id' => (int) $row['product_id'],
                'product_name' => $names[(int) $row['product_id']],
                'qty' => (int) $row['qty'] * $size,
                'cost' => intdiv((int) $row['cost'] + intdiv($size, 2), $size),
                'subtotal' => $subtotal,
                'expires_at' => $row['expires_at'] ?? null,
                'unit_id' => $unit?->id,
                'unit_name' => $unit?->name,
                'unit_qty' => $size,
            ]);
        }

        return $total;
    }

    /**
     * Catat kedatangan barang: stok bertambah dan harga beli menjadi rata-rata tertimbang. Kiriman yang
     * kurang membuat PO tetap menunggu sisanya.
     *
     * @param  array<int, int>|null  $quantities  biji per id item PO; null berarti semua sisanya datang
     * @param  array<int, ?string>  $expires  tanggal kedaluwarsa per id item PO
     */
    public function receive(Purchase $purchase, int $userId, ?array $quantities = null, array $expires = [], ?string $note = null): PurchaseReceipt
    {
        return RetryOnDuplicate::transaction(function () use ($purchase, $userId, $quantities, $expires, $note) {
            [$purchase, $items] = $this->lock($purchase);

            if (! $purchase->awaitsGoods()) {
                self::refuse('Pembelian ini sudah diterima penuh atau dibatalkan.');
            }

            if ($purchase->isPastNotAfter()) {
                self::refuse('PO sudah lewat batas tanggal terima. Tutup sisanya atau buat PO baru.');
            }

            $quantities = array_filter(
                $quantities ?? $items->map(fn (PurchaseItem $item) => $item->outstandingQty())->all(),
                fn (int $qty) => $qty > 0,
            );

            if ($quantities === []) {
                self::refuse('Isi jumlah barang yang datang.');
            }

            foreach ($quantities as $itemId => $qty) {
                $item = $items->get($itemId) ?? self::refuse('Barang ini tidak ada di PO.');

                if ($qty > $item->outstandingQty()) {
                    self::refuse("{$item->product_name} melebihi sisa pesanan ({$item->outstandingQty()}).");
                }
            }

            $receipt = PurchaseReceipt::create([
                'purchase_id' => $purchase->id,
                'code' => PurchaseReceipt::nextCode(),
                'user_id' => $userId,
                'note' => $note,
            ]);

            foreach ($quantities as $itemId => $qty) {
                $item = $items->get($itemId);
                $expiresAt = array_key_exists($itemId, $expires) ? $expires[$itemId] : $item->expires_at;

                $this->stockUp($purchase, $receipt, $item, $qty, $userId);

                if ($expiresAt) {
                    ProductBatch::create([
                        'product_id' => $item->product_id,
                        'purchase_id' => $purchase->id,
                        'expires_at' => $expiresAt,
                        'qty' => $qty,
                    ]);
                }

                $receipt->items()->create([
                    'purchase_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'qty' => $qty,
                    'expires_at' => $expiresAt,
                ]);

                $item->update([
                    'received_qty' => $item->received_qty + $qty,
                    'expires_at' => $expiresAt ?? $item->expires_at,
                ]);
            }

            $purchase->update([
                'status' => $items->every(fn (PurchaseItem $item) => $item->outstandingQty() === 0)
                    ? Purchase::STATUS_RECEIVED
                    : Purchase::STATUS_PARTIALLY_RECEIVED,
                'received_at' => now(),
                'received_by' => $userId,
            ]);

            return $receipt;
        });
    }

    /**
     * Batalkan PO yang barangnya belum datang; kembalikan uang yang sudah terlanjur dibayar.
     */
    public function cancel(Purchase $purchase): int
    {
        return DB::transaction(function () use ($purchase) {
            [$locked] = $this->lock($purchase);

            if ($locked->status !== Purchase::STATUS_ORDERED) {
                self::refuse('Hanya pesanan yang belum diterima yang bisa dibatalkan.');
            }

            $locked->update(['status' => Purchase::STATUS_CANCELLED]);

            return (int) $locked->paid_amount;
        });
    }

    /**
     * Berhenti menunggu sisa kiriman: tagihan mengikuti barang yang datang. Hasilnya nilai yang dihapus.
     */
    public function closeShort(Purchase $purchase): int
    {
        return DB::transaction(function () use ($purchase) {
            [$locked, $items] = $this->lock($purchase);

            if ($locked->status !== Purchase::STATUS_PARTIALLY_RECEIVED) {
                self::refuse('Hanya PO yang diterima sebagian yang bisa ditutup.');
            }

            $total = 0;

            foreach ($items as $item) {
                $value = $item->valueOf($item->received_qty);
                $total += $value;
                $item->update(['qty' => $item->received_qty, 'subtotal' => $value]);
            }

            $dropped = $locked->total - $total;
            $locked->update(['status' => Purchase::STATUS_RECEIVED, 'total' => $total]);

            return $dropped;
        });
    }

    /**
     * Kembalikan barang yang sudah diterima ke supplier: stok berkurang dan hutang terpotong senilai barangnya.
     *
     * @param  array<int, int>  $quantities  biji per id item PO
     */
    public function returnToVendor(Purchase $purchase, int $userId, string $reason, ?string $note, array $quantities): PurchaseReturn
    {
        return RetryOnDuplicate::transaction(function () use ($purchase, $userId, $reason, $note, $quantities) {
            [$purchase, $items] = $this->lock($purchase);

            if ($purchase->status === Purchase::STATUS_CANCELLED) {
                self::refuse('Pembelian yang dibatalkan tidak bisa diretur.');
            }

            $quantities = array_filter($quantities, fn (int $qty) => $qty > 0);

            if ($quantities === []) {
                self::refuse('Isi jumlah barang yang dikembalikan.');
            }

            $return = PurchaseReturn::create([
                'purchase_id' => $purchase->id,
                'code' => PurchaseReturn::nextCode(),
                'user_id' => $userId,
                'reason' => $reason,
                'note' => $note,
            ]);
            $total = 0;

            foreach ($quantities as $itemId => $qty) {
                $item = $items->get($itemId) ?? self::refuse('Barang ini tidak ada di PO.');

                if ($qty > $item->returnableQty()) {
                    self::refuse("{$item->product_name} hanya bisa diretur paling banyak {$item->returnableQty()}.");
                }

                $product = Product::query()->lockForUpdate()->findOrFail($item->product_id);
                $before = $this->stock->here($product);

                if ($qty > $before) {
                    self::refuse("Stok {$item->product_name} di cabang ini tinggal {$before}.");
                }

                // Dihitung dari jumlah kumulatif supaya retur semua barang pas dengan tagihannya.
                $subtotal = $item->valueOf($item->returned_qty + $qty) - $item->valueOf($item->returned_qty);
                $total += $subtotal;

                $this->expiry->take($product, $qty);
                $this->stock->change($product->id, -$qty);
                $this->record($product, $userId, $before, -$qty, 'supplier_return', "Retur {$return->code} ({$purchase->code})");

                $return->items()->create([
                    'purchase_item_id' => $item->id,
                    'product_id' => $product->id,
                    'product_name' => $item->product_name,
                    'qty' => $qty,
                    'cost' => $item->cost,
                    'subtotal' => $subtotal,
                ]);

                $item->update(['returned_qty' => $item->returned_qty + $qty]);
            }

            $return->update(['total' => $total]);
            $purchase->update(['returned_total' => $purchase->returned_total + $total]);

            return $return;
        });
    }

    private function stockUp(Purchase $purchase, PurchaseReceipt $receipt, PurchaseItem $item, int $qty, int $userId): void
    {
        $product = Product::query()->lockForUpdate()->findOrFail($item->product_id);
        $this->expiry->settle($product);
        $before = $this->stock->here($product);
        // Harga beli dipakai bersama, jadi rata-ratanya dihitung dari stok semua cabang dan barang di jalan.
        $base = max(0, (int) $product->stock + $this->stock->onTheWay($product->id));

        $product->update([
            'cost' => (int) round(($base * (int) $product->cost + $item->valueOf($qty)) / ($base + $qty)),
        ]);
        $this->stock->change($product->id, $qty);
        $this->record($product, $userId, $before, $qty, 'purchase', "Pembelian {$purchase->code} ({$receipt->code})");
    }

    private function record(Product $product, int $userId, int $before, int $change, string $reason, string $note): void
    {
        StockAdjustment::create([
            'product_id' => $product->id,
            'user_id' => $userId,
            'qty_before' => $before,
            'qty_change' => $change,
            'qty_after' => $before + $change,
            'reason' => $reason,
            'note' => $note,
        ]);
    }

    /**
     * @return array{0: Purchase, 1: Collection<int, PurchaseItem>} PO terkunci dan itemnya menurut id
     */
    private function lock(Purchase $purchase): array
    {
        $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);

        return [$locked, $locked->items()->orderBy('id')->get()->keyBy('id')];
    }

    private static function refuse(string $message): never
    {
        throw ValidationException::withMessages(['items' => $message]);
    }
}
