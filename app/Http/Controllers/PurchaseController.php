<?php

namespace App\Http\Controllers;

use App\Http\Requests\Purchase\PurchaseFilterRequest;
use App\Http\Requests\Purchase\ReceivePurchaseRequest;
use App\Http\Requests\Purchase\StorePurchasePaymentRequest;
use App\Http\Requests\Purchase\StorePurchaseRequest;
use App\Models\ActivityLog;
use App\Models\Expense;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Purchase;
use App\Models\StockAdjustment;
use App\Models\Supplier;
use App\Services\ExpiryService;
use App\Services\StockService;
use App\Support\Money;
use App\Support\RetryOnDuplicate;
use App\Support\StoreClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PurchaseController extends Controller
{
    public function __construct(private readonly ExpiryService $expiry, private readonly StockService $stock) {}

    /**
     * Daftar pembelian dengan filter status, supplier, dan hutang.
     */
    public function index(PurchaseFilterRequest $request): View
    {
        $validated = $request->validated();

        $purchases = Purchase::query()
            ->with('supplier:id,name')
            ->when($validated['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($validated['supplier_id'] ?? null, fn ($query, $supplierId) => $query->where('supplier_id', $supplierId))
            ->when($request->boolean('unpaid'), fn ($query) => $query->unpaid())
            ->latest('ordered_at')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $summary = [
            'ordered' => Purchase::where('status', Purchase::STATUS_ORDERED)->count(),
            'debt' => (int) Purchase::query()->unpaid()->selectRaw('COALESCE(SUM(total - paid_amount), 0) as debt')->value('debt'),
            'overdue' => Purchase::query()->unpaid()->whereNotNull('due_date')->whereDate('due_date', '<', StoreClock::today())->count(),
        ];

        return view('purchases.index', [
            'purchases' => $purchases,
            'summary' => $summary,
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(): View
    {
        return view('purchases.create', [
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'products' => $this->stock->localize(Product::orderBy('name')->get(['id', 'sku', 'name', 'cost', 'stock'])),
        ]);
    }

    /**
     * Buat pesanan pembelian (PO). Stok baru bertambah saat barang diterima.
     */
    public function store(StorePurchaseRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $products = Product::whereIn('id', collect($validated['items'])->pluck('product_id'))->get()->keyBy('id');
        $purchase = RetryOnDuplicate::transaction(function () use ($validated, $request, $products) {
            $purchase = Purchase::create([
                'code' => Purchase::nextCode(),
                'supplier_id' => $validated['supplier_id'],
                'user_id' => $request->user()->id,
                'status' => Purchase::STATUS_ORDERED,
                'ordered_at' => $validated['ordered_at'],
                'due_date' => $validated['due_date'] ?? null,
                'note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
            ]);

            $total = 0;

            foreach ($validated['items'] as $row) {
                $subtotal = (int) $row['qty'] * (int) $row['cost'];
                $total += $subtotal;

                $purchase->items()->create([
                    'product_id' => (int) $row['product_id'],
                    'product_name' => $products->get((int) $row['product_id'])->name,
                    'qty' => (int) $row['qty'],
                    'cost' => (int) $row['cost'],
                    'subtotal' => $subtotal,
                    'expires_at' => $row['expires_at'] ?? null,
                ]);
            }

            $purchase->update(['total' => $total]);

            if ($request->boolean('receive_now')) {
                $this->receiveLocked($purchase, (int) $request->user()->id);
            }

            return $purchase;
        });

        return redirect()->route('purchases.show', $purchase)->with('success', "Pembelian {$purchase->code} berhasil dibuat.");
    }

    public function show(Purchase $purchase): View
    {
        $purchase->load(['supplier', 'user', 'receivedBy', 'items.product', 'payments.user']);

        return view('purchases.show', [
            'purchase' => $purchase,
            'paymentMethods' => Expense::PAYMENT_METHODS,
        ]);
    }

    /**
     * Terima barang: stok bertambah dan harga beli produk diperbarui (rata-rata tertimbang).
     */
    public function receive(ReceivePurchaseRequest $request, Purchase $purchase): RedirectResponse
    {
        $error = DB::transaction(function () use ($purchase, $request) {
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);

            if ($locked->status !== Purchase::STATUS_ORDERED) {
                return 'Pembelian ini sudah diterima atau dibatalkan.';
            }

            foreach ($request->validated('expires') ?? [] as $itemId => $expiresAt) {
                $locked->items()->whereKey($itemId)->update(['expires_at' => $expiresAt]);
            }

            $this->receiveLocked($locked, (int) $request->user()->id);

            return null;
        });

        if ($error) {
            return redirect()->route('purchases.show', $purchase)->with('error', $error);
        }

        return redirect()->route('purchases.show', $purchase)->with('success', 'Barang diterima. Stok dan harga beli produk sudah diperbarui.');
    }

    /**
     * Batalkan pesanan yang belum diterima dan belum dibayar.
     */
    public function cancel(Purchase $purchase): RedirectResponse
    {
        if ($purchase->status !== Purchase::STATUS_ORDERED) {
            return redirect()->route('purchases.show', $purchase)->with('error', 'Hanya pesanan yang belum diterima yang bisa dibatalkan.');
        }

        if ($purchase->paid_amount > 0) {
            return redirect()->route('purchases.show', $purchase)->with('error', 'Pesanan yang sudah dibayar sebagian tidak bisa dibatalkan.');
        }

        $purchase->update(['status' => Purchase::STATUS_CANCELLED]);

        ActivityLog::record('purchase.cancel', "Batalkan pembelian {$purchase->code}", $purchase, ['total' => $purchase->total]);

        return redirect()->route('purchases.show', $purchase)->with('success', "Pembelian {$purchase->code} dibatalkan.");
    }

    /**
     * Catat pembayaran (cicilan/lunas) hutang ke supplier.
     */
    public function storePayment(StorePurchasePaymentRequest $request, Purchase $purchase): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($purchase, $validated, $request): void {
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);

            if ($locked->status === Purchase::STATUS_CANCELLED) {
                throw ValidationException::withMessages(['amount' => 'Pembelian yang dibatalkan tidak bisa dibayar.']);
            }

            if ((int) $validated['amount'] > $locked->outstanding()) {
                throw ValidationException::withMessages([
                    'amount' => 'Pembayaran melebihi sisa hutang ('.Money::rupiah($locked->outstanding()).').',
                ]);
            }

            $locked->payments()->create([
                'user_id' => $request->user()->id,
                'paid_at' => $validated['paid_at'],
                'amount' => (int) $validated['amount'],
                'payment_method' => $validated['payment_method'],
                'note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
            ]);

            $locked->increment('paid_amount', (int) $validated['amount']);
        });

        return redirect()->route('purchases.show', $purchase)->with('success', 'Pembayaran ke supplier tercatat.');
    }

    /**
     * Tambah stok & hitung ulang harga beli rata-rata. Harus di dalam DB::transaction.
     */
    private function receiveLocked(Purchase $purchase, int $userId): void
    {
        $purchase->loadMissing('items');

        foreach ($purchase->items as $item) {
            $product = Product::query()->lockForUpdate()->findOrFail($item->product_id);
            $this->expiry->settle($product);
            $before = $this->stock->here($product);
            // Harga beli dipakai bersama, jadi rata-ratanya dihitung dari stok semua cabang dan barang di jalan.
            $base = max(0, (int) $product->stock + $this->stock->onTheWay($product->id));
            $after = $before + $item->qty;

            $averageCost = $base + $item->qty > 0
                ? (int) round(($base * (int) $product->cost + $item->qty * $item->cost) / ($base + $item->qty))
                : $item->cost;

            $product->update(['cost' => $averageCost]);
            $this->stock->change($product->id, $item->qty);

            StockAdjustment::create([
                'product_id' => $product->id,
                'user_id' => $userId,
                'qty_before' => $before,
                'qty_change' => $item->qty,
                'qty_after' => $after,
                'reason' => 'purchase',
                'note' => "Pembelian {$purchase->code}",
            ]);

            if ($item->expires_at) {
                ProductBatch::create([
                    'product_id' => $product->id,
                    'purchase_id' => $purchase->id,
                    'expires_at' => $item->expires_at,
                    'qty' => $item->qty,
                ]);
            }
        }

        $purchase->update([
            'status' => Purchase::STATUS_RECEIVED,
            'received_at' => now(),
            'received_by' => $userId,
        ]);
    }
}
