<?php

namespace App\Http\Requests\Purchase;

use App\Models\Purchase;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi filter daftar pembelian.
 */
class PurchaseFilterRequest extends FormRequest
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
            'status' => ['nullable', Rule::in(array_keys(Purchase::STATUSES))],
            'supplier_id' => ['nullable', 'integer'],
            'unpaid' => ['nullable', 'boolean'],
        ];
    }
}
