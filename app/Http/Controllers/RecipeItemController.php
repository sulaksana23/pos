<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\RecipeItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RecipeItemController extends Controller
{
    /**
     * Tambah bahan ke resep produk.
     */
    public function store(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validateWithBag('recipe', [
            'ingredient_id' => ['required', 'integer'],
            'qty' => ['required', 'integer', 'min:1', 'max:1000000'],
        ]);

        $ingredient = Product::query()->where('is_ingredient', true)->find($validated['ingredient_id']);

        $problem = match (true) {
            $product->is_ingredient => 'Bahan baku tidak bisa punya resep.',
            $ingredient === null => 'Pilih bahan baku.',
            $product->recipeItems()->where('ingredient_id', $ingredient->id)->exists() => "{$ingredient->name} sudah ada di resep. Hapus dulu untuk mengubah jumlahnya.",
            default => null,
        };

        if ($problem !== null) {
            throw ValidationException::withMessages(['ingredient_id' => $problem])->errorBag('recipe');
        }

        $product->recipeItems()->create($validated);

        return redirect()->route('products.edit', $product)->with('success', "{$ingredient->name} ditambahkan ke resep.");
    }

    public function destroy(Product $product, RecipeItem $recipeItem): RedirectResponse
    {
        $recipeItem->delete();

        return redirect()->route('products.edit', $product)->with('success', 'Bahan dihapus dari resep.');
    }
}
