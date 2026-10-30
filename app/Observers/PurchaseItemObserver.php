<?php
namespace App\Observers;
use App\Models\PurchaseItem;
use App\Models\Stock;
use App\Models\StockMovement;
use Illuminate\Support\Facades\Auth;
class PurchaseItemObserver
{
    public function created(PurchaseItem $item): void
    {
        $purchase = $item->purchase;
        if ($purchase && $purchase->status === 'received') {
            $stock = Stock::firstOrCreate(
                ['warehouse_id' => $purchase->warehouse_id, 'product_id' => $item->product_id],
                ['quantity' => 0]
            );
            Stock::whereKey($stock->id)->lockForUpdate()->first()->increment('quantity', $item->qty);
            StockMovement::create([
                'product_id' => $item->product_id,
                'warehouse_id' => $purchase->warehouse_id,
                'type' => 'in',
                'qty' => $item->qty,
                'reference' => $purchase->invoice_no,
                'notes' => 'PurchaseItem received',
                'created_by' => Auth::id(),
            ]);
        }
    }
}
