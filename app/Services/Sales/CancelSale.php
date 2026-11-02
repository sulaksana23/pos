<?php

namespace App\Services\Sales;

use App\Contracts\Sales\SaleRepository;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CancelSale
{
    public function __construct(
        private readonly SaleRepository $sales,
    ) {}

    public function handle(int $saleId): Sale
    {
        return DB::transaction(function () use ($saleId): Sale {
            $sale = $this->sales->lockForUpdate($saleId);

            if ($sale->status !== 'paid') {
                throw ValidationException::withMessages([
                    'sale' => 'Hanya transaksi lunas yang dapat dibatalkan.',
                ]);
            }

            // SaleObserver restores the full item quantities to stock in this transaction.
            return $this->sales->markCancelled($sale);
        });
    }
}
