<?php

namespace App\Models;

use App\Models\Concerns\BranchScope;
use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    /** @use HasFactory<SupplierFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'phone',
        'address',
        'note',
        'is_active',
        'payment_terms',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'payment_terms' => 'integer',
        ];
    }

    /**
     * @return HasMany<Purchase, $this>
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class)->withoutGlobalScope(BranchScope::class);
    }
}
