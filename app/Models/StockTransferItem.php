<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockTransferItem extends Model
{
    protected $fillable = ['stock_transfer_id', 'product_id', 'product_name', 'qty', 'qty_received'];

    protected function casts(): array
    {
        return ['product_id' => 'integer', 'qty' => 'integer', 'qty_received' => 'integer'];
    }

    /**
     * @return HasMany<StockTransferBatch, $this>
     */
    public function batches(): HasMany
    {
        return $this->hasMany(StockTransferBatch::class)->orderBy('expires_at')->orderBy('id');
    }

    public function label(): string
    {
        $short = $this->qty_received === null ? 0 : $this->qty - $this->qty_received;

        return $short > 0
            ? "{$this->product_name} (".Money::number($this->qty_received).' dari '.Money::number($this->qty).', kurang '.Money::number($short).')'
            : "{$this->product_name} (".Money::number($this->qty).')';
    }
}
