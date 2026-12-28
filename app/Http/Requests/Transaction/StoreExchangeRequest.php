<?php

namespace App\Http\Requests\Transaction;

use App\Models\Transaction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi tukar barang dari transaksi.
 */
class StoreExchangeRequest extends FormRequest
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
            'reason' => ['required', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['nullable', 'integer', 'min:0', 'max:999'],
            'replacement' => ['required', 'array', 'min:1'],
            'replacement.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'replacement.*.qty' => ['required', 'integer', 'min:1', 'max:999'],
            'replacement.*.modifier_ids' => ['nullable', 'array', 'max:20'],
            'replacement.*.modifier_ids.*' => ['nullable', 'integer'],
            'payment_method' => ['required', Rule::in(array_keys(Transaction::PAYMENT_CHOICES))],
            'cash' => ['nullable', 'integer', 'min:0', 'required_if:payment_method,cash'],
        ];
    }
}
