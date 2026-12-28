<?php

namespace App\Models;

use App\Support\StoreClock;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class Promotion extends Model
{
    /**
     * Beli `buy_qty`, dapat `free_qty` barang yang sama tanpa bayar.
     */
    public const FREE_ITEMS = 'free_items';

    /**
     * Potongan `percent` persen, biasanya antara `start_time` dan `end_time`.
     */
    public const PERCENT = 'percent';

    public const KINDS = [
        self::FREE_ITEMS => 'Beli X gratis Y',
        self::PERCENT => 'Diskon persen',
    ];

    protected $fillable = [
        'name',
        'kind',
        'product_id',
        'category',
        'buy_qty',
        'free_qty',
        'percent',
        'starts_on',
        'ends_on',
        'start_time',
        'end_time',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'buy_qty' => 'integer',
            'free_qty' => 'integer',
            'percent' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_active' => 'boolean',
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
     * Promo yang berlaku pada $at (bawaannya sekarang) menurut jam toko.
     *
     * @return Collection<int, self>
     */
    public static function running(?CarbonInterface $at = null): Collection
    {
        $local = $at?->copy()->setTimezone(StoreClock::timezone()) ?? StoreClock::now();
        $today = Carbon::parse($local->toDateString());
        $time = $local->format('H:i');

        return self::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get()
            ->filter(fn (self $promotion) => $promotion->runsAt($today, $time))
            ->values();
    }

    /**
     * Promo dengan potongan terbesar untuk satu baris, paling banyak sebesar yang masih harus dibayar.
     *
     * @param  Collection<int, self>  $running
     * @return array{promotion: self, discount: int}|null
     */
    public static function best(Collection $running, Product $product, int $unitPrice, int $qty, int $left): ?array
    {
        $best = null;

        foreach ($running as $promotion) {
            $discount = $promotion->covers($product) ? min($promotion->discountFor($unitPrice, $qty), $left) : 0;

            if ($discount > ($best['discount'] ?? 0)) {
                $best = ['promotion' => $promotion, 'discount' => $discount];
            }
        }

        return $best;
    }

    public function runsAt(CarbonInterface $date, string $time): bool
    {
        $day = $date->toDateString();

        if (! $this->is_active
            || ($this->starts_on !== null && $day < $this->starts_on->toDateString())
            || ($this->ends_on !== null && $day > $this->ends_on->toDateString())) {
            return false;
        }

        if ($this->start_time === null || $this->end_time === null) {
            return true;
        }

        // Jam selesai yang lebih awal berarti promo melewati tengah malam.
        return $this->start_time <= $this->end_time
            ? $time >= $this->start_time && $time < $this->end_time
            : $time >= $this->start_time || $time < $this->end_time;
    }

    public function covers(Product $product): bool
    {
        if ($this->product_id !== null) {
            return $this->product_id === $product->id;
        }

        return $this->category === null || $this->category === $product->category;
    }

    public function discountFor(int $unitPrice, int $qty): int
    {
        if ($this->kind === self::PERCENT) {
            return intdiv($unitPrice * $qty * $this->percent, 100);
        }

        if ($this->buy_qty < 1 || $this->free_qty < 1) {
            return 0;
        }

        return intdiv($qty, $this->buy_qty + $this->free_qty) * $this->free_qty * $unitPrice;
    }

    public function label(): string
    {
        return $this->kind === self::PERCENT
            ? "Diskon {$this->percent}%"
            : "Beli {$this->buy_qty} gratis {$this->free_qty}";
    }
}
