<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockCount;
use App\Services\StockCountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockCountController extends Controller
{
    public function __construct(private readonly StockCountService $counts) {}

    public function index(): View
    {
        return view('stock-counts.index', [
            'counts' => StockCount::with('user:id,name')->withCount('items')->orderByDesc('id')->paginate(20),
            'hasOpen' => StockCount::query()->unfinished()->exists(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:255']]);
        $count = $this->counts->start($request->user(), $validated['note'] ?? null);

        return redirect()->route('stock-counts.show', $count)->with('success', 'Stok opname dimulai. Hitung barang satu per satu.');
    }

    /**
     * Petugas hanya melihat hasil hitungnya; angka sistem dan selisih hanya untuk admin.
     */
    public function show(StockCount $stockCount): View
    {
        return view('stock-counts.show', [
            'count' => $stockCount->load(['items' => fn ($query) => $query->latest('updated_at')->latest('id'), 'items.product']),
            'products' => $stockCount->status === StockCount::COUNTING
                ? Product::query()->whereDoesntHave('recipeItems')->orderBy('name')->get(['id', 'name', 'sku', 'barcode', 'unit_name'])
                : collect(),
        ]);
    }

    public function record(Request $request, StockCount $stockCount): RedirectResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'counted' => ['required', 'integer', 'min:0', 'max:1000000000'],
        ]);

        $this->counts->record($stockCount, (int) $validated['product_id'], (int) $validated['counted']);

        return redirect()->route('stock-counts.show', $stockCount);
    }

    public function submit(StockCount $stockCount): RedirectResponse
    {
        $this->counts->submit($stockCount);

        return redirect()->route('stock-counts.show', $stockCount)->with('success', 'Hasil hitung dikirim. Menunggu persetujuan admin.');
    }

    public function approve(Request $request, StockCount $stockCount): RedirectResponse
    {
        $this->counts->approve($stockCount, $request->user());

        return redirect()->route('stock-counts.show', $stockCount)->with('success', 'Stok opname disetujui dan stok sudah disesuaikan.');
    }

    public function destroy(Request $request, StockCount $stockCount): RedirectResponse
    {
        $this->counts->cancel($stockCount, $request->user());

        return redirect()->route('stock-counts.index')->with('success', 'Stok opname dibatalkan. Stok tidak berubah.');
    }
}
