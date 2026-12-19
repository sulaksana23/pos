<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Setting;
use App\Models\Transaction;
use App\Services\SaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
    public function store(Request $request, SaleService $sales): JsonResponse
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

        $transaction = $sales->createWithRetry(
            $lines,
            (int) ($validated['cash'] ?? 0),
            (int) $request->user()->id,
            $paymentMethod,
            $discount,
            $taxRate,
            $payments,
        );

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
}
