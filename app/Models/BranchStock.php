<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Stok produk di cabang selain cabang pertama.
 */
class BranchStock extends Model
{
    protected $fillable = ['branch_id', 'product_id', 'qty'];

    protected function casts(): array
    {
        return ['qty' => 'integer'];
    }
}
