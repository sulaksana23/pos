<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Harga jual khusus satu cabang, pengganti harga bersama di produk.
 */
class BranchPrice extends Model
{
    protected $fillable = ['branch_id', 'product_id', 'price'];

    protected function casts(): array
    {
        return ['price' => 'integer'];
    }
}
