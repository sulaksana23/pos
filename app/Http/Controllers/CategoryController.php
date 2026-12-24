<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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
    public function store(Request $request): RedirectResponse
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:64', 'unique:categories,name'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        Category::create([
            'name' => $validated['name'],
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('categories.index')->with('success', 'Kategori berhasil ditambahkan.');
    }

    /**
     * Ubah nama/status kategori. Mengganti nama ikut memperbarui produk yang memakainya.
     */
    public function update(Request $request, Category $category): RedirectResponse
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:64', Rule::unique('categories', 'name')->ignore($category->id)],
            'is_active' => ['nullable', 'boolean'],
        ]);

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
