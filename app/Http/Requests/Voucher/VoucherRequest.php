<?php

namespace App\Http\Requests\Voucher;

use App\Models\Voucher;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi tambah & ubah voucher.
 */
class VoucherRequest extends FormRequest
{
    /**
     * Otorisasi ditangani middleware `admin` di route.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Seragamkan kode voucher (huruf besar, tanpa spasi) sebelum dicek.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['code' => Voucher::normalizeCode((string) $this->input('code'))]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('vouchers', 'code')->ignore($this->voucher()?->id)],
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::in([Voucher::TYPE_NOMINAL, Voucher::TYPE_PERCENT])],
            'value' => ['required', 'integer', 'min:1', Rule::when($this->input('type') === Voucher::TYPE_PERCENT, ['max:100'])],
            'min_spend' => ['nullable', 'integer', 'min:0'],
            'max_discount' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['code.regex' => 'Kode hanya boleh huruf, angka, tanda - dan _.'];
    }

    /**
     * Data voucher siap simpan. Batas potongan hanya berlaku untuk voucher persen.
     *
     * @return array{code: string, name: string, type: string, value: int, min_spend: int, max_discount: ?int, starts_at: ?string, ends_at: ?string, usage_limit: ?int, is_active: bool}
     */
    public function voucherData(): array
    {
        $validated = $this->validated();

        return [
            'code' => $validated['code'],
            'name' => trim($validated['name']),
            'type' => $validated['type'],
            'value' => (int) $validated['value'],
            'min_spend' => (int) ($validated['min_spend'] ?? 0),
            'max_discount' => $validated['type'] === Voucher::TYPE_PERCENT && filled($validated['max_discount'] ?? null) ? (int) $validated['max_discount'] : null,
            'starts_at' => $validated['starts_at'] ?? null,
            'ends_at' => $validated['ends_at'] ?? null,
            'usage_limit' => filled($validated['usage_limit'] ?? null) ? (int) $validated['usage_limit'] : null,
            'is_active' => $this->boolean('is_active'),
        ];
    }

    private function voucher(): ?Voucher
    {
        $voucher = $this->route('voucher');

        return $voucher instanceof Voucher ? $voucher : null;
    }
}
