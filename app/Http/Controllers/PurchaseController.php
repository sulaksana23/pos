<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockAdjustment;
use App\Models\Supplier;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PurchaseController extends Controller
{
    /**
     * Daftar pembelian dengan filter status, supplier, dan hutang.
     */
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(Purchase::STATUSES))],
            'supplier_id' => ['nullable', 'integer'],
            'unpaid' => ['nullable', 'boolean'],
        ]);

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
            'overdue' => Purchase::query()->unpaid()->whereNotNull('due_date')->whereDate('due_date', '<', today())->count(),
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
            'products' => Product::orderBy('name')->get(['id', 'sku', 'name', 'cost', 'stock']),
        ]);
    }

    /**
     * Buat pesanan pembelian (PO). Stok baru bertambah saat barang diterima.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where('is_active', true)],
            'ordered_at' => ['required', 'date', 'before_or_equal:today'],
            'due_date' => ['nullable', 'date', 'after_or_equal:ordered_at'],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id', 'distinct'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.cost' => ['required', 'integer', 'min:0', 'max:100000000'],
            'receive_now' => ['nullable', 'boolean'],
        ], [
            'items.required' => 'Tambahkan minimal satu barang.',
            'items.*.product_id.distinct' => 'Produk yang sama tidak boleh dimasukkan dua kali.',
        ]);

        $products = Product::whereIn('id', collect($validated['items'])->pluck('product_id'))->get()->keyBy('id');
        $attempt = 0;

        while (true) {
            try {
                $purchase = DB::transaction(function () use ($validated, $request, $products) {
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
                        ]);
                    }

                    $purchase->update(['total' => $total]);

                    if ($request->boolean('receive_now')) {
                        $this->receiveLocked($purchase, (int) $request->user()->id);
                    }

                    return $purchase;
                });

                break;
            } catch (UniqueConstraintViolationException $exception) {
                if (++$attempt >= 5) {
                    throw $exception;
                }

                usleep(random_int(10_000, 50_000));
            }
        }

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
    public function receive(Request $request, Purchase $purchase): RedirectResponse
    {
        $error = DB::transaction(function () use ($purchase, $request) {
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);

            if ($locked->status !== Purchase::STATUS_ORDERED) {
                return 'Pembelian ini sudah diterima atau dibatalkan.';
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
    public function storePayment(Request $request, Purchase $purchase): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'paid_at' => ['required', 'date', 'before_or_equal:today'],
            'payment_method' => ['required', Rule::in(array_keys(Expense::PAYMENT_METHODS))],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($purchase, $validated, $request): void {
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);

            if ($locked->status === Purchase::STATUS_CANCELLED) {
                throw ValidationException::withMessages(['amount' => 'Pembelian yang dibatalkan tidak bisa dibayar.']);
            }

            if ((int) $validated['amount'] > $locked->outstanding()) {
                throw ValidationException::withMessages([
                    'amount' => 'Pembayaran melebihi sisa hutang (Rp '.number_format($locked->outstanding(), 0, ',', '.').').',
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
            $before = (int) $product->stock;
            $base = max(0, $before);
            $after = $before + $item->qty;

            $averageCost = $base + $item->qty > 0
                ? (int) round(($base * (int) $product->cost + $item->qty * $item->cost) / ($base + $item->qty))
                : $item->cost;

            $product->update(['stock' => $after, 'cost' => $averageCost]);

            StockAdjustment::create([
                'product_id' => $product->id,
                'user_id' => $userId,
                'qty_before' => $before,
                'qty_change' => $item->qty,
                'qty_after' => $after,
                'reason' => 'purchase',
                'note' => "Pembelian {$purchase->code}",
            ]);
        }

        $purchase->update([
            'status' => Purchase::STATUS_RECEIVED,
            'received_at' => now(),
            'received_by' => $userId,
        ]);
    }
}
