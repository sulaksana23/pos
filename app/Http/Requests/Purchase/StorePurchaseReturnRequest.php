<?php

namespace App\Http\Requests\Purchase;

use App\Models\PurchaseReturn;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi retur ke supplier, dengan jumlah per item PO.
 */
class StorePurchaseReturnRequest extends FormRequest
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
            'qty' => ['required', 'array'],
            'qty.*' => ['nullable', 'integer', 'min:0'],
            'reason' => ['required', Rule::in(array_keys(PurchaseReturn::REASONS))],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<int, int>
     */
    public function quantities(): array
    {
        return array_map(intval(...), $this->validated('qty'));
    }
}
