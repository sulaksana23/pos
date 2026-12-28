<?php

namespace App\Http\Controllers;

use App\Http\Requests\Transaction\StoreExchangeRequest;
use App\Models\ActivityLog;
use App\Models\Transaction;
use App\Services\ModifierResolver;
use App\Services\ReturnService;
use App\Services\SaleService;
use App\Support\RetryOnDuplicate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ExchangeController extends Controller
{
    public function __construct(
        private ReturnService $returns,
        private SaleService $sales,
    ) {}

    /**
     * Tukar barang: catat retur barang lama dan buat transaksi baru untuk barang
     * pengganti dalam satu transaksi database (khusus admin).
     */
    public function store(StoreExchangeRequest $request, Transaction $transaction): RedirectResponse
    {
        $validated = $request->validated();

        $requested = [];

        foreach ($validated['items'] as $itemId => $qty) {
            if ((int) $qty > 0) {
                $requested[(int) $itemId] = (int) $qty;
            }
        }

        if ($requested === []) {
            throw ValidationException::withMessages([
                'items' => 'Pilih minimal satu barang dengan jumlah tukar lebih dari 0.',
            ]);
        }

        $lines = [];

        foreach ($validated['replacement'] as $row) {
            $productId = (int) $row['product_id'];
            $modifierIds = array_values(array_map('intval', array_filter($row['modifier_ids'] ?? [])));
            $key = $productId.'|'.ModifierResolver::key($modifierIds);
            $lines[$key] ??= ['product_id' => $productId, 'qty' => 0, 'discount' => 0, 'note' => null, 'modifier_ids' => $modifierIds];
            $lines[$key]['qty'] += (int) $row['qty'];
        }

        try {
            $newTransaction = RetryOnDuplicate::transaction(function () use ($request, $transaction, $validated, $requested, $lines): Transaction {
                $locked = Transaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

                if ($locked->isVoided()) {
                    throw ValidationException::withMessages([
                        'items' => 'Transaksi yang sudah dibatalkan tidak dapat ditukar.',
                    ]);
                }

                $this->returns->record($locked, $requested, trim($validated['reason']), (int) $request->user()->id);

                return $this->sales->create(
                    array_values($lines),
                    (int) ($validated['cash'] ?? 0),
                    (int) $request->user()->id,
                    $validated['payment_method'],
                    0,
                    0.0,
                    null,
                    $locked->id,
                    ['customer_id' => $locked->customer_id],
                );
            });
        } catch (HttpExceptionInterface $exception) {
            throw ValidationException::withMessages(['exchange' => $exception->getMessage()]);
        }

        ActivityLog::record('transaction.exchange', "Tukar barang {$transaction->receipt_no} → {$newTransaction->receipt_no}", $transaction, [
            'reason' => trim($validated['reason']),
            'new_transaction_id' => $newTransaction->id,
        ]);

        return redirect()->route('transactions.show', $newTransaction)
            ->with('success', "Tukar barang tercatat: barang dari {$transaction->receipt_no} diretur dan transaksi pengganti {$newTransaction->receipt_no} dibuat.");
    }
}
