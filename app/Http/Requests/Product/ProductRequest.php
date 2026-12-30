<?php

namespace App\Http\Requests\Product;

use App\Models\Product;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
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
            'barcode' => ['nullable', 'string', 'max:64', 'regex:/^[\x21-\x7E]+$/', Rule::unique('products', 'barcode')->ignore($product?->id)],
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
            'wholesale_min_qty' => ['nullable', 'integer', 'min:2', 'max:999', 'required_with:wholesale_price'],
            'wholesale_price' => ['nullable', 'integer', 'min:0', 'lt:price', 'required_with:wholesale_min_qty'],
            'cost' => ['nullable', 'integer', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'stock_alert' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'is_ingredient' => ['nullable', 'boolean', function (string $attribute, mixed $value, Closure $fail) use ($product): void {
                if ($value && $product?->recipeItems()->exists()) {
                    $fail('Bahan baku tidak bisa punya resep. Hapus dulu resepnya.');
                }
            }],
            'unit_name' => ['nullable', 'string', 'max:20'],
            'photo' => ['nullable', 'mimetypes:image/jpeg,image/png,image/webp', 'max:1024'],
            'remove_photo' => ['nullable', 'boolean'],
            'branch_prices' => ['nullable', 'array'],
            'branch_prices.*' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo.mimetypes' => 'Foto harus berupa JPG, PNG, atau WebP.',
            'photo.max' => 'Ukuran foto paling besar 1 MB.',
            'category.exists' => 'Pilih kategori dari daftar master kategori yang aktif.',
            'branch_prices.*.min' => 'Harga cabang tidak boleh kurang dari 0.',
            'barcode.unique' => 'Barcode ini sudah dipakai produk lain.',
            'barcode.regex' => 'Barcode hanya boleh berisi huruf, angka, dan simbol tanpa spasi.',
            'wholesale_min_qty.required_with' => 'Isi jumlah minimal untuk harga grosir.',
            'wholesale_price.required_with' => 'Isi harga grosirnya.',
            'wholesale_price.lt' => 'Harga grosir harus lebih murah dari harga jual.',
        ];
    }

    /**
     * Data produk siap simpan dengan nilai default. Produk baru aktif bila checkbox tidak dikirim.
     *
     * @return array{sku: string, barcode: ?string, name: string, category: ?string, price: int, wholesale_min_qty: ?int, wholesale_price: ?int, cost: int, stock: int, stock_alert: int, is_active: bool, is_ingredient: bool, unit_name: ?string}
     */
    public function productData(): array
    {
        $validated = Arr::except($this->validated(), ['branch_prices', 'photo', 'remove_photo']);

        return [
            ...$validated,
            'barcode' => $validated['barcode'] ?? null,
            'category' => $validated['category'] ?? null,
            'wholesale_min_qty' => isset($validated['wholesale_min_qty']) ? (int) $validated['wholesale_min_qty'] : null,
            'wholesale_price' => isset($validated['wholesale_price']) ? (int) $validated['wholesale_price'] : null,
            'cost' => (int) ($validated['cost'] ?? 0),
            'stock_alert' => (int) ($validated['stock_alert'] ?? 5),
            'is_active' => $this->boolean('is_active', $this->product() === null),
            'is_ingredient' => $this->boolean('is_ingredient', (bool) $this->product()?->is_ingredient),
            'unit_name' => array_key_exists('unit_name', $validated) ? $validated['unit_name'] : $this->product()?->unit_name,
        ];
    }

    /**
     * @return array<int, ?int>
     */
    public function branchPrices(): array
    {
        return array_map(fn ($price) => filled($price) ? (int) $price : null, $this->validated('branch_prices') ?? []);
    }

    private function product(): ?Product
    {
        $product = $this->route('product');

        return $product instanceof Product ? $product : null;
    }
}
