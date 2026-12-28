<?php

namespace App\Http\Controllers;

use App\Http\Requests\Purchase\StorePurchaseReceiptRequest;
use App\Models\Purchase;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptItem;
use App\Services\PurchasingService;
use App\Support\StoreClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PurchaseReceiptController extends Controller
{
    /**
     * Terima barang: stok bertambah dan harga beli produk diperbarui (rata-rata tertimbang).
     */
    public function store(StorePurchaseReceiptRequest $request, Purchase $purchase, PurchasingService $purchasing): RedirectResponse
    {
        $receipt = $purchasing->receive(
            $purchase,
            (int) $request->user()->id,
            $request->quantities(),
            $request->validated('expires') ?? [],
            filled($request->validated('note')) ? trim($request->validated('note')) : null,
        );

        return redirect()->route('purchases.show', $purchase)
            ->with('success', "Barang diterima ({$receipt->code}). Stok dan harga beli sudah diperbarui.");
    }

    public function print(Purchase $purchase, PurchaseReceipt $receipt): View
    {
        return view('purchases.print', [
            'purchase' => $purchase->load('supplier'),
            'title' => 'Bukti Terima Barang (GRN)',
            'code' => $receipt->code,
            'details' => [
                'No. PO' => $purchase->code,
                'Diterima' => StoreClock::format($receipt->created_at),
                'Penerima' => $receipt->user->name,
            ],
            'rows' => $receipt->items()->with('purchaseItem')->get()->map(fn (PurchaseReceiptItem $line) => [
                'name' => $line->purchaseItem->product_name,
                'qty' => $line->purchaseItem->qtyLabel($line->qty),
                'expires_at' => $line->expires_at?->format('d/m/Y') ?? '-',
            ]),
            'total' => null,
            'note' => $receipt->note,
            'signatures' => ['Penerima', 'Pengirim'],
        ]);
    }
}
