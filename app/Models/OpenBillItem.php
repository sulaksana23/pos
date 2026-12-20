<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpenBillItem extends Model
{
    protected $fillable = [
        'open_bill_id',
        'product_id',
        'product_name',
        'product_category',
        'price',
        'qty',
        'discount',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'qty' => 'integer',
            'discount' => 'integer',
        ];
    }

    public function openBill(): BelongsTo
    {
        return $this->belongsTo(OpenBill::class);
    }

    public function netSubtotal(): int
    {
        return max(0, $this->price * $this->qty - $this->discount);
    }
}
