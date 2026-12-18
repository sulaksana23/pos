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
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:999'],
            'cash' => ['required', 'integer', 'min:0'],
            'discount' => ['nullable', 'integer', 'min:0'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'payment_method' => ['nullable', Rule::in(array_keys(Transaction::PAYMENT_METHODS))],
        ]);

        $paymentMethod = $validated['payment_method'] ?? 'cash';
        $discount = (int) ($validated['discount'] ?? 0);
        $taxRate = round((float) ($validated['tax_rate'] ?? 0), 2);

        // Gabungkan baris dengan produk yang sama supaya cek stok tidak bisa diakali
        // dengan mengirim produk yang sama dua kali.
        $quantities = [];

        foreach ($validated['items'] as $item) {
            $productId = (int) $item['product_id'];
            $quantities[$productId] = ($quantities[$productId] ?? 0) + (int) $item['qty'];
        }

        $attempt = 0;

        while (true) {
            try {
                $transaction = DB::transaction(
                    fn () => $this->createTransaction(
                        $quantities,
                        (int) $validated['cash'],
                        (int) $request->user()->id,
                        $paymentMethod,
                        $discount,
                        $taxRate,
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
        ]);
    }

    /**
     * Buat transaksi dan potong stok dalam satu transaksi database.
     *
     * @param  array<int, int>  $quantities  product_id => total qty
     */
    private function createTransaction(
        array $quantities,
        int $cash,
        int $userId,
        string $paymentMethod = 'cash',
        int $discount = 0,
        float $taxRate = 0.0,
    ): Transaction {
        // Kunci baris produk agar stok aman dari transaksi bersamaan.
        $products = Product::whereIn('id', array_keys($quantities))
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $subtotal = 0;

        foreach ($quantities as $productId => $qty) {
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

            $subtotal += $product->price * $qty;
        }

        if ($discount > $subtotal) {
            abort(422, 'Diskon tidak boleh melebihi subtotal belanja.');
        }

        $tax = (int) round(($subtotal - $discount) * $taxRate / 100);
        $total = $subtotal - $discount + $tax;

        if ($paymentMethod !== 'cash') {
            // Pembayaran non-tunai selalu dianggap uang pas.
            $cash = $total;
        } elseif ($cash < $total) {
            abort(422, 'Jumlah tunai kurang dari total belanja.');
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
            'discount' => $discount,
            'tax_rate' => $taxRate,
            'tax' => $tax,
            'total' => $total,
            'cash' => $cash,
            'change' => $cash - $total,
            'payment_method' => $paymentMethod,
            'status' => Transaction::STATUS_COMPLETED,
        ]);

        foreach ($quantities as $productId => $qty) {
            $product = $products->get($productId);

            $transaction->items()->create([
                'product_id' => $product->id,
                'product_name' => $product->name,
                'price' => $product->price,
                'cost' => $product->cost,
                'qty' => $qty,
                'subtotal' => $product->price * $qty,
            ]);

            $product->decrement('stock', $qty);
        }

        return $transaction->load('items');
    }
}
