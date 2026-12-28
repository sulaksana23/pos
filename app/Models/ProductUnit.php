<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * Kemasan lebih besar dari sebuah produk dengan harga sendiri, mis. Dus isi 24.
 */
class ProductUnit extends Model
{
    protected $fillable = [
        'product_id',
        'name',
        'qty',
        'price',
        'barcode',
    ];

    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'qty' => 'integer',
            'price' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Satuan yang dipakai baris-baris ini, menurut id. Satuan milik produk lain ditolak.
     *
     * @param  iterable<array{product_id: int|string, unit_id?: int|string|null, ...}>  $lines
     * @return Collection<int, self>
     */
    public static function forLines(iterable $lines): Collection
    {
        $lines = collect($lines)->filter(fn (array $line) => filled($line['unit_id'] ?? null));
        $units = self::query()->findMany($lines->pluck('unit_id'))->keyBy('id');

        foreach ($lines as $line) {
            if ($units->get((int) $line['unit_id'])?->product_id !== (int) $line['product_id']) {
                throw ValidationException::withMessages([
                    'items' => 'Satuan produk tidak ditemukan. Muat ulang halaman lalu coba lagi.',
                ]);
            }
        }

        return $units;
    }

    /**
     * Nama di struk dan tiket dapur, mis. "Mi Instan (Dus)".
     */
    public function nameOn(string $productName): string
    {
        return "{$productName} ({$this->name})";
    }
}
