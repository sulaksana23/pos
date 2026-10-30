<?php
namespace App\Observers;
use App\Models\SaleItem;
use App\Models\Stock;
use App\Models\StockMovement;
use Illuminate\Support\Facades\Auth;
class SaleItemObserver
{
    public function created(SaleItem $item): void
    {
        $sale = $item->sale;
        if ($sale && $sale->status === 'paid') {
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
                'notes' => 'POS SaleItem paid',
                'created_by' => Auth::id(),
            ]);
        }
    }
    public function deleted(SaleItem $item): void
    {
        $sale = $item->sale;
        if ($sale && $sale->status === 'paid') {
            $stock = Stock::firstOrCreate(
                ['warehouse_id' => $sale->warehouse_id, 'product_id' => $item->product_id],
                ['quantity' => 0]
            );
            Stock::whereKey($stock->id)->lockForUpdate()->first()->increment('quantity', $item->qty);
        }
    }
}
