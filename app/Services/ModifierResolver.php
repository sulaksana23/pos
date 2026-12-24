<?php

namespace App\Services;

use App\Models\Modifier;
use App\Models\Product;
use Illuminate\Support\Collection;

class ModifierResolver
{
    /**
     * Validasi pilihan modifier untuk produk dan hitung harga tambahannya.
     *
     * Melempar HTTP 422 bila modifier bukan milik produk, grup pilih-satu diisi
     * lebih dari satu, atau grup wajib tidak dipilih (kecuali $enforceRequired false).
     *
     * @param  array<int, int|string>|null  $modifierIds
     * @return array{extra: int, modifiers: array<int, array{id: int, group: string, name: string, price: int}>|null, key: string}
     */
    public function resolve(Product $product, ?array $modifierIds, bool $enforceRequired = true): array
    {
        $ids = collect($modifierIds ?? [])->map(fn ($id) => (int) $id)->filter()->unique()->sort()->values();

        $groups = $product->relationLoaded('modifierGroups')
            ? $product->modifierGroups
            : $product->modifierGroups()->where('is_active', true)->with('modifiers')->get();

        $groups = $groups->where('is_active', true);

        /** @var Collection<int, Modifier> $available */
        $available = $groups->flatMap(fn ($group) => $group->modifiers->where('is_active', true))->keyBy('id');

        $unknown = $ids->reject(fn (int $id) => $available->has($id));

        if ($unknown->isNotEmpty()) {
            abort(422, "Pilihan varian/tambahan untuk {$product->name} tidak valid atau sudah tidak tersedia.");
        }

        $selected = $ids->map(fn (int $id) => $available->get($id));

        foreach ($groups as $group) {
            $count = $selected->where('modifier_group_id', $group->id)->count();

            if (! $group->is_multiple && $count > 1) {
                abort(422, "{$group->name} untuk {$product->name} hanya boleh dipilih satu.");
            }

            if ($enforceRequired && $group->is_required && $count === 0 && $group->modifiers->where('is_active', true)->isNotEmpty()) {
                abort(422, "Pilih {$group->name} untuk {$product->name}.");
            }
        }

        $groupNames = $groups->pluck('name', 'id');

        $snapshot = $selected->map(fn (Modifier $modifier) => [
            'id' => $modifier->id,
            'group' => (string) $groupNames->get($modifier->modifier_group_id),
            'name' => $modifier->name,
            'price' => (int) $modifier->price,
        ])->values()->all();

        return [
            'extra' => (int) $selected->sum('price'),
            'modifiers' => $snapshot === [] ? null : $snapshot,
            'key' => $ids->implode(','),
        ];
    }

    /**
     * Kunci pengelompokan baris dari daftar ID modifier.
     *
     * @param  array<int, int|string>|null  $modifierIds
     */
    public static function key(?array $modifierIds): string
    {
        return collect($modifierIds ?? [])->map(fn ($id) => (int) $id)->filter()->unique()->sort()->implode(',');
    }
}
