<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductBatch\DiscardProductBatchRequest;
use App\Http\Requests\ProductBatch\StoreProductBatchRequest;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockAdjustment;
use App\Services\ExpiryService;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProductBatchController extends Controller
{
    public function __construct(private readonly ExpiryService $expiry, private readonly StockService $stock) {}

    public function index(): View
    {
        $batches = $this->expiry->remaining();

        return view('product-batches.index', [
            'batches' => $batches,
            'expired' => $batches->where('days_left', '<', 0),
            'soon' => $batches->whereBetween('days_left', [0, ExpiryService::WARNING_DAYS]),
            'products' => $this->stock->localize(Product::orderBy('name')->get(['id', 'name', 'sku', 'stock']))->where('stock', '>', 0),
        ]);
    }

    /**
     * Beri tanggal untuk stok yang sudah ada di rak; jumlah stok tidak berubah.
     */
    public function store(StoreProductBatchRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($validated): void {
            $product = Product::query()->lockForUpdate()->findOrFail($validated['product_id']);
            $this->expiry->settle($product);

            $undated = $this->stock->here($product) - (int) ProductBatch::where('product_id', $product->id)->sum('qty');

            if ((int) $validated['qty'] > $undated) {
                throw ValidationException::withMessages([
                    'qty' => 'Hanya '.max(0, $undated)." stok {$product->name} yang belum punya tanggal.",
                ]);
            }

            ProductBatch::create([
                'product_id' => $product->id,
                'expires_at' => $validated['expires_at'],
                'qty' => (int) $validated['qty'],
            ]);
        });

        return redirect()->route('expiry.index')->with('success', 'Tanggal kedaluwarsa tercatat.');
    }

    /**
     * Keluarkan barang kedaluwarsa dari stok.
     */
    public function discard(DiscardProductBatchRequest $request, ProductBatch $batch): RedirectResponse
    {
        $qty = (int) $request->validated('qty');

        DB::transaction(function () use ($request, $batch, $qty): void {
            $product = Product::query()->lockForUpdate()->findOrFail($batch->product_id);
            $this->expiry->settle($product);

            $left = ProductBatch::find($batch->id);

            if ($left === null || $qty > $left->qty) {
                throw ValidationException::withMessages(['qty' => 'Sisa stok tanggal ini hanya '.($left->qty ?? 0).'.']);
            }

            $before = $this->stock->here($product);

            $this->expiry->setQty($left, $left->qty - $qty);
            $this->stock->change($product->id, -$qty);

            StockAdjustment::create([
                'product_id' => $product->id,
                'user_id' => $request->user()->id,
                'qty_before' => $before,
                'qty_change' => -$qty,
                'qty_after' => $before - $qty,
                'reason' => 'expired',
                'note' => 'Kedaluwarsa '.$batch->expires_at->format('d/m/Y'),
            ]);
        });

        return redirect()->route('expiry.index')->with('success', 'Barang kedaluwarsa dikeluarkan dari stok.');
    }

    /**
     * Hapus catatan tanggal yang salah; stok tetap.
     */
    public function destroy(ProductBatch $batch): RedirectResponse
    {
        $batch->delete();

        return redirect()->route('expiry.index')->with('success', 'Catatan tanggal dihapus. Stok tidak berubah.');
    }
}
