<?php

namespace App\Http\Requests\Transaction;

use App\Models\Transaction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi filter daftar riwayat transaksi.
 */
class TransactionFilterRequest extends FormRequest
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
            'q' => ['nullable', 'string', 'max:64'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in([Transaction::STATUS_COMPLETED, Transaction::STATUS_VOID])],
        ];
    }
}
