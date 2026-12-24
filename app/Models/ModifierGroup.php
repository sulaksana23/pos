<?php

namespace App\Models;

use Database\Factories\ModifierGroupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ModifierGroup extends Model
{
    /** @use HasFactory<ModifierGroupFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'is_multiple',
        'is_required',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_multiple' => 'boolean',
            'is_required' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Modifier, $this>
     */
    public function modifiers(): HasMany
    {
        return $this->hasMany(Modifier::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class);
    }

    public function ruleLabel(): string
    {
        return ($this->is_multiple ? 'Pilih beberapa' : 'Pilih satu').($this->is_required ? ' · wajib' : ' · opsional');
    }

    /**
     * Data grup untuk layar kasir / pesan mandiri (hanya opsi aktif).
     *
     * @return array{id: int, name: string, is_multiple: bool, is_required: bool, options: array<int, array{id: int, name: string, price: int}>}
     */
    public function toPayload(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'is_multiple' => $this->is_multiple,
            'is_required' => $this->is_required,
            'options' => $this->modifiers
                ->where('is_active', true)
                ->map(fn (Modifier $modifier) => [
                    'id' => $modifier->id,
                    'name' => $modifier->name,
                    'price' => (int) $modifier->price,
                ])
                ->values()
                ->all(),
        ];
    }
}
