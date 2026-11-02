<?php

namespace App\Observers;

use App\Models\Purchase;
use App\Models\Stock;
use App\Models\StockMovement;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class PurchaseObserver
{
    public function updating(Purchase $purchase): void
    {
        if (
            $purchase->isDirty('status')
            && $purchase->getOriginal('status') === 'received'
            && $purchase->status !== 'received'
        ) {
            throw ValidationException::withMessages([
                'status' => 'Pembelian yang sudah diterima tidak dapat dibatalkan atau dibuka kembali.',
            ]);
        }
    }

    public function updated(Purchase $purchase): void
    {
        if (
            $purchase->wasChanged('status')
            && $purchase->status === 'received'
            && $purchase->getOriginal('status') !== 'received'
        ) {
            $this->addStock($purchase);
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

            $stock = Stock::query()->whereKey($stock->id)->lockForUpdate()->firstOrFail();
            $stock->increment('quantity', $item->qty);

            StockMovement::create([
                'product_id' => $item->product_id,
                'warehouse_id' => $purchase->warehouse_id,
                'type' => 'in',
                'qty' => $item->qty,
                'reference' => $purchase->invoice_no,
                'notes' => 'Purchase received',
                'created_by' => Auth::id(),
            ]);
        }
    }
}
