<?php

namespace App\Http\Requests\OpenBill;

use App\Models\Branch;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi gabung dua pesanan terbuka.
 */
class MergeOpenBillRequest extends FormRequest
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
        return [
            'source_bill_id' => ['required', 'integer', Rule::exists('open_bills', 'id')->where('branch_id', Branch::currentId())],
        ];
    }
}
