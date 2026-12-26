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

    public function __construct(private readonly StockService $stock) {}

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

        $batches = ProductBatch::query()
            ->with('product')
            ->orderByDesc('expires_at')
            ->orderByDesc('id')
            ->get();
        $here = $this->stock->localize($batches->pluck('product')->unique('id')->keyBy('id'));

        return $batches
            ->each(function (ProductBatch $batch) use (&$stock, $here, $today) {
                $available = $stock[$batch->product_id] ?? max(0, (int) $here[$batch->product_id]->stock);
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
        $available = max(0, $this->stock->here($product));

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

    /**
     * Pindahkan tanggal barang yang dikirim ke cabang lain. Stok tanpa tanggal dianggap pergi dulu,
     * lalu tanggal terlama, sama seperti urutan penjualan.
     */
    public function handOver(Product $product, int $qty, int $toBranch): void
    {
        $this->settle($product);

        $batches = ProductBatch::query()->where('product_id', $product->id)->orderBy('expires_at')->orderBy('id')->get();
        $leaving = max(0, $qty - ($this->stock->here($product) - (int) $batches->sum('qty')));

        foreach ($batches as $batch) {
            $moved = min($batch->qty, $leaving);

            if ($moved === 0) {
                break;
            }

            $leaving -= $moved;
            $this->setQty($batch, $batch->qty - $moved);

            ProductBatch::create([
                'branch_id' => $toBranch,
                'product_id' => $product->id,
                'purchase_id' => $batch->purchase_id,
                'expires_at' => $batch->expires_at,
                'qty' => $moved,
            ]);
        }
    }
}
