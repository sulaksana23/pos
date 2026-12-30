<?php

namespace App\Http\Controllers;

use App\Events\KitchenTicketsChanged;
use App\Exceptions\ThermalPrinterException;
use App\Http\Requests\Transaction\StoreReturnRequest;
use App\Http\Requests\Transaction\TransactionFilterRequest;
use App\Http\Requests\Transaction\VoidTransactionRequest;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\KitchenTicket;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\Voucher;
use App\Services\DebtService;
use App\Services\RecipeService;
use App\Services\ReturnService;
use App\Services\StockService;
use App\Services\ThermalPrinter;
use App\Support\StoreClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TransactionController extends Controller
{
    /**
     * Daftar transaksi dengan filter tanggal dan nomor struk.
     */
    public function index(TransactionFilterRequest $request): View
    {
        $validated = $request->validated();

        $from = ! empty($validated['from']) ? Carbon::parse($validated['from'])->startOfDay() : null;
        $to = ! empty($validated['to']) ? Carbon::parse($validated['to'])->endOfDay() : null;

        if ($from && $to && $from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        $base = $this->scopedQuery($request)
            ->when(! empty($validated['q']), fn (Builder $query) => $query->where(
                'receipt_no',
                'like',
                '%'.$validated['q'].'%'
            ))
            ->when($from, fn (Builder $query) => $query->where('created_at', '>=', StoreClock::startOf($from)))
            ->when($to, fn (Builder $query) => $query->where('created_at', '<=', StoreClock::endOf($to)))
            ->when(! empty($validated['status']), fn (Builder $query) => $query->where('status', $validated['status']));

        $completed = (clone $base)->where('status', Transaction::STATUS_COMPLETED);

        $summary = [
            'count' => (clone $base)->count(),
            'total' => (int) (clone $completed)->sum('total'),
            'void_count' => (int) (clone $base)->where('status', Transaction::STATUS_VOID)->count(),
            'items' => (int) (clone $completed)->withSum('items as items_qty', 'qty')->pluck('items_qty')->sum(),
        ];

        $transactions = $base->latest()->paginate(15)->withQueryString();

        return view('transactions.index', compact('transactions', 'summary', 'from', 'to'));
    }

    /**
     * Detail satu transaksi.
     */
    public function show(Request $request, Transaction $transaction): View
    {
        $this->authorizeTransaction($request, $transaction);

        $transaction->load(['items', 'user', 'voidedBy', 'returns.user', 'returns.items', 'payments', 'exchangeOf', 'exchanges', 'customer']);

        $returnedQty = [];

        foreach ($transaction->returns as $return) {
            foreach ($return->items as $returnItem) {
                $returnedQty[$returnItem->transaction_item_id] = ($returnedQty[$returnItem->transaction_item_id] ?? 0)
                    + $returnItem->qty;
            }
        }

        $returnedTotal = (int) $transaction->returns->sum('refund_total');
        $returnedQtyTotal = (int) $transaction->returns->sum(fn ($return) => $return->items->sum('qty'));
        $originalQtyTotal = (int) $transaction->items->sum('qty');
        $isFullyReturned = $originalQtyTotal > 0 && $returnedQtyTotal >= $originalQtyTotal;

        $exchangeProducts = auth()->user()->isAdmin()
            ? app(RecipeService::class)->portions(app(StockService::class)->localize(Product::query()->forSale()
                ->with(['modifierGroups' => fn ($query) => $query->where('is_active', true)->with('modifiers')])
                ->orderBy('name')
                ->get(['id', 'sku', 'name', 'price', 'stock'])))
                ->where('stock', '>', 0)
                ->map(fn (Product $product) => [
                    ...$product->only(['id', 'name', 'price', 'stock']),
                    'modifier_groups' => $product->modifierGroups
                        ->map(fn (ModifierGroup $group) => $group->toPayload())
                        ->filter(fn (array $group) => $group['options'] !== [])
                        ->values(),
                ])
                ->values()
            : collect();

        return view('transactions.show', compact(
            'transaction',
            'returnedQty',
            'returnedTotal',
            'isFullyReturned',
            'exchangeProducts',
        ));
    }

    /**
     * Struk siap cetak.
     */
    public function receipt(Request $request, Transaction $transaction): View
    {
        $this->authorizeTransaction($request, $transaction);

        $transaction->load(['items', 'user', 'returns', 'payments', 'exchangeOf', 'customer']);

        $returnedTotal = (int) $transaction->returns->sum('refund_total');

        return view('transactions.receipt', compact('transaction', 'returnedTotal'));
    }

    /**
     * Batalkan transaksi (khusus admin) dan kembalikan stok produk.
     */
    public function void(VoidTransactionRequest $request, Transaction $transaction, DebtService $debts, RecipeService $recipes): RedirectResponse
    {
        $validated = $request->validated();

        $result = DB::transaction(function () use ($request, $transaction, $validated, $debts, $recipes) {
            $locked = Transaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($locked->isVoided()) {
                return 'voided';
            }

            if ($locked->returns()->exists()) {
                return 'returns';
            }

            if (! $debts->cancel($locked)) {
                return 'debt_paid';
            }

            foreach ($locked->items as $item) {
                $recipes->change((int) $item->product_id, $item->qty * $item->unit_qty);
            }

            // Kuota voucher yang terpakai dikembalikan.
            if ($locked->voucher_id) {
                Voucher::whereKey($locked->voucher_id)->where('used_count', '>', 0)->decrement('used_count');
            }

            // Poin pelanggan dikembalikan: poin yang ditukar kembali, poin yang didapat ditarik.
            if ($locked->customer_id && ($locked->points_earned > 0 || $locked->points_redeemed > 0)) {
                $customer = Customer::query()->lockForUpdate()->find($locked->customer_id);

                $customer?->update([
                    'points' => max(0, $customer->points + $locked->points_redeemed - $locked->points_earned),
                ]);
            }

            $locked->update([
                'status' => Transaction::STATUS_VOID,
                'voided_at' => now(),
                'void_reason' => trim($validated['reason']),
                'voided_by' => $request->user()->id,
            ]);

            // Tiket dapur transaksi yang dibatalkan ikut ditutup.
            KitchenTicket::where('transaction_id', $locked->id)
                ->where('status', '!=', KitchenTicket::STATUS_COMPLETED)
                ->update([
                    'status' => KitchenTicket::STATUS_COMPLETED,
                    'completed_at' => now(),
                ]);

            KitchenTicketsChanged::notify('updated', [], $locked->table_number);

            return 'ok';
        });

        if ($result === 'voided') {
            return redirect()->route('transactions.show', $transaction)
                ->with('error', 'Transaksi ini sudah dibatalkan sebelumnya.');
        }

        if ($result === 'returns') {
            return redirect()->route('transactions.show', $transaction)
                ->with('error', 'Transaksi yang sudah punya retur tidak dapat dibatalkan. Retur sisa barangnya saja.');
        }

        if ($result === 'debt_paid') {
            return redirect()->route('transactions.show', $transaction)
                ->with('error', 'Kasbon transaksi ini sudah dibayar, jadi tidak bisa dibatalkan. Pakai retur agar uangnya tercatat.');
        }

        ActivityLog::record('transaction.void', "Void transaksi {$transaction->receipt_no}", $transaction, [
            'reason' => trim($validated['reason']),
            'total' => (int) $transaction->total,
        ]);

        return redirect()->route('transactions.show', $transaction)
            ->with('success', 'Transaksi dibatalkan dan stok produk sudah dikembalikan.');
    }

    /**
     * Catat retur sebagian barang (khusus admin) dan kembalikan stoknya.
     */
    public function storeReturn(StoreReturnRequest $request, Transaction $transaction, ReturnService $returns): RedirectResponse
    {
        $validated = $request->validated();

        $requested = [];

        foreach ($validated['items'] as $itemId => $qty) {
            $qty = (int) $qty;

            if ($qty > 0) {
                $requested[(int) $itemId] = $qty;
            }
        }

        if ($requested === []) {
            throw ValidationException::withMessages([
                'items' => 'Pilih minimal satu barang dengan jumlah retur lebih dari 0.',
            ]);
        }

        $error = DB::transaction(function () use ($request, $transaction, $validated, $requested, $returns) {
            $locked = Transaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($locked->isVoided()) {
                return 'Transaksi yang sudah dibatalkan tidak dapat diretur.';
            }

            $return = $returns->record($locked, $requested, trim($validated['reason']), (int) $request->user()->id);

            ActivityLog::record('transaction.return', "Retur barang dari transaksi {$locked->receipt_no}", $locked, [
                'reason' => trim($validated['reason']),
                'return_id' => $return->id,
                'items' => $requested,
            ]);

            return null;
        });

        if ($error) {
            return redirect()->route('transactions.show', $transaction)->with('error', $error);
        }

        return redirect()->route('transactions.show', $transaction)
            ->with('success', 'Retur berhasil dicatat dan stok produk sudah dikembalikan.');
    }

    /**
     * Admin melihat semua transaksi; kasir hanya transaksinya sendiri.
     */
    private function scopedQuery(Request $request): Builder
    {
        return Transaction::query()
            ->with('user')
            ->withCount('items')
            ->withSum('items as items_qty', 'qty')
            ->withSum('returns as refund_total', 'refund_total')
            ->when(
                ! $request->user()->isAdmin(),
                fn (Builder $query) => $query->where('user_id', $request->user()->id)
            );
    }

    private function authorizeTransaction(Request $request, Transaction $transaction): void
    {
        $user = $request->user();

        abort_unless($user->isAdmin() || $transaction->user_id === $user->id, 403);
    }

    /**
     * Cetak struk langsung ke printer thermal jaringan.
     */
    public function printThermal(Request $request, Transaction $transaction, ThermalPrinter $printer): JsonResponse|RedirectResponse
    {
        $this->authorizeTransaction($request, $transaction);

        try {
            $printer->printReceipt($transaction);
        } catch (ThermalPrinterException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json(['printed' => true]);
        }

        return back()->with('success', 'Struk berhasil dikirim ke printer.');
    }
}
