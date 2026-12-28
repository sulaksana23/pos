<?php

namespace App\Http\Requests\OpenBill;

use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\Transaction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi simpan / ganti isi pesanan terbuka.
 */
class StoreOpenBillRequest extends FormRequest
{
    /**
     * Otorisasi ditangani middleware `auth` di route.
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
        $tablesConfigured = DiningTable::query()->exists();

        return [
            'open_bill_id' => ['nullable', 'integer', Rule::exists('open_bills', 'id')->where('branch_id', Branch::currentId())],
            'order_type' => ['required', Rule::in(array_keys(Transaction::ORDER_TYPES))],
            'table_number' => $tablesConfigured
                ? ['nullable', 'required_if:order_type,dine_in', Rule::exists('dining_tables', 'number')->where('branch_id', Branch::currentId())->where('is_active', true)]
                : ['nullable', 'string', 'max:20'],
            'customer_name' => ['nullable', 'string', 'max:100'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.discount' => ['nullable', 'integer', 'min:0'],
            'items.*.note' => ['nullable', 'string', 'max:255'],
            'items.*.modifier_ids' => ['nullable', 'array', 'max:20'],
            'items.*.modifier_ids.*' => ['integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
        ];
    }
}
