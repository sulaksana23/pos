<?php

namespace App\Http\Requests\Setting;

use App\Models\Setting;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'timezone' => ['sometimes', 'required', Rule::in(array_keys(Setting::TIMEZONES))],
            'require_shift' => ['nullable', 'boolean'],
            'max_cashier_discount' => ['nullable', 'integer', 'min:0', 'max:100'],
            'cash_rounding' => ['nullable', 'integer', Rule::in(Setting::CASH_ROUNDINGS)],
            'default_tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'loyalty_earn_per' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'loyalty_point_value' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'printer_enabled' => ['nullable', 'boolean'],
            'printer_host' => ['nullable', 'required_if_accepted:printer_enabled', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-:]+$/'],
            'printer_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'printer_paper_width' => ['nullable', 'in:58,80'],
            'printer_auto_kitchen' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'printer_host.required_if_accepted' => 'Alamat IP printer wajib diisi bila printer thermal diaktifkan.',
            'printer_host.regex' => 'Alamat IP/host printer tidak valid.',
        ];
    }

    /**
     * Nilai pengaturan siap simpan (semua berupa string, sudah dirapikan).
     *
     * @return array{store_name: string, store_address: string, store_phone: string, receipt_footer: string, timezone?: string, require_shift: string, max_cashier_discount: string, cash_rounding: string, default_tax_rate: string, loyalty_earn_per: string, loyalty_point_value: string, printer_enabled: string, printer_host: string, printer_port: string, printer_paper_width: string, printer_auto_kitchen: string}
     */
    public function settings(): array
    {
        $validated = $this->validated();

        return [
            'store_name' => trim($validated['store_name']),
            'store_address' => trim((string) ($validated['store_address'] ?? '')),
            'store_phone' => trim((string) ($validated['store_phone'] ?? '')),
            'receipt_footer' => trim((string) ($validated['receipt_footer'] ?? '')),
            'require_shift' => $this->boolean('require_shift') ? '1' : '0',
            'max_cashier_discount' => (string) (int) ($validated['max_cashier_discount'] ?? 100),
            'cash_rounding' => (string) (int) ($validated['cash_rounding'] ?? 0),
            'default_tax_rate' => (string) round((float) $validated['default_tax_rate'], 2),
            'loyalty_earn_per' => (string) (int) ($validated['loyalty_earn_per'] ?? 0),
            'loyalty_point_value' => (string) (int) ($validated['loyalty_point_value'] ?? 0),
            'printer_enabled' => $this->boolean('printer_enabled') ? '1' : '0',
            'printer_host' => trim((string) ($validated['printer_host'] ?? '')),
            'printer_port' => (string) (int) ($validated['printer_port'] ?? 9100),
            'printer_paper_width' => (string) ($validated['printer_paper_width'] ?? '80'),
            'printer_auto_kitchen' => $this->boolean('printer_auto_kitchen') ? '1' : '0',
        ] + (isset($validated['timezone']) ? ['timezone' => $validated['timezone']] : []);
    }
}
