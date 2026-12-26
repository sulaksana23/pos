<?php

namespace App\Http\Requests\Purchase;

use App\Support\StoreClock;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi pembuatan pesanan pembelian (PO).
 */
class StorePurchaseRequest extends FormRequest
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
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where('is_active', true)],
            'ordered_at' => ['required', 'date', 'before_or_equal:'.StoreClock::today()->toDateString()],
            'due_date' => ['nullable', 'date', 'after_or_equal:ordered_at'],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id', 'distinct'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.cost' => ['required', 'integer', 'min:0', 'max:100000000'],
            'items.*.expires_at' => ['nullable', 'date'],
            'receive_now' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Tambahkan minimal satu barang.',
            'items.*.product_id.distinct' => 'Produk yang sama tidak boleh dimasukkan dua kali.',
        ];
    }
}
