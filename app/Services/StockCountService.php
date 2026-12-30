<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\RecipeItem;
use App\Models\StockAdjustment;
use App\Models\StockCount;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stok opname: petugas menghitung tanpa melihat angka sistem, admin menyetujui selisihnya.
 */
class StockCountService
{
    public function __construct(private readonly StockService $stock, private readonly ExpiryService $expiry) {}

    public function start(User $user, ?string $note): StockCount
    {
        if ($open = StockCount::query()->unfinished()->first()) {
            $this->refuse('note', "Stok opname #{$open->id} belum selesai. Lanjutkan atau minta admin membatalkannya.");
        }

        try {
            return DB::transaction(fn () => StockCount::create([
                'user_id' => $user->id,
                'status' => StockCount::COUNTING,
                'note' => filled($note) ? trim($note) : null,
            ]));
        } catch (UniqueConstraintViolationException) {
            $this->refuse('note', 'Stok opname lain baru saja dimulai. Muat ulang halaman ini.');
        }
    }

    /**
     * Catat jumlah di rak sekarang. Menghitung ulang mengganti angka sebelumnya.
     */
    public function record(StockCount $count, int $productId, int $counted): void
    {
        DB::transaction(function () use ($count, $productId, $counted): void {
            $locked = $this->lock($count);

            if ($locked->status !== StockCount::COUNTING) {
                $this->refuse('counted', 'Stok opname ini sudah dikirim dan tidak bisa diubah lagi.');
            }

            $product = Product::query()->findOrFail($productId);

            if (RecipeItem::query()->where('product_id', $product->id)->exists()) {
                $this->refuse('product_id', "{$product->name} dibuat dari resep; hitung bahan bakunya.");
            }

            $locked->items()->updateOrCreate(
                ['product_id' => $product->id],
                ['expected' => $this->stock->here($product), 'counted' => $counted],
            );
        });
    }

    public function submit(StockCount $count): void
    {
        DB::transaction(function () use ($count): void {
            $locked = $this->lock($count);

            if ($locked->status !== StockCount::COUNTING) {
                $this->refuse('count', 'Stok opname ini sudah dikirim.');
            }

            if (! $locked->items()->exists()) {
                $this->refuse('count', 'Hitung minimal satu barang sebelum dikirim.');
            }

            $locked->update(['status' => StockCount::SUBMITTED]);
        });
    }

    /**
     * Terapkan setiap selisih ke stok sekarang dan catat sebagai penyesuaian stok opname.
     */
    public function approve(StockCount $count, User $admin): void
    {
        DB::transaction(function () use ($count, $admin): void {
            $locked = $this->lock($count);

            if ($locked->status !== StockCount::SUBMITTED) {
                $this->refuse('count', 'Hanya stok opname yang sudah dikirim yang bisa disetujui.');
            }

            $items = $locked->items()->orderBy('product_id')->get();
            $value = 0;

            foreach ($items as $item) {
                $difference = $item->difference();

                if ($difference === 0) {
                    continue;
                }

                $product = Product::query()->lockForUpdate()->findOrFail($item->product_id);
                $before = $this->stock->here($product);

                if ($difference > 0) {
                    $this->expiry->settle($product);
                }

                $this->stock->change($product->id, $difference);
                $value += $difference * (int) $product->cost;

                StockAdjustment::create([
                    'product_id' => $product->id,
                    'user_id' => $admin->id,
                    'qty_before' => $before,
                    'qty_change' => $difference,
                    'qty_after' => $before + $difference,
                    'reason' => 'stock_opname',
                    'note' => "Stok opname #{$locked->id}",
                ]);
            }

            $locked->update(['status' => StockCount::APPROVED, 'decided_by' => $admin->id, 'decided_at' => now()]);

            ActivityLog::record('stock_count.approve', "Setujui stok opname #{$locked->id}", $locked, [
                'items' => $items->count(),
                'value' => $value,
            ]);
        });
    }

    public function cancel(StockCount $count, User $admin): void
    {
        DB::transaction(function () use ($count, $admin): void {
            $locked = $this->lock($count);

            if (! $locked->isUnfinished()) {
                $this->refuse('count', 'Stok opname ini sudah selesai.');
            }

            $locked->update(['status' => StockCount::CANCELLED, 'decided_by' => $admin->id, 'decided_at' => now()]);
        });
    }

    private function lock(StockCount $count): StockCount
    {
        return StockCount::query()->lockForUpdate()->findOrFail($count->id);
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
