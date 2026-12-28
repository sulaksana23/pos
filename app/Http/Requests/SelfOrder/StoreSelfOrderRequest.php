<?php

namespace App\Http\Requests\SelfOrder;

use App\Http\Requests\Concerns\MergesCartLines;
use App\Models\Concerns\BranchScope;
use App\Models\DiningTable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi pesanan mandiri pelanggan lewat QR meja.
 */
class StoreSelfOrderRequest extends FormRequest
{
    use MergesCartLines;

    /**
     * Halaman publik via token meja; resolusi token tetap di controller.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Token meja yang salah/nonaktif dibalas 404 sebelum isi pesanan divalidasi.
     */
    protected function prepareForValidation(): void
    {
        $tableIsOpen = DiningTable::withoutGlobalScope(BranchScope::class)
            ->where('public_token', (string) $this->route('token'))
            ->where('is_active', true)
            ->exists();

        abort_unless($tableIsOpen, 404);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'customer_name' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.note' => ['nullable', 'string', 'max:255'],
            'items.*.modifier_ids' => ['nullable', 'array', 'max:20'],
            'items.*.modifier_ids.*' => ['integer'],
        ];
    }
}
