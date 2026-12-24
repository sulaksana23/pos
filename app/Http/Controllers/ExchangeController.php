<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Transaction;
use App\Services\ReturnService;
use App\Services\SaleService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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
    public function store(Request $request, Transaction $transaction): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['nullable', 'integer', 'min:0', 'max:999'],
            'replacement' => ['required', 'array', 'min:1'],
            'replacement.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'replacement.*.qty' => ['required', 'integer', 'min:1', 'max:999'],
            'payment_method' => ['required', Rule::in(array_keys(Transaction::PAYMENT_CHOICES))],
            'cash' => ['nullable', 'integer', 'min:0', 'required_if:payment_method,cash'],
        ]);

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
            $lines[$productId] ??= ['product_id' => $productId, 'qty' => 0, 'discount' => 0, 'note' => null, 'enforce_required_modifiers' => false];
            $lines[$productId]['qty'] += (int) $row['qty'];
        }

        $attempt = 0;

        try {
            while (true) {
                try {
                    $newTransaction = DB::transaction(function () use ($request, $transaction, $validated, $requested, $lines) {
                        $locked = Transaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

                        if ($locked->isVoided()) {
                            throw ValidationException::withMessages([
                                'items' => 'Transaksi yang sudah dibatalkan tidak dapat ditukar.',
                            ]);
                        }

                        $this->returns->record($locked, $requested, trim($validated['reason']), (int) $request->user()->id);

                        return $this->sales->create(
                            $lines,
                            (int) ($validated['cash'] ?? 0),
                            (int) $request->user()->id,
                            $validated['payment_method'],
                            0,
                            0.0,
                            null,
                            $locked->id,
                        );
                    });

                    break;
                } catch (UniqueConstraintViolationException $exception) {
                    if (++$attempt >= 5) {
                        throw $exception;
                    }

                    usleep(random_int(10_000, 50_000));
                }
            }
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
