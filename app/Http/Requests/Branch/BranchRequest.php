<?php

namespace App\Http\Requests\Branch;

use App\Models\Branch;
use App\Models\Setting;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi tambah/ubah cabang.
 */
class BranchRequest extends FormRequest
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
        $branch = $this->route('branch');

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('branches', 'name')->ignore($branch instanceof Branch ? $branch->id : null)],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'timezone' => ['nullable', Rule::in(array_keys(Setting::TIMEZONES))],
            'printer_host' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-:]+$/'],
            'business_type' => ['nullable', Rule::in(array_keys(Branch::BUSINESS_TYPES))],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['printer_host.regex' => 'Alamat IP/host printer tidak valid.'];
    }
}
