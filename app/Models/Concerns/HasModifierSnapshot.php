<?php

namespace App\Models\Concerns;

use App\Support\Money;

/**
 * Baris item yang menyimpan snapshot varian/modifier di kolom JSON `modifiers`.
 */
trait HasModifierSnapshot
{
    /**
     * Ringkasan pilihan, mis. "Large, Extra Shot (+Rp 5.000)".
     */
    public function modifierSummary(): ?string
    {
        $modifiers = $this->modifiers ?? [];

        if ($modifiers === []) {
            return null;
        }

        return collect($modifiers)
            ->map(fn (array $modifier) => $modifier['name'].((int) ($modifier['price'] ?? 0) > 0 ? ' (+'.Money::rupiah($modifier['price']).')' : ''))
            ->implode(', ');
    }

    /**
     * ID modifier yang dipilih (urut) untuk mengisi ulang keranjang.
     *
     * @return array<int, int>
     */
    public function modifierIds(): array
    {
        return collect($this->modifiers ?? [])->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
    }
}
