<?php

namespace App\Http\Controllers;

use App\Http\Requests\StockTransfer\StoreStockTransferRequest;
use App\Models\Branch;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Services\StockService;
use App\Services\TransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class StockTransferController extends Controller
{
    /**
     * Barang yang dikirim dari atau diterima oleh cabang ini.
     */
    public function index(StockService $stock): View
    {
        $here = Branch::currentId();

        return view('stock-transfers.index', [
            'branch' => Branch::current(),
            'transfers' => StockTransfer::with(['fromBranch', 'toBranch', 'user', 'items'])
                ->where(fn ($query) => $query->where('from_branch_id', $here)->orWhere('to_branch_id', $here))
                ->latest('id')
                ->paginate(15),
            'destinations' => Branch::query()->active()->whereKeyNot($here)->orderBy('id')->get(),
            'products' => $stock->localize(Product::orderBy('name')->get())->where('stock', '>', 0),
        ]);
    }

    public function store(StoreStockTransferRequest $request, TransferService $transfers): RedirectResponse
    {
        $validated = $request->validated();
        $destination = Branch::findOrFail($validated['to_branch_id']);

        $transfers->send(
            $destination,
            collect($validated['items'])->mapWithKeys(fn (array $item) => [(int) $item['product_id'] => (int) $item['qty']])->all(),
            filled($validated['note'] ?? null) ? trim($validated['note']) : null,
            (int) $request->user()->id,
        );

        return redirect()->route('stock-transfers.index')->with('success', "Barang dikirim ke {$destination->name}.");
    }
}
