<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TransactionController extends Controller
{
    /**
     * Daftar transaksi dengan filter tanggal dan nomor struk.
     */
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:64'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in([Transaction::STATUS_COMPLETED, Transaction::STATUS_VOID])],
        ]);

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
            ->when($from, fn (Builder $query) => $query->where('created_at', '>=', $from))
            ->when($to, fn (Builder $query) => $query->where('created_at', '<=', $to))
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

        $transaction->load(['items', 'user', 'voidedBy', 'returns.user', 'returns.items', 'payments']);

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

        return view('transactions.show', compact(
            'transaction',
            'returnedQty',
            'returnedTotal',
            'isFullyReturned',
        ));
    }

    /**
     * Struk siap cetak.
     */
    public function receipt(Request $request, Transaction $transaction): View
    {
        $this->authorizeTransaction($request, $transaction);

        $transaction->load(['items', 'user', 'returns', 'payments']);

        $returnedTotal = (int) $transaction->returns->sum('refund_total');

        return view('transactions.receipt', compact('transaction', 'returnedTotal'));
    }

    /**
     * Batalkan transaksi (khusus admin) dan kembalikan stok produk.
     */
    public function void(Request $request, Transaction $transaction): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $result = DB::transaction(function () use ($request, $transaction, $validated) {
            $locked = Transaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($locked->isVoided()) {
                return 'voided';
            }

            if ($locked->returns()->exists()) {
                return 'returns';
            }

            foreach ($locked->items as $item) {
                Product::whereKey($item->product_id)->increment('stock', $item->qty);
            }

            $locked->update([
                'status' => Transaction::STATUS_VOID,
                'voided_at' => now(),
                'void_reason' => trim($validated['reason']),
                'voided_by' => $request->user()->id,
            ]);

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

        return redirect()->route('transactions.show', $transaction)
            ->with('success', 'Transaksi dibatalkan dan stok produk sudah dikembalikan.');
    }

    /**
     * Catat retur sebagian barang (khusus admin) dan kembalikan stoknya.
     */
    public function storeReturn(Request $request, Transaction $transaction): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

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

        $error = DB::transaction(function () use ($request, $transaction, $validated, $requested) {
            $locked = Transaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($locked->isVoided()) {
                return 'Transaksi yang sudah dibatalkan tidak dapat diretur.';
            }

            $items = $locked->items()->get()->keyBy('id');
            $existingReturns = $locked->returns()->with('items')->get();

            $returnedQty = [];
            $returnedQtyTotal = 0;
            $returnedItemDiscountByItem = [];

            foreach ($existingReturns as $existingReturn) {
                foreach ($existingReturn->items as $returnItem) {
                    $returnedQty[$returnItem->transaction_item_id] = ($returnedQty[$returnItem->transaction_item_id] ?? 0)
                        + $returnItem->qty;
                    $returnedQtyTotal += $returnItem->qty;
                    $returnedItemDiscountByItem[$returnItem->transaction_item_id] =
                        ($returnedItemDiscountByItem[$returnItem->transaction_item_id] ?? 0) + $returnItem->discount_share;
                }
            }

            $returnedGross = (int) $existingReturns->sum('gross_amount');
            $returnedDiscount = (int) $existingReturns->sum('discount_share');
            $returnedTax = (int) $existingReturns->sum('tax_share');
            $returnedRefund = (int) $existingReturns->sum('refund_total');
            $returnedCost = (int) $existingReturns->sum('cost_total');
            $returnedItemDiscount = (int) array_sum($returnedItemDiscountByItem);

            $itemDiscountTotal = (int) $items->sum('discount');
            $orderDiscount = max(0, (int) $locked->discount - $itemDiscountTotal);

            $grossReturn = 0;
            $costReturn = 0;
            $qtyReturnSum = 0;
            $itemDiscountReturn = 0;
            $rows = [];

            foreach ($requested as $itemId => $qty) {
                $item = $items->get($itemId);

                if (! $item) {
                    throw ValidationException::withMessages([
                        'items' => 'Ada barang yang tidak ditemukan pada transaksi ini.',
                    ]);
                }

                $returnedBefore = $returnedQty[$itemId] ?? 0;
                $remaining = $item->qty - $returnedBefore;

                if ($qty > $remaining) {
                    throw ValidationException::withMessages([
                        'items' => "Jumlah retur {$item->product_name} melebihi sisa yang bisa diretur ({$remaining}).",
                    ]);
                }

                // Porsi diskon item yang diretur proporsional terhadap qty.
                // Retur yang menghabiskan sisa item mengambil sisa diskon itemnya.
                $alreadyShared = $returnedItemDiscountByItem[$itemId] ?? 0;
                $remainingItemDiscount = max(0, (int) $item->discount - $alreadyShared);
                $returnedAfter = $returnedBefore + $qty;
                $lineDiscountShare = $returnedAfter >= $item->qty
                    ? $remainingItemDiscount
                    : max(0, min($remainingItemDiscount, (int) round($item->discount * $returnedAfter / $item->qty) - $alreadyShared));

                $grossReturn += $item->price * $qty;
                $costReturn += $item->cost * $qty;
                $qtyReturnSum += $qty;
                $itemDiscountReturn += $lineDiscountShare;

                $rows[] = [
                    'transaction_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'product_name' => $item->product_name,
                    'price' => $item->price,
                    'cost' => $item->cost,
                    'qty' => $qty,
                    'subtotal' => $item->price * $qty,
                    'discount_share' => $lineDiscountShare,
                ];
            }

            $originalQtyTotal = (int) $items->sum('qty');
            $remainingGross = max(0, $locked->subtotal - $returnedGross);
            $remainingDiscount = max(0, $locked->discount - $returnedDiscount);
            $remainingTax = max(0, $locked->tax - $returnedTax);
            $remainingRefund = max(0, $locked->total - $returnedRefund);

            $isFullReturn = ($returnedQtyTotal + $qtyReturnSum) >= $originalQtyTotal;

            if ($isFullReturn) {
                // Retur terakhir: habiskan sisa pembagian diskon/pajak agar totalnya pas.
                $grossReturn = $remainingGross;
                $discountShare = $remainingDiscount;
                $taxShare = $remainingTax;
                $refundTotal = $remainingRefund;
            } else {
                $returnedOrderDiscount = max(0, $returnedDiscount - $returnedItemDiscount);
                $remainingOrderDiscount = max(0, $orderDiscount - $returnedOrderDiscount);
                $orderDiscountShare = 0;
                $taxShare = 0;

                if ($locked->subtotal > 0) {
                    $cumulativeGross = $returnedGross + $grossReturn;
                    $cumulativeOrderDiscount = (int) round($orderDiscount * $cumulativeGross / $locked->subtotal);
                    $orderDiscountShare = max(0, min($remainingOrderDiscount, $cumulativeOrderDiscount - $returnedOrderDiscount));
                }

                $discountShare = $itemDiscountReturn + $orderDiscountShare;

                $netSales = $locked->subtotal - $locked->discount;

                if ($netSales > 0 && $locked->tax > 0) {
                    $cumulativeNet = ($returnedGross + $grossReturn) - ($returnedDiscount + $discountShare);
                    $cumulativeTax = (int) round($locked->tax * $cumulativeNet / $netSales);
                    $taxShare = max(0, min($remainingTax, $cumulativeTax - $returnedTax));
                }

                $refundTotal = max(0, $grossReturn - $discountShare + $taxShare);
                $refundTotal = min($refundTotal, $remainingRefund);
            }

            $return = $locked->returns()->create([
                'user_id' => $request->user()->id,
                'reason' => trim($validated['reason']),
                'gross_amount' => $grossReturn,
                'discount_share' => $discountShare,
                'tax_share' => $taxShare,
                'refund_total' => $refundTotal,
                'cost_total' => $costReturn,
            ]);

            foreach ($rows as $row) {
                $return->items()->create($row);
                Product::whereKey($row['product_id'])->increment('stock', $row['qty']);
            }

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
}
