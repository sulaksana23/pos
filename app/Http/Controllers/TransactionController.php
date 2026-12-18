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

        $transaction->load(['items', 'user', 'voidedBy']);

        return view('transactions.show', compact('transaction'));
    }

    /**
     * Struk siap cetak.
     */
    public function receipt(Request $request, Transaction $transaction): View
    {
        $this->authorizeTransaction($request, $transaction);

        $transaction->load(['items', 'user']);

        return view('transactions.receipt', compact('transaction'));
    }

    /**
     * Batalkan transaksi (khusus admin) dan kembalikan stok produk.
     */
    public function void(Request $request, Transaction $transaction): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $voided = DB::transaction(function () use ($request, $transaction, $validated) {
            $locked = Transaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($locked->isVoided()) {
                return false;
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

            return true;
        });

        if (! $voided) {
            return redirect()->route('transactions.show', $transaction)
                ->with('error', 'Transaksi ini sudah dibatalkan sebelumnya.');
        }

        return redirect()->route('transactions.show', $transaction)
            ->with('success', 'Transaksi dibatalkan dan stok produk sudah dikembalikan.');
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
