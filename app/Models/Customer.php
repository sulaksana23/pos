<?php

namespace App\Models;

use App\Models\Concerns\BranchScope;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'phone',
        'email',
        'note',
        'points',
        'debt',
        'credit_limit',
    ];

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'debt' => 'integer',
            'credit_limit' => 'integer',
        ];
    }

    /**
     * @return HasMany<Transaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class)->withoutGlobalScope(BranchScope::class);
    }

    /**
     * @return HasMany<DebtPayment, $this>
     */
    public function debtPayments(): HasMany
    {
        return $this->hasMany(DebtPayment::class)->withoutGlobalScope(BranchScope::class);
    }

    /**
     * Data ringkas untuk layar kasir.
     *
     * @return array{id: int, name: string, phone: ?string, points: int, debt: int, credit_limit: ?int}
     */
    public function toPayload(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'points' => (int) $this->points,
            'debt' => (int) $this->debt,
            'credit_limit' => $this->credit_limit,
        ];
    }
}
