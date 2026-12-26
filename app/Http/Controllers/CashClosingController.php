<?php

namespace App\Http\Controllers;

use App\Http\Requests\CashClosing\CashClosingFilterRequest;
use App\Http\Requests\CashClosing\StoreCashClosingRequest;
use App\Models\ActivityLog;
use App\Models\CashClosing;
use App\Models\DebtPayment;
use App\Models\Expense;
use App\Models\PurchasePayment;
use App\Models\Transaction;
use App\Models\TransactionPayment;
use App\Models\TransactionReturn;
use App\Support\Money;
use App\Support\StoreClock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CashClosingController extends Controller
{
    /**
     * Halaman tutup kasir: ringkasan tanggal terpilih dan riwayat.
     */
    public function index(CashClosingFilterRequest $request): View
    {
        $validated = $request->validated();

        $date = ! empty($validated['date'])
            ? Carbon::parse($validated['date'])->startOfDay()
            : StoreClock::today();

        if ($date->gt(StoreClock::today())) {
            $date = StoreClock::today();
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
    public function store(StoreCashClosingRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $date = Carbon::parse($validated['date'])->startOfDay();

        if (CashClosing::whereDate('date', $date->toDateString())->exists()) {
            throw ValidationException::withMessages([
                'date' => 'Tanggal ini sudah ditutup. Pilih tanggal lain.',
            ]);
        }

        $summary = $this->summaryForDate($date);
        $expected = (int) $validated['opening_cash'] + $summary['cash_sales'] + $summary['cash_debt_payments'] - $summary['cash_refunds'] - $summary['cash_expenses'];
        $difference = (int) $validated['counted_cash'] - $expected;

        try {
            $closing = CashClosing::create([
                'date' => $date->toDateString(),
                'user_id' => $request->user()->id,
                'opening_cash' => (int) $validated['opening_cash'],
                'cash_sales' => $summary['cash_sales'],
                'cash_debt_payments' => $summary['cash_debt_payments'],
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
            ->with('success', "Tutup kasir {$date->format('d/m/Y')} disimpan (selisih {$status} ".Money::rupiah(abs($difference)).').');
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
            ->whereBetween('created_at', StoreClock::range($date));

        $paymentsToday = TransactionPayment::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_payments.transaction_id')
            ->where('transactions.status', Transaction::STATUS_COMPLETED)
            ->whereBetween('transactions.created_at', StoreClock::range($date));

        $cashTendered = (int) (clone $paymentsToday)->where('transaction_payments.method', 'cash')->sum('transaction_payments.amount');
        $cashChange = (int) (clone $completed)->sum('change');
        $cashSales = $cashTendered - $cashChange;
        $nonCashSales = (int) (clone $paymentsToday)->whereNotIn('transaction_payments.method', ['cash', Transaction::PAYMENT_CREDIT])->sum('transaction_payments.amount');
        $creditSales = (int) (clone $paymentsToday)->where('transaction_payments.method', Transaction::PAYMENT_CREDIT)->sum('transaction_payments.amount');
        $transactionCount = (clone $completed)->count();

        $cashRefunds = (int) TransactionReturn::query()
            ->whereBetween('created_at', StoreClock::range($date))
            ->whereHas('transaction', fn ($query) => $query->whereIn('payment_method', Transaction::CASH_REFUND_METHODS))
            ->sum(DB::raw('refund_total - debt_reduction'));

        $cashDebtPayments = (int) DebtPayment::query()
            ->where('method', 'cash')
            ->whereBetween('created_at', StoreClock::range($date))
            ->sum('amount');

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
            'credit_sales' => $creditSales,
            'cash_debt_payments' => $cashDebtPayments,
            'cash_refunds' => $cashRefunds,
            'cash_expenses' => $cashExpenses,
            'transaction_count' => $transactionCount,
        ];
    }
}
