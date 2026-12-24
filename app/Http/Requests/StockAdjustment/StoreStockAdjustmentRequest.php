<?php

namespace App\Http\Requests\StockAdjustment;

use App\Models\StockAdjustment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi input penyesuaian stok manual. Cek stok cukup tetap di controller (di dalam transaksi).
 */
class StoreStockAdjustmentRequest extends FormRequest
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
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'mode' => ['required', Rule::in(['add', 'subtract', 'set'])],
            'qty' => ['required', 'integer', 'min:0', 'max:1000000'],
            'reason' => ['required', Rule::in(array_keys(StockAdjustment::REASONS))],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
