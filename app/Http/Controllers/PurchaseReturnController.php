<?php

namespace App\Http\Controllers;

use App\Http\Requests\Purchase\StorePurchaseReturnRequest;
use App\Models\ActivityLog;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Services\PurchasingService;
use App\Support\Money;
use App\Support\StoreClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PurchaseReturnController extends Controller
{
    /**
     * Kembalikan barang ke supplier: stok berkurang dan hutang terpotong.
     */
    public function store(StorePurchaseReturnRequest $request, Purchase $purchase, PurchasingService $purchasing): RedirectResponse
    {
        $validated = $request->validated();
        $return = $purchasing->returnToVendor(
            $purchase,
            (int) $request->user()->id,
            $validated['reason'],
            filled($validated['note'] ?? null) ? trim($validated['note']) : null,
            $request->quantities(),
        );

        ActivityLog::record('purchase.return', "Retur {$return->code} ke supplier dari {$purchase->code}", $purchase, [
            'total' => $return->total,
            'reason' => $return->reason,
        ]);

        return redirect()->route('purchases.show', $purchase)
            ->with('success', "Retur {$return->code} tercatat. Hutang ke supplier berkurang ".Money::rupiah($return->total).'.');
    }

    public function print(Purchase $purchase, PurchaseReturn $return): View
    {
        return view('purchases.print', [
            'purchase' => $purchase->load('supplier'),
            'title' => 'Retur ke Supplier (RTV)',
            'code' => $return->code,
            'details' => [
                'No. PO' => $purchase->code,
                'Diretur' => StoreClock::format($return->created_at),
                'Alasan' => $return->reasonLabel(),
                'Petugas' => $return->user->name,
            ],
            'rows' => $return->items()->with('purchaseItem')->get()->map(fn (PurchaseReturnItem $line) => [
                'name' => $line->product_name,
                'qty' => $line->purchaseItem->qtyLabel($line->qty),
                'subtotal' => $line->subtotal,
            ]),
            'total' => $return->total,
            'note' => $return->note,
            'signatures' => ['Pengirim', 'Supplier'],
        ]);
    }
}
