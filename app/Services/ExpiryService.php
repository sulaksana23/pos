<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductBatch;
use App\Support\StoreClock;
use Illuminate\Support\Collection;

/**
 * Sisa stok per tanggal kedaluwarsa.
 */
class ExpiryService
{
    /**
     * Berapa hari sebelumnya dashboard mulai memperingatkan.
     */
    public const WARNING_DAYS = 30;

    /**
     * Tanggal yang masih punya stok, terlama lebih dulu, dengan atribut `remaining` dan `days_left`.
     *
     * Penjualan tidak mencatat tanggal mana yang terjual, jadi tanggal terlama dianggap terjual
     * lebih dulu: stok sekarang dibagikan mulai dari tanggal terjauh.
     *
     * @return Collection<int, ProductBatch>
     */
    public function remaining(): Collection
    {
        $today = StoreClock::today();
        $stock = [];

        return ProductBatch::query()
            ->with('product')
            ->orderByDesc('expires_at')
            ->orderByDesc('id')
            ->get()
            ->each(function (ProductBatch $batch) use (&$stock, $today) {
                $available = $stock[$batch->product_id] ?? max(0, (int) $batch->product->stock);
                $qty = min($batch->qty, $available);
                $stock[$batch->product_id] = $available - $qty;

                $batch->setAttribute('remaining', $qty);
                $batch->setAttribute('days_left', (int) $today->diffInDays($batch->expires_at));
            })
            ->filter(fn (ProductBatch $batch) => $batch->getAttribute('remaining') > 0)
            ->reverse()
            ->values();
    }

    /**
     * Buang jumlah yang sudah terjual dari catatan tanggal. Panggil saat produk terkunci dan sebelum
     * stoknya bertambah, agar stok baru tidak dianggap stok lama.
     */
    public function settle(Product $product): void
    {
        $available = max(0, (int) $product->stock);

        ProductBatch::query()
            ->where('product_id', $product->id)
            ->orderByDesc('expires_at')
            ->orderByDesc('id')
            ->get()
            ->each(function (ProductBatch $batch) use (&$available) {
                $qty = min($batch->qty, $available);
                $available -= $qty;

                if ($qty !== $batch->qty) {
                    $this->setQty($batch, $qty);
                }
            });
    }

    public function setQty(ProductBatch $batch, int $qty): void
    {
        if ($qty > 0) {
            $batch->update(['qty' => $qty]);
        } else {
            $batch->delete();
        }
    }
}
