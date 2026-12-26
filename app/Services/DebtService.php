<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\DebtPayment;
use App\Models\Transaction;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kasbon pelanggan: utang bertambah dari penjualan, berkurang dari pembayaran, retur, dan void.
 */
class DebtService
{
    /**
     * Catat pembayaran kasbon.
     */
    public function pay(Customer $customer, int $amount, string $method, ?string $note, int $userId): DebtPayment
    {
        return DB::transaction(function () use ($customer, $amount, $method, $note, $userId) {
            $locked = Customer::query()->lockForUpdate()->findOrFail($customer->id);

            if ($amount > $locked->debt) {
                throw ValidationException::withMessages([
                    'amount' => 'Pembayaran melebihi sisa kasbon ('.Money::rupiah($locked->debt).').',
                ]);
            }

            $locked->update(['debt' => $locked->debt - $amount]);

            return DebtPayment::create([
                'customer_id' => $locked->id,
                'user_id' => $userId,
                'method' => $method,
                'amount' => $amount,
                'debt_after' => $locked->debt,
                'note' => $note,
            ]);
        });
    }

    /**
     * Potong kasbon dengan nilai retur dan kembalikan jumlah yang terpotong.
     * Sisanya dikembalikan ke pelanggan sebagai uang.
     */
    public function reduceForReturn(Transaction $sale, int $refund): int
    {
        $credit = $this->creditOf($sale);
        $customer = $credit > 0 ? $this->lockCustomerOf($sale) : null;

        if (! $customer) {
            return 0;
        }

        $alreadyReduced = (int) $sale->returns()->sum('debt_reduction');
        $reduction = max(0, min($refund, $credit - $alreadyReduced, $customer->debt));
        $customer->update(['debt' => $customer->debt - $reduction]);

        return $reduction;
    }

    /**
     * Hapus kasbon dari penjualan yang dibatalkan. False bila kasbonnya sudah dibayar,
     * karena uangnya harus dikembalikan lewat retur.
     */
    public function cancel(Transaction $sale): bool
    {
        $credit = $this->creditOf($sale);

        if ($credit === 0) {
            return true;
        }

        $customer = $this->lockCustomerOf($sale);

        if (! $customer || $customer->debt < $credit) {
            return false;
        }

        return $customer->update(['debt' => $customer->debt - $credit]);
    }

    private function creditOf(Transaction $sale): int
    {
        return (int) $sale->payments()->where('method', Transaction::PAYMENT_CREDIT)->sum('amount');
    }

    private function lockCustomerOf(Transaction $sale): ?Customer
    {
        return $sale->customer_id
            ? Customer::query()->lockForUpdate()->find($sale->customer_id)
            : null;
    }
}
