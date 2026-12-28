<?php

namespace App\Http\Requests\Concerns;

use App\Services\ModifierResolver;

/**
 * Gabungkan baris keranjang `items` yang produk, satuan, catatan, dan pilihan modifiernya sama.
 * Produk sama dengan catatan atau modifier berbeda tetap jadi baris terpisah.
 */
trait MergesCartLines
{
    /**
     * @return array<int, array{product_id: int, qty: int, discount: int, note: ?string, modifier_ids: array<int, int>, unit_id: ?int}>
     */
    public function cartLines(): array
    {
        $lines = [];

        foreach ($this->validated('items') as $item) {
            $note = filled($item['note'] ?? null) ? trim((string) $item['note']) : null;
            $modifierKey = ModifierResolver::key($item['modifier_ids'] ?? null);
            $unitId = filled($item['unit_id'] ?? null) ? (int) $item['unit_id'] : null;
            $key = $item['product_id'].'|'.$unitId.'|'.($note ?? '').'|'.$modifierKey;

            $lines[$key] ??= [
                'product_id' => (int) $item['product_id'],
                'qty' => 0,
                'discount' => 0,
                'note' => $note,
                'modifier_ids' => $modifierKey === '' ? [] : array_map('intval', explode(',', $modifierKey)),
                'unit_id' => $unitId,
            ];

            $lines[$key]['qty'] += (int) $item['qty'];
            $lines[$key]['discount'] += (int) ($item['discount'] ?? 0);
        }

        return array_values($lines);
    }
}
