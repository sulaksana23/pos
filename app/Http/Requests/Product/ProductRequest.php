<?php

namespace App\Http\Requests\Product;

use App\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi tambah & ubah produk.
 */
class ProductRequest extends FormRequest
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
        $product = $this->product();

        return [
            'sku' => ['required', 'string', 'max:32', Rule::unique('products', 'sku')->ignore($product?->id)],
            'name' => ['required', 'string', 'max:255'],
            'category' => [
                'nullable',
                'string',
                'max:64',
                // Saat mengubah, produk boleh tetap memakai kategorinya sekarang walau kategori itu sudah dinonaktifkan.
                Rule::exists('categories', 'name')->where(
                    fn ($query) => $query->where('is_active', true)
                        ->when($product, fn ($query) => $query->orWhere('name', (string) $product->category))
                ),
            ],
            'price' => ['required', 'integer', 'min:0'],
            'cost' => ['nullable', 'integer', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'stock_alert' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['category.exists' => 'Pilih kategori dari daftar master kategori yang aktif.'];
    }

    /**
     * Data produk siap simpan dengan nilai default. Produk baru aktif bila checkbox tidak dikirim.
     *
     * @return array{sku: string, name: string, category: ?string, price: int, cost: int, stock: int, stock_alert: int, is_active: bool}
     */
    public function productData(): array
    {
        $validated = $this->validated();

        return [
            ...$validated,
            'category' => $validated['category'] ?? null,
            'cost' => (int) ($validated['cost'] ?? 0),
            'stock_alert' => (int) ($validated['stock_alert'] ?? 5),
            'is_active' => $this->boolean('is_active', $this->product() === null),
        ];
    }

    private function product(): ?Product
    {
        $product = $this->route('product');

        return $product instanceof Product ? $product : null;
    }
}
