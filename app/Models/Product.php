<?php

namespace App\Models;

use App\Models\Concerns\BranchScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = [
        'sku',
        'barcode',
        'name',
        'category',
        'image',
        'price',
        'wholesale_min_qty',
        'wholesale_price',
        'cost',
        'stock',
        'stock_alert',
        'is_active',
        'is_ingredient',
        'unit_name',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'wholesale_min_qty' => 'integer',
            'wholesale_price' => 'integer',
            'cost' => 'integer',
            'stock' => 'integer',
            'stock_alert' => 'integer',
            'is_active' => 'boolean',
            'is_ingredient' => 'boolean',
        ];
    }

    /**
     * Grup varian/modifier yang bisa dipilih untuk produk ini.
     *
     * @return BelongsToMany<ModifierGroup, $this>
     */
    public function modifierGroups(): BelongsToMany
    {
        return $this->belongsToMany(ModifierGroup::class)->orderBy('modifier_groups.name');
    }

    /**
     * Satuan lebih besar (pak, dus) dengan harga sendiri, dari isi paling sedikit.
     *
     * @return HasMany<ProductUnit, $this>
     */
    public function units(): HasMany
    {
        return $this->hasMany(ProductUnit::class)->orderBy('qty');
    }

    /**
     * Bahan yang dipakai satu porsi produk ini.
     *
     * @return HasMany<RecipeItem, $this>
     */
    public function recipeItems(): HasMany
    {
        return $this->hasMany(RecipeItem::class)->orderBy('id');
    }

    /**
     * Yang bisa dipesan pelanggan: aktif dan bukan bahan baku.
     *
     * @param  Builder<self>  $query
     */
    public function scopeForSale(Builder $query): void
    {
        $query->where('is_active', true)->where('is_ingredient', false);
    }

    /**
     * @return HasMany<TransactionItem, $this>
     */
    public function transactionItems(): HasMany
    {
        return $this->hasMany(TransactionItem::class);
    }

    /**
     * @return HasMany<StockAdjustment, $this>
     */
    public function stockAdjustments(): HasMany
    {
        return $this->hasMany(StockAdjustment::class)->withoutGlobalScope(BranchScope::class);
    }

    /**
     * Harga satuan sebelum tambahan varian bila dibeli sebanyak ini.
     */
    public function priceFor(int $qty): int
    {
        if ($this->wholesale_min_qty !== null && $this->wholesale_price !== null && $qty >= $this->wholesale_min_qty) {
            return $this->wholesale_price;
        }

        return (int) $this->price;
    }

    /**
     * Apakah stok sudah mencapai batas menipis?
     */
    public function isLowStock(): bool
    {
        return $this->stock <= $this->stock_alert;
    }
}
