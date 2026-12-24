<?php

namespace App\Http\Requests\Setting;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi pengaturan toko.
 */
class UpdateSettingRequest extends FormRequest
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
            'store_name' => ['required', 'string', 'max:100'],
            'store_address' => ['nullable', 'string', 'max:255'],
            'store_phone' => ['nullable', 'string', 'max:30'],
            'receipt_footer' => ['nullable', 'string', 'max:255'],
            'default_tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'loyalty_earn_per' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'loyalty_point_value' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ];
    }

    /**
     * Nilai pengaturan siap simpan (semua berupa string, sudah dirapikan).
     *
     * @return array{store_name: string, store_address: string, store_phone: string, receipt_footer: string, default_tax_rate: string, loyalty_earn_per: string, loyalty_point_value: string}
     */
    public function settings(): array
    {
        $validated = $this->validated();

        return [
            'store_name' => trim($validated['store_name']),
            'store_address' => trim((string) ($validated['store_address'] ?? '')),
            'store_phone' => trim((string) ($validated['store_phone'] ?? '')),
            'receipt_footer' => trim((string) ($validated['receipt_footer'] ?? '')),
            'default_tax_rate' => (string) round((float) $validated['default_tax_rate'], 2),
            'loyalty_earn_per' => (string) (int) ($validated['loyalty_earn_per'] ?? 0),
            'loyalty_point_value' => (string) (int) ($validated['loyalty_point_value'] ?? 0),
        ];
    }
}
