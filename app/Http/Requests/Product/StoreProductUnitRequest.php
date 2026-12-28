<?php

namespace App\Http\Requests\Product;

use App\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi satuan pak/dus untuk sebuah produk.
 */
class StoreProductUnitRequest extends FormRequest
{
    /**
     * Error ditampilkan di bagian Satuan, terpisah dari formulir produk.
     */
    protected $errorBag = 'unit';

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
        /** @var Product $product */
        $product = $this->route('product');

        return [
            'name' => ['required', 'string', 'max:20', Rule::unique('product_units', 'name')->where('product_id', $product->id)],
            'qty' => ['required', 'integer', 'min:2', 'max:100000'],
            'price' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'barcode' => [
                'nullable', 'string', 'max:64', 'regex:/^[\x21-\x7E]+$/',
                Rule::unique('product_units', 'barcode'),
                Rule::unique('products', 'barcode'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'Produk ini sudah punya satuan dengan nama itu.',
            'barcode.unique' => 'Barcode ini sudah dipakai produk atau satuan lain.',
            'barcode.regex' => 'Barcode hanya boleh berisi huruf, angka, dan simbol tanpa spasi.',
        ];
    }
}
