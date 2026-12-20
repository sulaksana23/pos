<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Transaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class SaleService
{
    /**
     * Buat transaksi penjualan dalam transaksi database baru, dengan retry
     * bila nomor struk bentrok karena transaksi bersamaan.
     *
     * @param  array<int, array{qty: int, discount: int}>  $lines
     * @param  array<int, array{method: string, amount: int}>|null  $payments
     */
    public function createWithRetry(
        array $lines,
        int $cashInput,
        int $userId,
        string $paymentMethod = 'cash',
        int $discount = 0,
        float $taxRate = 0.0,
        ?array $payments = null,
        ?int $exchangeOfTransactionId = null,
    ): Transaction {
        $attempt = 0;

        while (true) {
            try {
                return DB::transaction(fn () => $this->create(
                    $lines,
                    $cashInput,
                    $userId,
                    $paymentMethod,
                    $discount,
                    $taxRate,
                    $payments,
                    $exchangeOfTransactionId,
                ));
            } catch (UniqueConstraintViolationException $exception) {
                if (++$attempt >= 5) {
                    throw $exception;
                }

                usleep(random_int(10_000, 50_000));
            }
        }
    }

    /**
     * Buat transaksi dan potong stok. Harus dipanggil di dalam DB::transaction.
     *
     * @param  array<int, array{qty: int, discount: int}>  $lines  product_id => qty & diskon per item
     * @param  array<int, array{method: string, amount: int}>|null  $payments
     */
    public function create(
        array $lines,
        int $cashInput,
        int $userId,
        string $paymentMethod = 'cash',
        int $discount = 0,
        float $taxRate = 0.0,
        ?array $payments = null,
        ?int $exchangeOfTransactionId = null,
    ): Transaction {
        // Kunci baris produk agar stok aman dari transaksi bersamaan.
        $products = Product::whereIn('id', array_keys($lines))
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $subtotal = 0;
        $itemDiscountTotal = 0;
        $itemRows = [];

        foreach ($lines as $productId => $line) {
            $qty = (int) $line['qty'];
            $lineDiscount = (int) $line['discount'];
            $product = $products->get($productId);

            if (! $product) {
                abort(422, 'Produk tidak ditemukan.');
            }

            if (! $product->is_active) {
                abort(422, "Produk {$product->name} tidak aktif.");
            }

            if ($product->stock < $qty) {
                abort(422, "Stok {$product->name} tidak cukup (tersisa {$product->stock}).");
            }

            $lineSubtotal = $product->price * $qty;

            if ($lineDiscount > $lineSubtotal) {
                abort(422, "Diskon item {$product->name} melebihi subtotal baris.");
            }

            $subtotal += $lineSubtotal;
            $itemDiscountTotal += $lineDiscount;
            $itemRows[$productId] = [
                'product' => $product,
                'qty' => $qty,
                'subtotal' => $lineSubtotal,
                'discount' => $lineDiscount,
            ];
        }

        if ($discount > $subtotal - $itemDiscountTotal) {
            abort(422, 'Diskon transaksi tidak boleh melebihi subtotal setelah diskon item.');
        }

        // Kolom transactions.discount menyimpan total diskon (item + transaksi)
        // agar rumus total = subtotal - discount + tax tetap konsisten.
        $totalDiscount = $itemDiscountTotal + $discount;
        $tax = (int) round(($subtotal - $totalDiscount) * $taxRate / 100);
        $total = $subtotal - $totalDiscount + $tax;

        if ($payments !== null) {
            $nonCash = 0;
            $paid = 0;

            foreach ($payments as $payment) {
                $paid += $payment['amount'];

                if ($payment['method'] !== 'cash') {
                    $nonCash += $payment['amount'];
                }
            }

            if ($nonCash > $total) {
                abort(422, 'Pembayaran non-tunai melebihi total belanja.');
            }

            if ($paid < $total) {
                abort(422, 'Total pembayaran kurang dari total belanja.');
            }

            $change = $paid - $total;
            $cashColumn = $paid;
            $uniqueMethods = array_values(array_unique(array_column($payments, 'method')));
            $primaryMethod = count($uniqueMethods) > 1 ? 'mixed' : $uniqueMethods[0];
        } elseif ($paymentMethod !== 'cash') {
            // Pembayaran non-tunai selalu dianggap uang pas.
            $change = 0;
            $cashColumn = $total;
            $primaryMethod = $paymentMethod;
            $payments = [['method' => $paymentMethod, 'amount' => $total]];
        } else {
            if ($cashInput < $total) {
                abort(422, 'Jumlah tunai kurang dari total belanja.');
            }

            $change = $cashInput - $total;
            $cashColumn = $cashInput;
            $primaryMethod = 'cash';
            $payments = [['method' => 'cash', 'amount' => $cashInput]];
        }

        $prefix = 'TRX-'.today()->format('Ymd').'-';

        $lastSequence = Transaction::where('receipt_no', 'like', $prefix.'%')
            ->pluck('receipt_no')
            ->map(fn (string $receiptNo) => (int) substr($receiptNo, strlen($prefix)))
            ->max() ?? 0;

        $transaction = Transaction::create([
            'receipt_no' => $prefix.str_pad((string) ($lastSequence + 1), 4, '0', STR_PAD_LEFT),
            'user_id' => $userId,
            'subtotal' => $subtotal,
            'discount' => $totalDiscount,
            'tax_rate' => $taxRate,
            'tax' => $tax,
            'total' => $total,
            'cash' => $cashColumn,
            'change' => $change,
            'payment_method' => $primaryMethod,
            'status' => Transaction::STATUS_COMPLETED,
            'exchange_of_transaction_id' => $exchangeOfTransactionId,
        ]);

        $transaction->payments()->createMany($payments);

        foreach ($itemRows as $row) {
            $product = $row['product'];

            $transaction->items()->create([
                'product_id' => $product->id,
                'product_name' => $product->name,
                'product_category' => $product->category,
                'price' => $product->price,
                'cost' => $product->cost,
                'qty' => $row['qty'],
                'subtotal' => $row['subtotal'],
                'discount' => $row['discount'],
            ]);

            $product->decrement('stock', $row['qty']);
        }

        return $transaction->load(['items', 'payments']);
    }
}
