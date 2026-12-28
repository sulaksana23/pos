<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\DebtPayment;
use App\Models\Expense;
use App\Models\PurchasePayment;
use App\Models\Transaction;
use App\Models\TransactionPayment;
use App\Models\TransactionReturn;
use App\Support\StoreClock;
use Illuminate\Support\Carbon;

class CashFlowReportService
{
    /**
     * Arus kas harian: penerimaan tunai/non-tunai, refund, pengeluaran, pembayaran ke supplier, dan arus kas bersih.
     *
     * @return array<string, mixed>
     */
    public function build(Carbon $from, Carbon $to): array
    {
        [$start, $end] = StoreClock::range($from, $to);

        $payments = TransactionPayment::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_payments.transaction_id')
            ->where('transactions.branch_id', Branch::currentId())
            ->where('transactions.status', Transaction::STATUS_COMPLETED)
            ->whereBetween('transactions.created_at', [$start, $end])
            ->where('transaction_payments.method', '!=', Transaction::PAYMENT_CREDIT)
            ->selectRaw(StoreClock::dateSql('transactions.created_at').' as date, transaction_payments.method as method, SUM(transaction_payments.amount) as total')
            ->groupBy('date', 'transaction_payments.method')
            ->get();

        // Kasbon baru dihitung sebagai kas masuk saat dibayar.
        $debtPayments = DebtPayment::query()
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw(StoreClock::dateSql('created_at').' as date, method, SUM(amount) as total')
            ->groupBy('date', 'method')
            ->toBase()
            ->get();

        $creditSales = (int) TransactionPayment::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_payments.transaction_id')
            ->where('transactions.branch_id', Branch::currentId())
            ->where('transactions.status', Transaction::STATUS_COMPLETED)
            ->where('transaction_payments.method', Transaction::PAYMENT_CREDIT)
            ->whereBetween('transactions.created_at', [$start, $end])
            ->sum('transaction_payments.amount');

        $changes = Transaction::query()
            ->completed()
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw(StoreClock::dateSql('created_at').' as date, SUM(change) as total')
            ->groupBy('date')
            ->pluck('total', 'date');

        // Retur dari transaksi tunai/gabungan/kasbon mengurangi kas tunai (setelah memotong kasbon); lainnya mengurangi metode asalnya.
        $returns = TransactionReturn::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_returns.transaction_id')
            ->whereBetween('transaction_returns.created_at', [$start, $end])
            ->selectRaw(StoreClock::dateSql('transaction_returns.created_at')." as date, CASE WHEN transactions.payment_method IN ('cash', 'mixed', 'credit') THEN 'cash' ELSE transactions.payment_method END as method, SUM(transaction_returns.refund_total - transaction_returns.debt_reduction) as total")
            ->groupBy('date', 'method')
            ->get();

        $dailyPayments = $payments->toBase()->concat($debtPayments)->groupBy('date');
        $dailyReturns = $returns->groupBy('date');

        $expenses = Expense::query()
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->get(['date', 'category', 'amount', 'payment_method']);

        $dailyExpenses = $expenses->groupBy(fn (Expense $expense) => $expense->date->format('Y-m-d'));

        // Uang kembali dari supplier tersimpan negatif, jadi mengurangi pembayaran hari itu.
        $dailySupplier = PurchasePayment::query()
            ->whereDate('paid_at', '>=', $from->toDateString())
            ->whereDate('paid_at', '<=', $to->toDateString())
            ->get(['paid_at', 'amount', 'payment_method'])
            ->groupBy(fn (PurchasePayment $payment) => $payment->paid_at->format('Y-m-d'));

        $summary = [
            'cash_in' => 0,
            'non_cash_in' => 0,
            'credit_sales' => $creditSales,
            'debt_paid' => (int) $debtPayments->sum('total'),
            'cash_refund' => 0,
            'non_cash_refund' => 0,
            'expenses' => (int) $expenses->sum('amount'),
            'cash_expenses' => (int) $expenses->where('payment_method', 'cash')->sum('amount'),
            'non_cash_expenses' => (int) $expenses->where('payment_method', '!=', 'cash')->sum('amount'),
            'supplier_paid' => 0,
            'cash_supplier_paid' => 0,
            'net' => 0,
            'net_after_expenses' => 0,
            'sales_count' => 0,
        ];

        $byMethod = [];
        $daily = [];
        $cursor = $from->copy();

        while ($cursor->lte($to)) {
            $key = $cursor->format('Y-m-d');
            $dayPayments = $dailyPayments->get($key, collect());
            $dayReturns = $dailyReturns->get($key, collect());
            $dayChange = (int) ($changes[$key] ?? 0);

            $cashIn = max(0, (int) $dayPayments->where('method', 'cash')->sum('total') - $dayChange);
            $nonCashIn = (int) $dayPayments->where('method', '!=', 'cash')->sum('total');
            $cashRefund = (int) $dayReturns->where('method', 'cash')->sum('total');
            $nonCashRefund = (int) $dayReturns->where('method', '!=', 'cash')->sum('total');
            $dayExpenseRows = $dailyExpenses->get($key, collect());
            $dayExpenses = (int) $dayExpenseRows->sum('amount');
            $dayCashExpenses = (int) $dayExpenseRows->where('payment_method', 'cash')->sum('amount');
            $daySupplierRows = $dailySupplier->get($key, collect());
            $supplierPaid = (int) $daySupplierRows->sum('amount');
            $cashSupplierPaid = (int) $daySupplierRows->where('payment_method', 'cash')->sum('amount');
            $net = ($cashIn - $cashRefund) + ($nonCashIn - $nonCashRefund);

            $summary['cash_in'] += $cashIn;
            $summary['non_cash_in'] += $nonCashIn;
            $summary['cash_refund'] += $cashRefund;
            $summary['non_cash_refund'] += $nonCashRefund;
            $summary['supplier_paid'] += $supplierPaid;
            $summary['cash_supplier_paid'] += $cashSupplierPaid;
            $summary['net'] += $net;
            $summary['net_after_expenses'] += $net - $dayExpenses - $supplierPaid;

            foreach ($dayPayments as $payment) {
                $byMethod[$payment->method] = ($byMethod[$payment->method] ?? 0) + (int) $payment->total;
            }

            $daily[] = [
                'date' => $cursor->copy(),
                'cash_in' => $cashIn,
                'non_cash_in' => $nonCashIn,
                'cash_refund' => $cashRefund,
                'non_cash_refund' => $nonCashRefund,
                'expenses' => $dayExpenses,
                'cash_expenses' => $dayCashExpenses,
                'non_cash_expenses' => $dayExpenses - $dayCashExpenses,
                'supplier_paid' => $supplierPaid,
                'net' => $net,
                'net_after_expenses' => $net - $dayExpenses - $supplierPaid,
            ];

            $cursor->addDay();
        }

        $summary['sales_count'] = Transaction::query()->completed()->whereBetween('created_at', [$start, $end])->count();

        $methodRows = collect($byMethod)
            ->map(fn ($total, $method) => (object) ['method' => $method, 'total' => (int) $total])
            ->sortByDesc('total')
            ->values();

        return [
            'summary' => $summary,
            'daily' => $daily,
            'byMethod' => $methodRows,
            'byCategory' => $expenses
                ->groupBy('category')
                ->map(fn ($rows, $category) => (object) ['category' => $category, 'total' => (int) $rows->sum('amount')])
                ->sortByDesc('total')
                ->values(),
        ];
    }
}
