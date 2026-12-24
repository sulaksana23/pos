<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\KitchenTicket;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\Voucher;
use App\Services\ReturnService;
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
            ? Product::where('is_active', true)->where('stock', '>', 0)->orderBy('name')->get(['id', 'sku', 'name', 'price', 'stock'])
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
    public function storeReturn(Request $request, Transaction $transaction, ReturnService $returns): RedirectResponse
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
}
