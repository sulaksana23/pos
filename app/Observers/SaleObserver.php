<?php
namespace App\Observers;
use App\Models\Sale;
use App\Models\Stock;
use App\Models\StockMovement;
use Illuminate\Support\Facades\Auth;
class SaleObserver
{
    public function updated(Sale $sale): void
    {
        if ($sale->wasChanged('status') && $sale->status === 'paid' && $sale->getOriginal('status') !== 'paid') {
            $this->deductStock($sale);
        }
        if ($sale->wasChanged('status') && $sale->status === 'cancelled' && $sale->getOriginal('status') === 'paid') {
            $this->restoreStock($sale);
        }
    }
    protected function deductStock(Sale $sale): void
    {
        $sale->load('items');
        foreach ($sale->items as $item) {
            $stock = Stock::firstOrCreate(
                ['warehouse_id' => $sale->warehouse_id, 'product_id' => $item->product_id],
                ['quantity' => 0]
            );
            $stock = Stock::whereKey($stock->id)->lockForUpdate()->first();
            if ($stock->available < $item->qty) {
                throw new \RuntimeException("Stok {$item->product_id} tidak mencukupi.");
            }
            $stock->decrement('quantity', $item->qty);
            StockMovement::create([
                'product_id' => $item->product_id,
                'warehouse_id' => $sale->warehouse_id,
                'type' => 'out',
                'qty' => $item->qty,
                'reference' => $sale->invoice_no,
                'notes' => 'POS Sale paid',
                'created_by' => Auth::id(),
            ]);
        }
    }
    protected function restoreStock(Sale $sale): void
    {
        $sale->load('items');
        foreach ($sale->items as $item) {
            $stock = Stock::firstOrCreate(
                ['warehouse_id' => $sale->warehouse_id, 'product_id' => $item->product_id],
                ['quantity' => 0]
            );
            Stock::whereKey($stock->id)->lockForUpdate()->first()->increment('quantity', $item->qty);
            StockMovement::create([
                'product_id' => $item->product_id,
                'warehouse_id' => $sale->warehouse_id,
                'type' => 'in',
                'qty' => $item->qty,
                'reference' => $sale->invoice_no . ' CANCEL',
                'notes' => 'Sale cancelled restore',
                'created_by' => Auth::id(),
            ]);
        }
    }
}
