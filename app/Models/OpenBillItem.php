<?php

namespace App\Models;

use App\Models\Concerns\HasModifierSnapshot;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<int, array{id: int, group: string, name: string, price: int}>|null $modifiers Snapshot varian/modifier yang dipilih (kolom JSON).
 */
class OpenBillItem extends Model
{
    use HasModifierSnapshot;

    protected $fillable = [
        'open_bill_id',
        'product_id',
        'product_name',
        'product_category',
        'price',
        'qty',
        'discount',
        'note',
        'modifiers',
    ];

    protected function casts(): array
    {
        return [
            'modifiers' => 'array',
            'price' => 'integer',
            'qty' => 'integer',
            'discount' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<OpenBill, $this>
     */
    public function openBill(): BelongsTo
    {
        return $this->belongsTo(OpenBill::class);
    }

    public function netSubtotal(): int
    {
        return max(0, $this->price * $this->qty - $this->discount);
    }
}
