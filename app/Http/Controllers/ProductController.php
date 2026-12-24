<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockAdjustment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends Controller
{
    /**
     * Display a listing of products.
     */
    public function index(Request $request): View
    {
        $products = Product::query()
            ->withExists('transactionItems')
            ->withExists('stockAdjustments')
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('sku', 'like', $term));
            })
            ->when($request->filled('category'), fn ($query) => $query->where('category', $request->string('category')))
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        $summary = [
            'total' => Product::count(),
            'low' => Product::where('is_active', true)->whereColumn('stock', '<=', 'stock_alert')->count(),
            'inactive' => Product::where('is_active', false)->count(),
        ];

        $categories = Category::query()->orderBy('name')->pluck('name');

        return view('products.index', ['products' => $products, 'summary' => $summary, 'categories' => $categories]);
    }

    /**
     * Show the form for creating a product.
     */
    public function create(): View
    {
        return view('products.create', ['categoryOptions' => $this->categoryOptions()]);
    }

    /**
     * Store a newly created product.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:32', 'unique:products'],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:64', Rule::exists('categories', 'name')->where('is_active', true)],
            'price' => ['required', 'integer', 'min:0'],
            'cost' => ['nullable', 'integer', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'stock_alert' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ], $this->categoryMessages());

        $validated['cost'] ??= 0;
        $validated['stock_alert'] ??= 5;
        $validated['is_active'] = $request->boolean('is_active', true);

        Product::create($validated);

        return redirect()->route('products.index')->with('success', 'Produk berhasil ditambahkan.');
    }

    /**
     * Show the form for editing a product.
     */
    public function edit(Product $product): View
    {
        return view('products.edit', [
            'product' => $product,
            'categoryOptions' => $this->categoryOptions($product->category),
        ]);
    }

    /**
     * Update the given product.
     */
    public function update(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:32', 'unique:products,sku,'.$product->id],
            'name' => ['required', 'string', 'max:255'],
            'category' => [
                'nullable',
                'string',
                'max:64',
                // Produk boleh tetap memakai kategorinya sekarang walau kategori itu sudah dinonaktifkan.
                Rule::exists('categories', 'name')->where(
                    fn ($query) => $query->where('is_active', true)->orWhere('name', (string) $product->category)
                ),
            ],
            'price' => ['required', 'integer', 'min:0'],
            'cost' => ['nullable', 'integer', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'stock_alert' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ], $this->categoryMessages());

        $validated['cost'] ??= 0;
        $validated['stock_alert'] ??= 5;
        $validated['is_active'] = $request->boolean('is_active');

        DB::transaction(function () use ($product, $validated, $request) {
            $locked = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $before = (int) $locked->stock;
            $priceBefore = ['price' => (int) $locked->price, 'cost' => (int) $locked->cost];

            $locked->update($validated);

            $priceAfter = ['price' => (int) $locked->price, 'cost' => (int) $locked->cost];

            if ($priceAfter !== $priceBefore) {
                ActivityLog::record('product.price_change', "Ubah harga {$locked->name}", $locked, [
                    'before' => $priceBefore,
                    'after' => $priceAfter,
                ]);
            }

            // Perubahan stok lewat form produk ikut tercatat di riwayat penyesuaian stok.
            if ((int) $validated['stock'] !== $before) {
                StockAdjustment::create([
                    'product_id' => $locked->id,
                    'user_id' => $request->user()->id,
                    'qty_before' => $before,
                    'qty_change' => (int) $validated['stock'] - $before,
                    'qty_after' => (int) $validated['stock'],
                    'reason' => 'other',
                    'note' => 'Diubah lewat form edit produk',
                ]);
            }
        });

        return redirect()->route('products.index')->with('success', 'Produk berhasil diperbarui.');
    }

    /**
     * Remove the given product.
     */
    public function destroy(Product $product): RedirectResponse
    {
        if ($product->transactionItems()->exists() || $product->stockAdjustments()->exists()) {
            return redirect()->route('products.index')->with(
                'error',
                "Produk {$product->name} sudah punya riwayat transaksi atau penyesuaian stok. Nonaktifkan saja agar tidak tampil di kasir."
            );
        }

        ActivityLog::record('product.delete', "Hapus produk {$product->name} ({$product->sku})", null, [
            'sku' => $product->sku,
            'name' => $product->name,
            'price' => (int) $product->price,
        ]);

        $product->delete();

        return redirect()->route('products.index')->with('success', 'Produk berhasil dihapus.');
    }

    /**
     * Pilihan kategori untuk form produk: kategori aktif ditambah kategori produk saat ini.
     *
     * @return Collection<int, string>
     */
    private function categoryOptions(?string $currentCategory = null): Collection
    {
        return Category::query()
            ->where(fn ($query) => $query->where('is_active', true)->when(
                filled($currentCategory),
                fn ($query) => $query->orWhere('name', $currentCategory)
            ))
            ->orderBy('name')
            ->pluck('name');
    }

    /**
     * @return array<string, string>
     */
    private function categoryMessages(): array
    {
        return ['category.exists' => 'Pilih kategori dari daftar master kategori yang aktif.'];
    }
}
