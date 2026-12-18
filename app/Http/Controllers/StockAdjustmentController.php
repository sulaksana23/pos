<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockAdjustment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StockAdjustmentController extends Controller
{
    /**
     * Riwayat penyesuaian stok.
     */
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:64'],
        ]);

        $base = StockAdjustment::query()
            ->when(! empty($validated['q']), function ($query) use ($validated) {
                $term = '%'.$validated['q'].'%';
                $query->whereHas('product', fn ($inner) => $inner->where('name', 'like', $term)->orWhere('sku', 'like', $term));
            });

        $summary = [
            'count' => (clone $base)->count(),
            'in' => (int) (clone $base)->where('qty_change', '>', 0)->sum('qty_change'),
            'out' => (int) abs((clone $base)->where('qty_change', '<', 0)->sum('qty_change')),
        ];

        $adjustments = $base->with(['product', 'user'])->latest()->paginate(15)->withQueryString();

        return view('stock-adjustments.index', compact('adjustments', 'summary'));
    }

    /**
     * Form penyesuaian stok.
     */
    public function create(): View
    {
        $products = Product::orderBy('name')->get(['id', 'sku', 'name', 'stock']);
        $reasons = StockAdjustment::REASONS;

        return view('stock-adjustments.create', compact('products', 'reasons'));
    }

    /**
     * Simpan penyesuaian stok dan perbarui stok produk.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'mode' => ['required', Rule::in(['add', 'subtract', 'set'])],
            'qty' => ['required', 'integer', 'min:0', 'max:1000000'],
            'reason' => ['required', Rule::in(array_keys(StockAdjustment::REASONS))],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $error = DB::transaction(function () use ($request, $validated) {
            $product = Product::query()->whereKey($validated['product_id'])->lockForUpdate()->firstOrFail();
            $before = (int) $product->stock;
            $qty = (int) $validated['qty'];

            $after = match ($validated['mode']) {
                'add' => $before + $qty,
                'subtract' => $before - $qty,
                'set' => $qty,
            };

            if ($validated['mode'] === 'subtract' && $qty > $before) {
                return "Jumlah pengurangan melebihi stok saat ini ({$before}).";
            }

            if ($after === $before) {
                return 'Tidak ada perubahan stok. Isi jumlah yang berbeda dari stok sekarang.';
            }

            $product->update(['stock' => $after]);

            StockAdjustment::create([
                'product_id' => $product->id,
                'user_id' => $request->user()->id,
                'qty_before' => $before,
                'qty_change' => $after - $before,
                'qty_after' => $after,
                'reason' => $validated['reason'],
                'note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
            ]);

            return null;
        });

        if ($error) {
            throw ValidationException::withMessages(['qty' => $error]);
        }

        return redirect()->route('stock-adjustments.index')
            ->with('success', 'Stok produk berhasil disesuaikan.');
    }
}
