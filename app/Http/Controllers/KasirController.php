<?php

namespace App\Http\Controllers;

use App\Http\Requests\Kasir\StoreSaleRequest;
use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\DiningTable;
use App\Models\ModifierGroup;
use App\Models\OpenBill;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Promotion;
use App\Models\Setting;
use App\Models\StockTransfer;
use App\Models\Transaction;
use App\Services\ExpiryService;
use App\Services\KitchenTicketService;
use App\Services\QrisService;
use App\Services\RecipeService;
use App\Services\SaleService;
use App\Services\SelfOrderPaymentService;
use App\Services\StockService;
use App\Support\StoreClock;
use App\Support\WhatsApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class KasirController extends Controller
{
    /**
     * Display the cashier screen.
     */
    public function index(Request $request, ExpiryService $expiry, StockService $stock, RecipeService $recipes): View|RedirectResponse
    {
        if ($stale = CashierShift::staleFor((int) $request->user()->id)) {
            return redirect()->route('shifts.show', $stale)
                ->with('error', 'Shift sebelumnya belum ditutup. Hitung uang laci dan tutup shift dulu sebelum mengasir lagi.');
        }

        $expired = $expiry->remaining()->where('days_left', '<', 0)->pluck('product_id')->flip();

        $products = $recipes->portions($stock->localize(Product::query()->forSale()
            ->with(['units', 'modifierGroups' => fn ($query) => $query->where('is_active', true)->with('modifiers')])
            ->orderBy('name')
            ->get(['id', 'sku', 'barcode', 'name', 'category', 'image', 'price', 'wholesale_min_qty', 'wholesale_price', 'stock'])))
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'name' => $product->name,
                'category' => $product->category,
                'image' => $product->image,
                'price' => (int) $product->price,
                'wholesale_min_qty' => $product->wholesale_min_qty,
                'wholesale_price' => $product->wholesale_price,
                'stock' => (int) $product->stock,
                'units' => $product->units->map(fn (ProductUnit $unit) => $unit->only(['id', 'name', 'qty', 'price', 'barcode'])),
                'has_expired' => $expired->has($product->id),
                'modifier_groups' => $product->modifierGroups
                    ->map(fn (ModifierGroup $group) => $group->toPayload())
                    ->filter(fn (array $group) => $group['options'] !== [])
                    ->values(),
            ]);

        $openBills = OpenBill::with(['items', 'customer', 'paidCharge'])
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
            'promotions' => Promotion::running()->map(fn (Promotion $promotion) => $promotion->only([
                'name', 'kind', 'product_id', 'category', 'buy_qty', 'free_qty', 'percent',
            ])),
            'qrisEnabled' => app(QrisService::class)->enabled(),
            'servesTables' => Branch::servesTables(),
            'defaultTaxRate' => Setting::defaultTaxRate(),
            'openBills' => $openBills,
            'orderTypes' => Transaction::ORDER_TYPES,
            'tables' => $tables,
            'prefill' => $prefill,
            'cashRounding' => Setting::cashRounding(),
            'maxDiscount' => $request->user()->isAdmin() ? 100 : Setting::maxCashierDiscount(),
            'incomingTransfers' => StockTransfer::query()->onTheWay()->where('to_branch_id', Branch::currentId())->count(),
            'needsShift' => $this->needsShift($request),
            'sessionKey' => StoreSaleRequest::sessionKey((int) $request->user()->id),
            'loyalty' => [
                'earn_per' => Setting::loyaltyEarnPer(),
                'point_value' => Setting::loyaltyPointValue(),
            ],
        ]);
    }

    /**
     * Store a new transaction.
     */
    public function store(StoreSaleRequest $request, SaleService $sales, KitchenTicketService $kitchen, SelfOrderPaymentService $selfOrders): JsonResponse
    {
        if ($saved = $request->savedSale()) {
            $expected = $request->validated('expected_total');

            if ($expected !== null && (int) $expected !== $saved->total) {
                throw ValidationException::withMessages(['client_id' => "Penjualan sebelumnya ternyata sudah tersimpan sebagai {$saved->receipt_no}. Periksa di riwayat, lalu mulai transaksi baru."]);
            }

            return $this->receiptPayload($saved);
        }

        if ($this->needsShift($request)) {
            throw ValidationException::withMessages(['shift' => 'Buka shift dulu sebelum mencatat penjualan.']);
        }

        // Penjualan offline terjadi sebelum ini, jadi hanya penjualan baru yang menunggu shift ditutup.
        if ($request->soldAt() === null && CashierShift::staleFor((int) $request->user()->id)) {
            throw ValidationException::withMessages(['shift' => 'Shift sebelumnya belum ditutup. Tutup shift dulu sebelum mencatat penjualan.']);
        }

        $validated = $request->validated();

        $paymentMethod = $validated['payment_method'] ?? 'cash';
        $discount = (int) ($validated['discount'] ?? 0);
        $taxRate = round((float) ($validated['tax_rate'] ?? 0), 2);

        $payments = null;

        if (isset($validated['payments'])) {
            $payments = array_map(fn (array $payment) => [
                'method' => $payment['method'],
                'amount' => (int) $payment['amount'],
                'qris_charge_id' => $payment['qris_charge_id'] ?? null,
            ], $validated['payments']);
        }

        $lines = $request->cartLines();

        // Toko tanpa layanan meja selalu mencatat takeaway, tanpa meja, dapur, atau pesanan terbuka.
        $servesTables = Branch::servesTables();

        // Pelanggan bisa saja sedang membayar pesanan yang sama dari mejanya.
        if (! empty($validated['open_bill_id'])) {
            $selfOrders->closeOrFail(OpenBill::query()->findOrFail($validated['open_bill_id']), array_column($payments ?? [], 'qris_charge_id'));
        }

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
                'order_type' => $servesTables ? ($validated['order_type'] ?? 'dine_in') : 'takeaway',
                'table_number' => $servesTables ? ($validated['table_number'] ?? null) : null,
                'customer_name' => $validated['customer_name'] ?? null,
                'order_note' => $validated['order_note'] ?? null,
                'customer_id' => $validated['customer_id'] ?? null,
                'redeem_points' => (int) ($validated['redeem_points'] ?? 0),
                'voucher_code' => $validated['voucher_code'] ?? null,
                'client_id' => $validated['client_id'] ?? null,
                'sold_at' => $soldAt = $request->soldAt(),
                'expected_total' => $soldAt !== null && isset($validated['expected_total']) ? (int) $validated['expected_total'] : null,
            ],
        );

        // Pesanan terbuka yang dilunasi dihapus setelah penjualan tersimpan,
        // dan tiket dapurnya ditautkan ke transaksi agar tetap terpantau.
        if ($servesTables && ! empty($validated['open_bill_id'])) {
            $openBill = OpenBill::with('items')->find($validated['open_bill_id']);

            if ($openBill) {
                $kitchen->linkOpenBillTicket($openBill, $transaction);
                $openBill->delete();
            }
        } elseif ($servesTables && ($soldAt === null || $soldAt->gt(now()->subMinutes(15)))) {
            // Pesanan offline yang terkirim lama kemudian sudah disajikan, jadi dapur tidak perlu diberi tahu.
            $kitchen->createForTransaction($transaction);
        }

        return $this->receiptPayload($transaction);
    }

    private function receiptPayload(Transaction $transaction): JsonResponse
    {
        return response()->json([
            'id' => $transaction->id,
            'receipt_no' => $transaction->receipt_no,
            'labels_url' => route('transactions.labels', $transaction),
            'receipt_url' => route('transactions.receipt', $transaction),
            'whatsapp_url' => WhatsApp::receipt($transaction),
            'date' => StoreClock::format($transaction->created_at),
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
                'promotion' => $item->promotion,
                'note' => $item->note,
                'modifiers' => $item->modifierSummary(),
                'net_subtotal' => $item->netSubtotal(),
            ]),
            'subtotal' => $transaction->subtotal,
            'discount' => $transaction->shownDiscount(),
            'adjustment' => $transaction->rounding(),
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

    private function needsShift(Request $request): bool
    {
        return Setting::requireShift() && ! CashierShift::openFor((int) $request->user()->id);
    }
}
