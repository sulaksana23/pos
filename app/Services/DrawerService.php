<?php

namespace App\Services;

use App\Models\CashierShift;
use App\Models\DebtPayment;
use App\Models\Expense;
use App\Models\PurchasePayment;
use App\Models\Transaction;
use App\Models\TransactionPayment;
use App\Models\TransactionReturn;
use App\Support\StoreClock;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Menghitung uang laci, untuk tutup kasir harian maupun shift per kasir.
 */
class DrawerService
{
    /**
     * Uang yang diterima di kasir pada rentang waktu, untuk satu kasir atau semuanya.
     *
     * @return array{cash_sales: int, non_cash_sales: int, credit_sales: int, cash_debt_payments: int, cash_refunds: int, transaction_count: int}
     */
    public function takings(CarbonInterface $from, CarbonInterface $to, ?int $userId = null): array
    {
        $sales = Transaction::query()
            ->completed()
            ->whereBetween('created_at', [$from, $to])
            ->when($userId, fn ($query) => $query->where('user_id', $userId));

        $payments = TransactionPayment::query()->whereIn('transaction_id', (clone $sales)->select('id'));

        return [
            'cash_sales' => (int) (clone $payments)->where('method', 'cash')->sum('amount') - (int) (clone $sales)->sum('change'),
            'non_cash_sales' => (int) (clone $payments)->whereNotIn('method', ['cash', Transaction::PAYMENT_CREDIT])->sum('amount'),
            'credit_sales' => (int) (clone $payments)->where('method', Transaction::PAYMENT_CREDIT)->sum('amount'),
            'cash_debt_payments' => (int) DebtPayment::query()
                ->where('method', 'cash')
                ->whereBetween('created_at', [$from, $to])
                ->when($userId, fn ($query) => $query->where('user_id', $userId))
                ->sum('amount'),
            'cash_refunds' => (int) TransactionReturn::query()
                ->whereBetween('created_at', [$from, $to])
                ->when($userId, fn ($query) => $query->where('user_id', $userId))
                ->whereHas('transaction', fn ($query) => $query->whereIn('payment_method', Transaction::CASH_REFUND_METHODS))
                ->sum(DB::raw('refund_total - debt_reduction')),
            'transaction_count' => (clone $sales)->count(),
        ];
    }

    /**
     * Isi laci seorang kasir yang seharusnya, dari buka shift sampai $end.
     *
     * @return array{cash_sales: int, cash_debt_payments: int, cash_refunds: int, cash_expenses: int, cash_in: int, cash_out: int, expected_cash: int}
     */
    public function shiftTotals(CashierShift $shift, CarbonInterface $end): array
    {
        $takings = $this->takings($shift->opened_at, $end, $shift->user_id);

        // Catatan bertanggal mundur adalah pembukuan hari lain, bukan uang dari laci ini.
        $firstDay = StoreClock::format($shift->opened_at, 'Y-m-d');
        $lastDay = StoreClock::format($end, 'Y-m-d');
        $paidOut = fn ($query, string $dateColumn) => (int) $query
            ->where('payment_method', 'cash')
            ->where('user_id', $shift->user_id)
            ->whereBetween('created_at', [$shift->opened_at, $end])
            ->whereDate($dateColumn, '>=', $firstDay)
            ->whereDate($dateColumn, '<=', $lastDay)
            ->sum('amount');

        $totals = [
            'cash_sales' => $takings['cash_sales'],
            'cash_debt_payments' => $takings['cash_debt_payments'],
            'cash_refunds' => $takings['cash_refunds'],
            'cash_expenses' => $paidOut(Expense::query(), 'date') + $paidOut(PurchasePayment::query(), 'paid_at'),
            'cash_in' => (int) $shift->movements()->where('direction', 'in')->sum('amount'),
            'cash_out' => (int) $shift->movements()->where('direction', 'out')->sum('amount'),
        ];

        return $totals + [
            'expected_cash' => $shift->opening_cash + $totals['cash_sales'] + $totals['cash_debt_payments'] + $totals['cash_in']
                - $totals['cash_refunds'] - $totals['cash_expenses'] - $totals['cash_out'],
        ];
    }
}
