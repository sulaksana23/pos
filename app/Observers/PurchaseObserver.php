<?php
namespace App\Observers;
use App\Models\Purchase;
use App\Models\Stock;
use App\Models\StockMovement;
use Illuminate\Support\Facades\Auth;
class PurchaseObserver
{
    public function updated(Purchase $purchase): void
    {
        if ($purchase->wasChanged('status') && $purchase->status === 'received' && $purchase->getOriginal('status') !== 'received') {
            $this->addStock($purchase);
        }
        if ($purchase->wasChanged('status') && $purchase->getOriginal('status') === 'received' && $purchase->status !== 'received') {
            $this->deductStock($purchase);
        }
    }
    protected function addStock(Purchase $purchase): void
    {
        $purchase->load('items');
        foreach ($purchase->items as $item) {
            $stock = Stock::firstOrCreate(
                ['warehouse_id' => $purchase->warehouse_id, 'product_id' => $item->product_id],
                ['quantity' => 0]
            );
            $stock->increment('quantity', $item->qty);
            StockMovement::create([
                'product_id' => $item->product_id,
                'warehouse_id' => $purchase->warehouse_id,
                'type' => 'in',
                'qty' => $item->qty,
                'reference' => $purchase->invoice_no,
                'notes' => 'Purchase received',
                'created_by' => Auth::id() ?? 1,
            ]);
        }
    }
    protected function deductStock(Purchase $purchase): void
    {
        $purchase->load('items');
        foreach ($purchase->items as $item) {
            $stock = Stock::where('warehouse_id', $purchase->warehouse_id)->where('product_id', $item->product_id)->first();
            if ($stock) $stock->decrement('quantity', $item->qty);
        }
    }
}
