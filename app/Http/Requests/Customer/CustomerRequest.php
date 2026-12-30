<?php

namespace App\Http\Requests\Customer;

use App\Models\Customer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi tambah & ubah pelanggan.
 */
class CustomerRequest extends FormRequest
{
    /**
     * Tambah pelanggan terbuka untuk semua pengguna yang login (tambah cepat dari kasir); ubah dibatasi middleware `admin` di route.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Sisakan hanya angka dan tanda + pada no. HP sebelum dicek keunikannya.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone' => filled($this->input('phone')) ? preg_replace('/[^0-9+]/', '', (string) $this->input('phone')) : null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30', Rule::unique('customers', 'phone')->ignore($this->customer()?->id)],
            'email' => ['nullable', 'email', 'max:255'],
            'note' => ['nullable', 'string', 'max:255'],
            'credit_limit' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['phone.unique' => 'No. HP ini sudah terdaftar untuk pelanggan lain.'];
    }

    /**
     * Data pelanggan siap simpan.
     *
     * @return array{name: string, phone: ?string, email: ?string, note: ?string, credit_limit?: ?int}
     */
    public function customerData(): array
    {
        $validated = $this->validated();

        return [
            'name' => trim($validated['name']),
            'phone' => $validated['phone'] ?? null,
            'email' => filled($validated['email'] ?? null) ? trim($validated['email']) : null,
            'note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
        ] + ($this->user()->isAdmin() && array_key_exists('credit_limit', $validated)
            // Kasir bisa menambah pelanggan, tetapi batas kasbon diatur admin.
            ? ['credit_limit' => filled($validated['credit_limit']) ? (int) $validated['credit_limit'] : null]
            : []);
    }

    private function customer(): ?Customer
    {
        $customer = $this->route('customer');

        return $customer instanceof Customer ? $customer : null;
    }
}
