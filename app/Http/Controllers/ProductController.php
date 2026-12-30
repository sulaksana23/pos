<?php

namespace App\Http\Controllers;

use App\Http\Requests\Product\ProductRequest;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\BranchPrice;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductPhoto;
use App\Models\RecipeItem;
use App\Models\StockAdjustment;
use App\Models\StockCountItem;
use App\Services\RecipeService;
use App\Services\StockService;
use App\Support\Barcode;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(private readonly StockService $stock, private readonly RecipeService $recipes) {}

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
                $query->where(fn ($q) => $q->where('name', 'like', $term)
                    ->orWhere('sku', 'like', $term)
                    ->orWhere('barcode', 'like', $term));
            })
            ->when($request->filled('category'), fn ($query) => $query->where('category', $request->string('category')))
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();
        $this->recipes->portions($this->stock->localize($products->getCollection()));

        $summary = [
            'total' => Product::count(),
            'low' => $this->stock->low()->count(),
            'inactive' => Product::where('is_active', false)->count(),
        ];

        $categories = Category::query()->orderBy('name')->pluck('name');

        return view('products.index', ['products' => $products, 'summary' => $summary, 'categories' => $categories]);
    }

    /**
     * Lembar label barcode; produk tanpa barcode memakai SKU.
     */
    public function labels(): View
    {
        $products = $this->stock->localize(Product::query()->where('is_active', true)->orderBy('name')->get())
            ->map(function (Product $product): array {
                $code = $product->barcode ?? $product->sku;

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'code' => $code,
                    'price' => Money::rupiah($product->price),
                    'stock' => $product->stock,
                    'svg' => Barcode::svg($code),
                ];
            });

        return view('products.labels', compact('products'));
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
    public function store(ProductRequest $request): RedirectResponse
    {
        $product = Product::create($request->productData());
        $this->stock->shift(Branch::currentId(), $product->id, (int) $product->stock);
        $this->savePhoto($product, $request);

        return redirect()->route('products.index')->with('success', 'Produk berhasil ditambahkan.');
    }

    /**
     * Show the form for editing a product.
     */
    public function edit(Product $product): View
    {
        // Hanya stoknya yang per cabang; formulir ini mengubah harga bersama.
        $product->setAttribute('stock', $this->stock->here($product));

        return view('products.edit', [
            'product' => $product,
            'branches' => Branch::query()->active()->orderBy('id')->get(),
            'branchPrices' => BranchPrice::where('product_id', $product->id)->pluck('price', 'branch_id'),
            'categoryOptions' => $this->categoryOptions($product->category),
            'recipe' => $product->recipeItems()->with('ingredient')->get(),
            'ingredients' => Product::query()->where('is_ingredient', true)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'unit_name', 'cost']),
        ]);
    }

    /**
     * Update the given product.
     */
    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $validated = $request->productData();

        DB::transaction(function () use ($product, $validated, $request) {
            $locked = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $before = $this->stock->here($locked);
            $change = (int) $validated['stock'] - $before;
            $priceBefore = ['price' => (int) $locked->price, 'cost' => (int) $locked->cost];

            $locked->update([...$validated, 'stock' => (int) $locked->stock + $change]);
            $this->stock->shift(Branch::currentId(), $locked->id, $change);

            $this->saveBranchPrices($locked, $request->branchPrices());
            $this->savePhoto($locked, $request);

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

        $uses = RecipeItem::query()->where('ingredient_id', $product->id)->with('product')->first();

        if ($uses !== null || StockCountItem::query()->where('product_id', $product->id)->exists()) {
            return redirect()->route('products.index')->with('error', $uses !== null
                ? "{$product->name} masih dipakai di resep {$uses->product->name}. Hapus dulu dari resepnya."
                : "{$product->name} sudah pernah dihitung di stok opname. Nonaktifkan saja.");
        }

        ActivityLog::record('product.delete', "Hapus produk {$product->name} ({$product->sku})", null, [
            'sku' => $product->sku,
            'name' => $product->name,
            'price' => (int) $product->price,
        ]);

        $product->delete();

        return redirect()->route('products.index')->with('success', 'Produk berhasil dihapus.');
    }

    private function savePhoto(Product $product, ProductRequest $request): void
    {
        $file = $request->file('photo');

        if ($file !== null) {
            $bytes = (string) $file->get();
            ProductPhoto::updateOrCreate(
                ['product_id' => $product->id],
                ['mime' => (string) $file->getMimeType(), 'data' => base64_encode($bytes)],
            );
            $product->update(['image' => route('products.photo', [$product->id, 'v' => substr(md5($bytes), 0, 8)], false)]);
        } elseif ($request->boolean('remove_photo')) {
            ProductPhoto::query()->where('product_id', $product->id)->delete();
            $product->update(['image' => null]);
        }
    }

    /**
     * @param  array<int, ?int>  $prices  harga per id cabang; null kembali ke harga bersama
     */
    private function saveBranchPrices(Product $product, array $prices): void
    {
        $current = BranchPrice::where('product_id', $product->id)->pluck('price', 'branch_id');

        foreach (Branch::whereKey(array_keys($prices))->get() as $branch) {
            $before = $current[$branch->id] ?? null;
            $after = $prices[$branch->id];

            if ($before === $after) {
                continue;
            }

            if ($after === null) {
                BranchPrice::where('product_id', $product->id)->where('branch_id', $branch->id)->delete();
            } else {
                BranchPrice::updateOrCreate(['branch_id' => $branch->id, 'product_id' => $product->id], ['price' => $after]);
            }

            ActivityLog::record('product.price_change', "Ubah harga {$product->name} di {$branch->name}", $product, [
                'before' => ['price' => $before],
                'after' => ['price' => $after],
            ]);
        }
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
}
