<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tanggal kedaluwarsa barang yang sedang di jalan.
 */
class StockTransferBatch extends Model
{
    protected $fillable = ['stock_transfer_item_id', 'purchase_id', 'expires_at', 'qty'];

    protected function casts(): array
    {
        return ['expires_at' => 'date', 'qty' => 'integer'];
    }
}
