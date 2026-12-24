<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\CashClosing;
use App\Models\Expense;
use App\Models\PurchasePayment;
use App\Models\Transaction;
use App\Models\TransactionPayment;
use App\Models\TransactionReturn;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CashClosingController extends Controller
{
    /**
     * Halaman tutup kasir: ringkasan tanggal terpilih dan riwayat.
     */
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date'],
        ]);

        $date = ! empty($validated['date'])
            ? Carbon::parse($validated['date'])->startOfDay()
            : today();

        if ($date->gt(today())) {
            $date = today();
        }

        $summary = $this->summaryForDate($date);
        $closing = CashClosing::with('user')
            ->whereDate('date', $date->toDateString())
            ->first();

        $history = CashClosing::with('user')
            ->orderByDesc('date')
            ->paginate(12)
            ->withQueryString();

        return view('cash-closings.index', compact('date', 'summary', 'closing', 'history'));
    }

    /**
     * Simpan tutup kasir untuk tanggal tertentu.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
            'opening_cash' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'counted_cash' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $date = Carbon::parse($validated['date'])->startOfDay();

        if (CashClosing::whereDate('date', $date->toDateString())->exists()) {
            throw ValidationException::withMessages([
                'date' => 'Tanggal ini sudah ditutup. Pilih tanggal lain.',
            ]);
        }

        $summary = $this->summaryForDate($date);
        $expected = (int) $validated['opening_cash'] + $summary['cash_sales'] - $summary['cash_refunds'] - $summary['cash_expenses'];
        $difference = (int) $validated['counted_cash'] - $expected;

        try {
            $closing = CashClosing::create([
                'date' => $date->toDateString(),
                'user_id' => $request->user()->id,
                'opening_cash' => (int) $validated['opening_cash'],
                'cash_sales' => $summary['cash_sales'],
                'cash_refunds' => $summary['cash_refunds'],
                'cash_expenses' => $summary['cash_expenses'],
                'expected_cash' => $expected,
                'counted_cash' => (int) $validated['counted_cash'],
                'difference' => $difference,
                'note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'date' => 'Tanggal ini sudah ditutup. Pilih tanggal lain.',
            ]);
        }

        $status = $difference === 0 ? 'sesuai' : ($difference > 0 ? 'lebih' : 'kurang');

        ActivityLog::record('cash_closing.create', "Tutup kasir {$date->format('d/m/Y')} (selisih {$status})", $closing, [
            'expected_cash' => $expected,
            'counted_cash' => (int) $validated['counted_cash'],
            'difference' => $difference,
        ]);

        return redirect()->route('cash-closings.index', ['date' => $date->toDateString()])
            ->with('success', "Tutup kasir {$date->format('d/m/Y')} disimpan (selisih {$status} Rp ".number_format(abs($difference), 0, ',', '.').').');
    }

    /**
     * Hitung ringkasan kas untuk satu tanggal.
     *
     * @return array<string, int>
     */
    private function summaryForDate(Carbon $date): array
    {
        $completed = Transaction::query()
            ->completed()
            ->whereDate('created_at', $date->toDateString());

        $paymentsToday = TransactionPayment::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_payments.transaction_id')
            ->where('transactions.status', Transaction::STATUS_COMPLETED)
            ->whereDate('transactions.created_at', $date->toDateString());

        $cashTendered = (int) (clone $paymentsToday)->where('transaction_payments.method', 'cash')->sum('transaction_payments.amount');
        $cashChange = (int) (clone $completed)->sum('change');
        $cashSales = $cashTendered - $cashChange;
        $nonCashSales = (int) (clone $paymentsToday)->where('transaction_payments.method', '!=', 'cash')->sum('transaction_payments.amount');
        $transactionCount = (clone $completed)->count();

        $cashRefunds = (int) TransactionReturn::query()
            ->whereDate('created_at', $date->toDateString())
            ->whereHas('transaction', fn ($query) => $query->whereIn('payment_method', ['cash', 'mixed']))
            ->sum('refund_total');

        $cashExpenses = (int) Expense::query()
            ->where('payment_method', 'cash')
            ->whereDate('date', $date->toDateString())
            ->sum('amount');

        // Pembayaran ke supplier secara tunai juga mengurangi uang di laci.
        $cashExpenses += (int) PurchasePayment::query()
            ->where('payment_method', 'cash')
            ->whereDate('paid_at', $date->toDateString())
            ->sum('amount');

        return [
            'cash_sales' => $cashSales,
            'non_cash_sales' => $nonCashSales,
            'cash_refunds' => $cashRefunds,
            'cash_expenses' => $cashExpenses,
            'transaction_count' => $transactionCount,
        ];
    }
}
