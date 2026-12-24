<?php

namespace App\Http\Controllers;

use App\Models\DiningTable;
use App\Models\ModifierGroup;
use App\Models\OpenBill;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Transaction;
use App\Services\KitchenTicketService;
use App\Services\ModifierResolver;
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
    public function index(Request $request): View
    {
        $products = Product::where('is_active', true)
            ->with(['modifierGroups' => fn ($query) => $query->where('is_active', true)->with('modifiers')])
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'category', 'price', 'stock'])
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'category' => $product->category,
                'price' => (int) $product->price,
                'stock' => (int) $product->stock,
                'modifier_groups' => $product->modifierGroups
                    ->map(fn (ModifierGroup $group) => $group->toPayload())
                    ->filter(fn (array $group) => $group['options'] !== [])
                    ->values(),
            ]);

        $openBills = OpenBill::with('items')
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn ($bill) => $bill->toPayload())
            ->values();

        $tables = DiningTable::query()
            ->active()
            ->orderByRaw('LENGTH(number), number')
            ->get(['number', 'capacity'])
            ->map(fn (DiningTable $table) => [
                'number' => $table->number,
                'capacity' => $table->capacity,
            ])
            ->values();

        // Prefill dari tautan reservasi ("Dudukkan"): meja & nama pelanggan.
        $prefillTable = (string) $request->query('table', '');
        $prefillCustomer = trim((string) $request->query('customer', ''));

        $prefill = [
            'table_number' => $tables->contains('number', $prefillTable) ? $prefillTable : null,
            'customer_name' => $prefillCustomer !== '' ? mb_substr($prefillCustomer, 0, 100) : null,
        ];

        return view('kasir', [
            'products' => $products,
            'defaultTaxRate' => Setting::defaultTaxRate(),
            'openBills' => $openBills,
            'orderTypes' => Transaction::ORDER_TYPES,
            'tables' => $tables,
            'prefill' => $prefill,
            'loyalty' => [
                'earn_per' => Setting::loyaltyEarnPer(),
                'point_value' => Setting::loyaltyPointValue(),
            ],
        ]);
    }

    /**
     * Store a new transaction.
     */
    public function store(Request $request, SaleService $sales, KitchenTicketService $kitchen): JsonResponse
    {
        $choices = array_keys(Transaction::PAYMENT_CHOICES);

        $tablesConfigured = DiningTable::query()->exists();

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.discount' => ['nullable', 'integer', 'min:0'],
            'items.*.note' => ['nullable', 'string', 'max:255'],
            'items.*.modifier_ids' => ['nullable', 'array', 'max:20'],
            'items.*.modifier_ids.*' => ['integer'],
            'cash' => ['nullable', 'integer', 'min:0', 'required_without:payments'],
            'payments' => ['nullable', 'array', 'min:1', 'required_without:cash'],
            'payments.*.method' => ['required', 'string', Rule::in($choices)],
            'payments.*.amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'discount' => ['nullable', 'integer', 'min:0'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'payment_method' => ['nullable', Rule::in($choices)],
            'order_type' => ['nullable', Rule::in(array_keys(Transaction::ORDER_TYPES))],
            'table_number' => $tablesConfigured
                ? ['nullable', Rule::exists('dining_tables', 'number')]
                : ['nullable', 'string', 'max:20'],
            'customer_name' => ['nullable', 'string', 'max:100'],
            'order_note' => ['nullable', 'string', 'max:255'],
            'open_bill_id' => ['nullable', 'integer', 'exists:open_bills,id'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'redeem_points' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'voucher_code' => ['nullable', 'string', 'max:32'],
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

        // Baris dengan produk, catatan & pilihan modifier sama digabung (diskon dijumlahkan);
        // selain itu tetap jadi baris terpisah.
        $lines = [];

        foreach ($validated['items'] as $item) {
            $note = filled($item['note'] ?? null) ? trim((string) $item['note']) : null;
            $modifierKey = ModifierResolver::key($item['modifier_ids'] ?? null);
            $key = $item['product_id'].'|'.($note ?? '').'|'.$modifierKey;
            $lines[$key] ??= [
                'product_id' => (int) $item['product_id'],
                'qty' => 0,
                'discount' => 0,
                'note' => $note,
                'modifier_ids' => $modifierKey === '' ? [] : array_map('intval', explode(',', $modifierKey)),
            ];
            $lines[$key]['qty'] += (int) $item['qty'];
            $lines[$key]['discount'] += (int) ($item['discount'] ?? 0);
        }

        $lines = array_values($lines);

        $transaction = $sales->createWithRetry(
            $lines,
            (int) ($validated['cash'] ?? 0),
            (int) $request->user()->id,
            $paymentMethod,
            $discount,
            $taxRate,
            $payments,
            null,
            [
                'order_type' => $validated['order_type'] ?? 'dine_in',
                'table_number' => $validated['table_number'] ?? null,
                'customer_name' => $validated['customer_name'] ?? null,
                'order_note' => $validated['order_note'] ?? null,
                'customer_id' => $validated['customer_id'] ?? null,
                'redeem_points' => (int) ($validated['redeem_points'] ?? 0),
                'voucher_code' => $validated['voucher_code'] ?? null,
            ],
        );

        // Pesanan terbuka yang dilunasi dihapus setelah penjualan tersimpan,
        // dan tiket dapurnya ditautkan ke transaksi agar tetap terpantau.
        if (! empty($validated['open_bill_id'])) {
            $openBill = OpenBill::with('items')->find($validated['open_bill_id']);

            if ($openBill) {
                $kitchen->linkOpenBillTicket($openBill, $transaction);
                $openBill->delete();
            }
        } else {
            $kitchen->createForTransaction($transaction);
        }

        return response()->json([
            'id' => $transaction->id,
            'receipt_no' => $transaction->receipt_no,
            'receipt_url' => route('transactions.receipt', $transaction),
            'date' => $transaction->created_at->format('d/m/Y H:i'),
            'order_type' => $transaction->order_type,
            'order_label' => $transaction->orderLabel(),
            'table_number' => $transaction->table_number,
            'customer_name' => $transaction->customer_name,
            'order_note' => $transaction->order_note,
            'items' => $transaction->items->map(fn ($item) => [
                'name' => $item->product_name,
                'price' => $item->price,
                'qty' => $item->qty,
                'subtotal' => $item->subtotal,
                'discount' => $item->discount,
                'note' => $item->note,
                'modifiers' => $item->modifierSummary(),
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
            'customer' => $transaction->customer?->fresh()?->toPayload(),
            'points_earned' => (int) $transaction->points_earned,
            'points_redeemed' => (int) $transaction->points_redeemed,
            'points_discount' => (int) $transaction->points_discount,
            'voucher_code' => $transaction->voucher_code,
            'voucher_discount' => (int) $transaction->voucher_discount,
            'payments' => $transaction->payments->map(fn ($payment) => [
                'method' => $payment->method,
                'method_label' => $payment->methodLabel(),
                'amount' => $payment->amount,
            ]),
        ]);
    }
}
