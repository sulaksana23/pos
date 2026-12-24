<?php

namespace App\Models;

use App\Models\Concerns\HasModifierSnapshot;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KitchenTicketItem extends Model
{
    use HasModifierSnapshot;

    protected $fillable = [
        'kitchen_ticket_id',
        'product_id',
        'product_name',
        'product_category',
        'qty',
        'note',
        'modifiers',
    ];

    protected function casts(): array
    {
        return [
            'modifiers' => 'array',
            'qty' => 'integer',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(KitchenTicket::class, 'kitchen_ticket_id');
    }
}
