<?php

namespace App\Http\Controllers;

use App\Http\Requests\Product\StoreProductUnitRequest;
use App\Models\OpenBillItem;
use App\Models\Product;
use App\Models\ProductUnit;
use Illuminate\Http\RedirectResponse;

class ProductUnitController extends Controller
{
    public function store(StoreProductUnitRequest $request, Product $product): RedirectResponse
    {
        $unit = $product->units()->create($request->validated());

        return redirect()->route('products.edit', $product)->with('success', "Satuan {$unit->name} ditambahkan.");
    }

    /**
     * Hapus satuan, kecuali masih dipakai pesanan yang belum dibayar.
     */
    public function destroy(Product $product, ProductUnit $unit): RedirectResponse
    {
        if (OpenBillItem::query()->where('unit_id', $unit->id)->exists()) {
            return redirect()->route('products.edit', $product)
                ->with('error', "Satuan {$unit->name} masih ada di pesanan yang belum dibayar.");
        }

        $unit->delete();

        return redirect()->route('products.edit', $product)->with('success', "Satuan {$unit->name} dihapus.");
    }
}
