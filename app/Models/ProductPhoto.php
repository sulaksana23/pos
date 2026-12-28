<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Foto produk; `data` berisi gambarnya dalam base64.
 */
class ProductPhoto extends Model
{
    protected $fillable = ['product_id', 'mime', 'data'];
}
