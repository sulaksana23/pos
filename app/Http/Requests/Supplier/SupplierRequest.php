<?php

namespace App\Http\Requests\Supplier;

use App\Models\Supplier;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi tambah & ubah supplier.
 */
class SupplierRequest extends FormRequest
{
    /**
     * Otorisasi ditangani middleware `admin` di route.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Rapikan nama sebelum dicek keunikannya.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['name' => trim((string) $this->input('name'))]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('suppliers', 'name')->ignore($this->supplier()?->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:255'],
            'payment_terms' => ['nullable', 'integer', 'min:0', 'max:365'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Data supplier siap simpan. Supplier baru aktif bila checkbox tidak dikirim.
     *
     * @return array{name: string, phone: ?string, address: ?string, note: ?string, payment_terms: int, is_active: bool}
     */
    public function supplierData(): array
    {
        $validated = $this->validated();

        return [
            'name' => $validated['name'],
            'phone' => filled($validated['phone'] ?? null) ? trim($validated['phone']) : null,
            'address' => filled($validated['address'] ?? null) ? trim($validated['address']) : null,
            'note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
            'payment_terms' => (int) ($validated['payment_terms'] ?? 0),
            'is_active' => $this->boolean('is_active', $this->supplier() === null),
        ];
    }

    private function supplier(): ?Supplier
    {
        $supplier = $this->route('supplier');

        return $supplier instanceof Supplier ? $supplier : null;
    }
}
