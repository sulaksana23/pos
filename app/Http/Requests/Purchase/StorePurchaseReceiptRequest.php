<?php

namespace App\Http\Requests\Purchase;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi satu kedatangan barang: jumlah dan tanggal kedaluwarsa per item PO. Tanpa `qty`, semua sisanya diterima.
 */
class StorePurchaseReceiptRequest extends FormRequest
{
    /**
     * Otorisasi ditangani middleware `admin` di route.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'qty' => ['nullable', 'array'],
            'qty.*' => ['nullable', 'integer', 'min:0'],
            'expires' => ['nullable', 'array'],
            'expires.*' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<int, int>|null
     */
    public function quantities(): ?array
    {
        $qty = $this->validated('qty');

        return $qty === null ? null : array_map(intval(...), $qty);
    }
}
