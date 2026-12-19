<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    public const CATEGORIES = [
        'listrik' => 'Listrik',
        'sewa' => 'Sewa tempat',
        'gaji' => 'Gaji karyawan',
        'bahan' => 'Bahan baku',
        'transport' => 'Transportasi',
        'perlengkapan' => 'Perlengkapan',
        'lainnya' => 'Lainnya',
    ];

    protected $fillable = [
        'date',
        'category',
        'description',
        'amount',
        'note',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'amount' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst((string) $this->category);
    }
}
