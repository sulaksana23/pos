<?php

namespace App\Http\Controllers;

use App\Http\Requests\Category\CategoryRequest;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CategoryController extends Controller
{
    /**
     * Daftar master kategori produk beserta jumlah produknya.
     */
    public function index(): View
    {
        $categories = Category::query()
            ->withCount('products')
            ->orderBy('name')
            ->get();

        $uncategorizedCount = Product::query()
            ->where(fn ($query) => $query->whereNull('category')->orWhere('category', ''))
            ->count();

        return view('categories.index', compact('categories', 'uncategorizedCount'));
    }

    /**
     * Tambah kategori baru.
     */
    public function store(CategoryRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        Category::create([
            'name' => $validated['name'],
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('categories.index')->with('success', 'Kategori berhasil ditambahkan.');
    }

    /**
     * Ubah nama/status kategori. Mengganti nama ikut memperbarui produk yang memakainya.
     */
    public function update(CategoryRequest $request, Category $category): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($category, $validated, $request): void {
            if ($validated['name'] !== $category->name) {
                Product::where('category', $category->name)->update(['category' => $validated['name']]);
            }

            $category->update([
                'name' => $validated['name'],
                'is_active' => $request->boolean('is_active'),
            ]);
        });

        return redirect()->route('categories.index')->with('success', 'Kategori berhasil diperbarui.');
    }

    /**
     * Hapus kategori (ditolak bila masih dipakai produk).
     */
    public function destroy(Category $category): RedirectResponse
    {
        $productCount = $category->products()->count();

        if ($productCount > 0) {
            return redirect()->route('categories.index')
                ->with('error', "Kategori {$category->name} masih dipakai {$productCount} produk. Pindahkan produknya ke kategori lain atau nonaktifkan kategorinya.");
        }

        $category->delete();

        return redirect()->route('categories.index')->with('success', 'Kategori berhasil dihapus.');
    }
}
