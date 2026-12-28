<?php

namespace App\Http\Controllers;

use App\Http\Requests\Purchase\PurchaseFilterRequest;
use App\Http\Requests\Purchase\PurchaseRequest;
use App\Http\Requests\Purchase\StorePurchasePaymentRequest;
use App\Models\ActivityLog;
use App\Models\Expense;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use App\Services\PurchasingService;
use App\Services\RestockService;
use App\Services\StockService;
use App\Support\Money;
use App\Support\RetryOnDuplicate;
use App\Support\StoreClock;
use App\Support\WhatsApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PurchaseController extends Controller
{
    public function __construct(
        private readonly PurchasingService $purchasing,
        private readonly StockService $stock,
        private readonly RestockService $restock,
    ) {}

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
            'ordered' => Purchase::whereIn('status', Purchase::AWAITING)->count(),
            'debt' => (int) Purchase::query()->unpaid()->selectRaw('COALESCE(SUM(total - returned_total - paid_amount), 0) as debt')->value('debt'),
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
        return $this->form(new Purchase(['ordered_at' => StoreClock::today()]));
    }

    /**
     * Buat pesanan pembelian (PO). Stok baru bertambah saat barang diterima.
     */
    public function store(PurchaseRequest $request): RedirectResponse
    {
        $purchase = RetryOnDuplicate::transaction(function () use ($request) {
            $purchase = Purchase::create([
                ...$request->purchaseData(),
                'code' => Purchase::nextCode(),
                'user_id' => $request->user()->id,
                'status' => Purchase::STATUS_ORDERED,
            ]);
            $purchase->update(['total' => $this->purchasing->writeItems($purchase, $request->validated('items'))]);

            if ($request->boolean('receive_now')) {
                $this->purchasing->receive($purchase, (int) $request->user()->id);
            }

            return $purchase;
        });

        return redirect()->route('purchases.show', $purchase)->with('success', "Pembelian {$purchase->code} berhasil dibuat.");
    }

    public function edit(Purchase $purchase): View|RedirectResponse
    {
        if (! $purchase->awaitsGoods()) {
            return redirect()->route('purchases.show', $purchase)->with('error', 'Pembelian yang sudah selesai tidak bisa diubah.');
        }

        return $this->form($purchase);
    }

    /**
     * Ubah PO. Setelah ada barang yang datang, hanya tanggal dan catatannya yang masih bisa berubah.
     */
    public function update(PurchaseRequest $request, Purchase $purchase): RedirectResponse
    {
        $before = $purchase->total;

        $purchase = DB::transaction(function () use ($request, $purchase) {
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);

            // Statusnya bisa berubah sejak formulir diperiksa, mis. barangnya baru saja diterima.
            if (! $locked->awaitsGoods() || $locked->status !== $purchase->status) {
                throw ValidationException::withMessages(['items' => 'Status pembelian ini sudah berubah. Muat ulang halaman lalu coba lagi.']);
            }

            $locked->fill($request->purchaseData());

            if (! $request->itemsLocked()) {
                $locked->items()->delete();
                $locked->total = $this->purchasing->writeItems($locked, $request->validated('items'));
            }

            $locked->save();

            return $locked;
        });

        ActivityLog::record('purchase.update', "Ubah pembelian {$purchase->code}", $purchase, [
            'total_before' => $before,
            'total' => $purchase->total,
        ]);

        return redirect()->route('purchases.show', $purchase)->with('success', "Pembelian {$purchase->code} diperbarui.");
    }

    public function show(Purchase $purchase): View
    {
        $purchase->load(['supplier', 'user', 'receivedBy', 'items', 'payments.user', 'receipts.user', 'receipts.items.purchaseItem', 'returns.user', 'returns.items.purchaseItem']);

        return view('purchases.show', [
            'purchase' => $purchase,
            'paymentMethods' => Expense::PAYMENT_METHODS,
            'returnReasons' => PurchaseReturn::REASONS,
            'whatsappUrl' => WhatsApp::purchaseOrder($purchase),
        ]);
    }

    public function print(Purchase $purchase): View
    {
        return view('purchases.print', [
            'purchase' => $purchase->load('supplier'),
            'title' => 'Pesanan Pembelian (PO)',
            'code' => $purchase->code,
            'details' => array_filter([
                'Tanggal pesan' => $purchase->ordered_at->format('d/m/Y'),
                'Status' => $purchase->statusLabel(),
                'Terima paling lambat' => $purchase->not_after?->format('d/m/Y'),
                'Jatuh tempo' => $purchase->due_date?->format('d/m/Y'),
            ]),
            'rows' => $purchase->items()->orderBy('id')->get()->map(fn (PurchaseItem $item) => [
                'name' => $item->product_name,
                'qty' => $item->qtyLabel($item->qty),
                'price' => $item->unitCost(),
                'subtotal' => $item->subtotal,
            ]),
            'total' => $purchase->total,
            'note' => $purchase->note,
            'signatures' => ['Pemesan', 'Supplier'],
        ]);
    }

    /**
     * Batalkan pesanan yang belum datang, atau tutup sisa pesanan yang baru datang sebagian.
     */
    public function cancel(Purchase $purchase): RedirectResponse
    {
        if ($purchase->status === Purchase::STATUS_PARTIALLY_RECEIVED) {
            $dropped = $this->purchasing->closeShort($purchase);
            ActivityLog::record('purchase.close', "Tutup sisa PO {$purchase->code}", $purchase, ['dropped' => $dropped]);

            return redirect()->route('purchases.show', $purchase)
                ->with('success', "Sisa PO {$purchase->code} ditutup. Tagihan berkurang ".Money::rupiah($dropped).'.');
        }

        if ($purchase->status !== Purchase::STATUS_ORDERED) {
            return redirect()->route('purchases.show', $purchase)->with('error', 'Hanya pesanan yang belum diterima yang bisa dibatalkan.');
        }

        $overpaid = $this->purchasing->cancel($purchase);
        ActivityLog::record('purchase.cancel', "Batalkan pembelian {$purchase->code}", $purchase, ['total' => $purchase->total]);

        return redirect()->route('purchases.show', $purchase)->with('success', $overpaid > 0
            ? "Pembelian {$purchase->code} dibatalkan. Tagih kembali ".Money::rupiah($overpaid).' yang sudah dibayar ke supplier.'
            : "Pembelian {$purchase->code} dibatalkan.");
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
     * Formulir PO, kosong atau berisi pesanan yang sedang diubah.
     */
    private function form(Purchase $purchase): View
    {
        $products = $this->stock->localize(
            Product::query()->with('units')->orderBy('name')->get(['id', 'sku', 'name', 'cost', 'stock'])
        );

        return view('purchases.form', [
            'purchase' => $purchase,
            'itemsLocked' => $purchase->status === Purchase::STATUS_PARTIALLY_RECEIVED,
            'suppliers' => Supplier::query()
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $purchase->supplier_id))
                ->orderBy('name')
                ->get(['id', 'name', 'payment_terms']),
            'products' => $products->map(fn (Product $product) => [
                'id' => $product->id,
                'label' => "{$product->name} ({$product->sku})",
                'cost' => $product->cost,
                'stock' => $product->stock,
                'units' => $product->units->map(fn (ProductUnit $unit) => $unit->only(['id', 'name', 'qty'])),
            ]),
            'suggestions' => $purchase->exists ? [] : $this->restock->suggestions(),
            'rows' => $purchase->items->map(function (PurchaseItem $item): array {
                // Satuan yang sudah dihapus kembali ditulis per biji.
                $size = $item->unit_id === null ? 1 : $item->unit_qty;

                return [
                    'product_id' => $item->product_id,
                    'unit_id' => $item->unit_id,
                    'qty' => intdiv($item->qty, $size),
                    'cost' => $size > 1 ? $item->unitCost() : $item->cost,
                    'expires_at' => $item->expires_at?->toDateString(),
                ];
            }),
        ]);
    }
}
