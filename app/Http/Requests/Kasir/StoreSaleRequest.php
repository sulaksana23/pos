<?php

namespace App\Http\Requests\Kasir;

use App\Http\Requests\Concerns\MergesCartLines;
use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\Transaction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi checkout penjualan dari layar kasir.
 */
class StoreSaleRequest extends FormRequest
{
    use MergesCartLines;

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
        $choices = array_keys(Transaction::SALE_CHOICES);

        $tablesConfigured = DiningTable::query()->exists();

        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.discount' => ['nullable', 'integer', 'min:0'],
            'items.*.note' => ['nullable', 'string', 'max:255'],
            'items.*.modifier_ids' => ['nullable', 'array', 'max:20'],
            'items.*.modifier_ids.*' => ['integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'cash' => ['nullable', 'integer', 'min:0', 'required_without:payments'],
            'payments' => ['nullable', 'array', 'min:1', 'required_without:cash'],
            'payments.*.method' => ['required', 'string', Rule::in($choices)],
            'payments.*.amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'payments.*.qris_charge_id' => ['nullable', 'integer'],
            'discount' => ['nullable', 'integer', 'min:0'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'payment_method' => ['nullable', Rule::in($choices)],
            'order_type' => ['nullable', Rule::in(array_keys(Transaction::ORDER_TYPES))],
            'table_number' => $tablesConfigured
                ? ['nullable', Rule::exists('dining_tables', 'number')->where('branch_id', Branch::currentId())]
                : ['nullable', 'string', 'max:20'],
            'customer_name' => ['nullable', 'string', 'max:100'],
            'order_note' => ['nullable', 'string', 'max:255'],
            'open_bill_id' => ['nullable', 'integer', Rule::exists('open_bills', 'id')->where('branch_id', Branch::currentId())],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'redeem_points' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'voucher_code' => ['nullable', 'string', 'max:32'],
        ];
    }
}
