<?php

namespace App\Http\Requests\Purchase;

use App\Models\Expense;
use App\Support\StoreClock;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi pembayaran hutang ke supplier. Cek sisa hutang tetap di controller (di dalam transaksi).
 */
class StorePurchasePaymentRequest extends FormRequest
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
            'amount' => ['required', 'integer', 'min:1'],
            'paid_at' => ['required', 'date', 'before_or_equal:'.StoreClock::today()->toDateString()],
            'payment_method' => ['required', Rule::in(array_keys(Expense::PAYMENT_METHODS))],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
