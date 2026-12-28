<?php

namespace App\Http\Controllers;

use App\Http\Requests\Purchase\StorePurchasePaymentRequest;
use App\Models\ActivityLog;
use App\Models\Purchase;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseRefundController extends Controller
{
    /**
     * Catat uang yang dikembalikan supplier setelah retur, tutup sisa PO, atau pembatalan. Disimpan sebagai
     * pembayaran negatif supaya laci dan arus kas menghitungnya sebagai uang masuk.
     */
    public function store(StorePurchasePaymentRequest $request, Purchase $purchase): RedirectResponse
    {
        $validated = $request->validated();
        $amount = (int) $validated['amount'];

        DB::transaction(function () use ($purchase, $validated, $amount, $request): void {
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);

            if ($amount > $locked->overpaid()) {
                throw ValidationException::withMessages([
                    'amount' => 'Pengembalian melebihi kelebihan bayar ('.Money::rupiah($locked->overpaid()).').',
                ]);
            }

            $locked->payments()->create([
                'user_id' => $request->user()->id,
                'paid_at' => $validated['paid_at'],
                'amount' => -$amount,
                'payment_method' => $validated['payment_method'],
                'note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
            ]);

            $locked->decrement('paid_amount', $amount);
        });

        ActivityLog::record('purchase.refund', "Terima uang kembali dari supplier untuk {$purchase->code}", $purchase, [
            'amount' => $amount,
            'method' => $validated['payment_method'],
        ]);

        return redirect()->route('purchases.show', $purchase)
            ->with('success', 'Uang kembali '.Money::rupiah($amount).' dari supplier tercatat.');
    }
}
