<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Setting;
use App\Models\Transaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class KasirController extends Controller
{
    /**
     * Display the cashier screen.
     */
    public function index(): View
    {
        $products = Product::where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'category', 'price', 'stock']);

        return view('kasir', [
            'products' => $products,
            'defaultTaxRate' => Setting::defaultTaxRate(),
        ]);
    }

    /**
     * Store a new transaction.
     */
    public function store(Request $request): JsonResponse
    {
        $choices = array_keys(Transaction::PAYMENT_CHOICES);

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.discount' => ['nullable', 'integer', 'min:0'],
            'cash' => ['nullable', 'integer', 'min:0', 'required_without:payments'],
            'payments' => ['nullable', 'array', 'min:1', 'required_without:cash'],
            'payments.*.method' => ['required', 'string', Rule::in($choices)],
            'payments.*.amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'discount' => ['nullable', 'integer', 'min:0'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'payment_method' => ['nullable', Rule::in($choices)],
        ]);

        $paymentMethod = $validated['payment_method'] ?? 'cash';
        $discount = (int) ($validated['discount'] ?? 0);
        $taxRate = round((float) ($validated['tax_rate'] ?? 0), 2);

        $payments = null;

        if (isset($validated['payments'])) {
            $payments = array_map(fn (array $payment) => [
                'method' => $payment['method'],
                'amount' => (int) $payment['amount'],
            ], $validated['payments']);
        }

        // Gabungkan baris dengan produk yang sama supaya cek stok tidak bisa diakali
        // dengan mengirim produk yang sama dua kali. Diskon per baris ikut dijumlahkan.
        $lines = [];

        foreach ($validated['items'] as $item) {
            $productId = (int) $item['product_id'];
            $lines[$productId] ??= ['qty' => 0, 'discount' => 0];
            $lines[$productId]['qty'] += (int) $item['qty'];
            $lines[$productId]['discount'] += (int) ($item['discount'] ?? 0);
        }

        $attempt = 0;

        while (true) {
            try {
                $transaction = DB::transaction(
                    fn () => $this->createTransaction(
                        $lines,
                        (int) ($validated['cash'] ?? 0),
                        (int) $request->user()->id,
                        $paymentMethod,
                        $discount,
                        $taxRate,
                        $payments,
                    )
                );

                break;
            } catch (UniqueConstraintViolationException $exception) {
                // Nomor struk bentrok karena dua transaksi bersamaan; coba lagi
                // dengan nomor urut berikutnya.
                if (++$attempt >= 5) {
                    throw $exception;
                }

                usleep(random_int(10_000, 50_000));
            }
        }

        return response()->json([
            'id' => $transaction->id,
            'receipt_no' => $transaction->receipt_no,
            'receipt_url' => route('transactions.receipt', $transaction),
            'date' => $transaction->created_at->format('d/m/Y H:i'),
            'items' => $transaction->items->map(fn ($item) => [
                'name' => $item->product_name,
                'price' => $item->price,
                'qty' => $item->qty,
                'subtotal' => $item->subtotal,
                'discount' => $item->discount,
                'net_subtotal' => $item->netSubtotal(),
            ]),
            'subtotal' => $transaction->subtotal,
            'discount' => $transaction->discount,
            'tax_rate' => $transaction->tax_rate,
            'tax' => $transaction->tax,
            'total' => $transaction->total,
            'cash' => $transaction->cash,
            'change' => $transaction->change,
            'payment_method' => $transaction->payment_method,
            'payment_method_label' => $transaction->paymentMethodLabel(),
            'payments' => $transaction->payments->map(fn ($payment) => [
                'method' => $payment->method,
                'method_label' => $payment->methodLabel(),
                'amount' => $payment->amount,
            ]),
        ]);
    }

    /**
     * Buat transaksi dan potong stok dalam satu transaksi database.
     *
     * @param  array<int, array{qty: int, discount: int}>  $lines  product_id => qty & diskon per item
     * @param  array<int, array{method: string, amount: int}>|null  $payments
     */
    private function createTransaction(
        array $lines,
        int $cashInput,
        int $userId,
        string $paymentMethod = 'cash',
        int $discount = 0,
        float $taxRate = 0.0,
        ?array $payments = null,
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
        ]);

        $transaction->payments()->createMany($payments);

        foreach ($itemRows as $row) {
            $product = $row['product'];

            $transaction->items()->create([
                'product_id' => $product->id,
                'product_name' => $product->name,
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
