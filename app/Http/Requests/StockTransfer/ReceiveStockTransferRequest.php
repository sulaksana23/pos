<?php

namespace App\Http\Requests\StockTransfer;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Jumlah yang sampai, per id barang kiriman.
 */
class ReceiveStockTransferRequest extends FormRequest
{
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
            'received' => ['required', 'array'],
            'received.*' => ['required', 'integer', 'min:0'],
        ];
    }
}
