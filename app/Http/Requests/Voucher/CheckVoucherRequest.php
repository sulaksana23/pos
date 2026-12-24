<?php

namespace App\Http\Requests\Voucher;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi cek kode voucher dari layar kasir.
 */
class CheckVoucherRequest extends FormRequest
{
    /**
     * Cek voucher terbuka untuk semua pengguna yang login (dipakai kasir).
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
            'code' => ['required', 'string', 'max:32'],
            'spend' => ['required', 'integer', 'min:0'],
        ];
    }
}
