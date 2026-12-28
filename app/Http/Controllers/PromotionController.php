<?php

namespace App\Http\Controllers;

use App\Http\Requests\Promotion\PromotionRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Promotion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PromotionController extends Controller
{
    /**
     * Daftar promo beserta form tambah, atau form ubah bila `edit` diisi.
     */
    public function index(Request $request): View
    {
        return view('promotions.index', [
            'promotions' => Promotion::query()->with('product:id,name')->latest('id')->get(),
            'editing' => Promotion::find($request->integer('edit')),
            'products' => Product::query()->where('is_active', true)->orderBy('name')->get(['id', 'sku', 'name']),
            'categories' => Category::query()->orderBy('name')->pluck('name'),
        ]);
    }

    public function store(PromotionRequest $request): RedirectResponse
    {
        Promotion::create($request->promotionData());

        return redirect()->route('promotions.index')->with('success', 'Promo ditambahkan dan langsung berlaku di kasir.');
    }

    public function update(PromotionRequest $request, Promotion $promotion): RedirectResponse
    {
        $promotion->update($request->promotionData());

        return redirect()->route('promotions.index')->with('success', 'Promo diperbarui.');
    }

    public function destroy(Promotion $promotion): RedirectResponse
    {
        $promotion->delete();

        return redirect()->route('promotions.index')->with('success', 'Promo dihapus.');
    }
}
