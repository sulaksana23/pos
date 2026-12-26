<?php

namespace App\Http\Requests\Shift;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi uang masuk/keluar laci.
 */
class StoreMovementRequest extends FormRequest
{
    /**
     * Otorisasi ditangani CashierShiftController.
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
            'direction' => ['required', 'in:in,out'],
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'note' => ['required', 'string', 'max:255'],
        ];
    }
}
