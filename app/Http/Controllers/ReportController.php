<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\TransactionPayment;
use App\Models\TransactionReturn;
use App\Models\TransactionReturnItem;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    /**
     * Laporan penjualan dan laba kotor untuk admin.
     */
    public function index(Request $request): View
    {
        [$from, $to] = $this->filters($request);
        $report = $this->buildReport($from, $to);

        return view('reports.index', array_merge($report, [
            'from' => $from,
            'to' => $to,
        ]));
    }

    /**
     * Ekspor rincian item terjual ke CSV.
     */
    public function export(Request $request): StreamedResponse
    {
        [$from, $to] = $this->filters($request);

        $rows = TransactionItem::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
            ->join('users', 'users.id', '=', 'transactions.user_id')
            ->where('transactions.status', Transaction::STATUS_COMPLETED)
            ->whereBetween('transactions.created_at', [
                $from->copy()->startOfDay(),
                $to->copy()->endOfDay(),
            ])
            ->orderBy('transactions.created_at')
            ->orderBy('transaction_items.id')
            ->get([
                'transaction_items.id',
                'transactions.receipt_no',
                'transactions.created_at',
                'transactions.payment_method',
                'users.name as cashier',
                'transaction_items.product_name',
                'transaction_items.product_category',
                'transaction_items.price',
                'transaction_items.cost',
                'transaction_items.qty',
                'transaction_items.subtotal',
                'transaction_items.discount',
            ]);

        // Jumlah retur per barang agar ekspor menampilkan sisa bersih.
        $returned = TransactionReturnItem::query()
            ->join('transaction_returns', 'transaction_returns.id', '=', 'transaction_return_items.transaction_return_id')
            ->whereBetween('transaction_returns.created_at', [
                $from->copy()->startOfDay(),
                $to->copy()->endOfDay(),
            ])
            ->groupBy('transaction_return_items.transaction_item_id')
            ->selectRaw('transaction_return_items.transaction_item_id, SUM(transaction_return_items.qty) as qty_sum, SUM(transaction_return_items.subtotal) as subtotal_sum, SUM(transaction_return_items.discount_share) as discount_sum')
            ->get()
            ->keyBy('transaction_item_id');

        $filename = 'laporan-penjualan-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($rows, $returned) {
            $out = fopen('php://output', 'w');

            // BOM agar Excel membaca UTF-8 dengan benar.
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'No. Struk', 'Tanggal', 'Kasir', 'Metode', 'Produk', 'Kategori',
                'Harga', 'Modal', 'Qty', 'Diskon Item', 'Subtotal', 'Laba',
            ]);

            foreach ($rows as $row) {
                $returnRow = $returned->get($row->id);
                $qtyNet = $row->qty - (int) ($returnRow->qty_sum ?? 0);

                // Barang yang diretur penuh tidak perlu muncul di ekspor.
                if ($qtyNet <= 0) {
                    continue;
                }

                $subtotalNet = $row->subtotal - (int) ($returnRow->subtotal_sum ?? 0);
                $discountNet = $row->discount - (int) ($returnRow->discount_sum ?? 0);

                fputcsv($out, [
                    $row->receipt_no,
                    Carbon::parse($row->created_at)->format('Y-m-d H:i'),
                    $row->cashier,
                    Transaction::PAYMENT_METHODS[$row->payment_method] ?? ucfirst((string) $row->payment_method),
                    $row->product_name,
                    $row->product_category ?? '',
                    $row->price,
                    $row->cost,
                    $qtyNet,
                    $discountNet,
                    $subtotalNet,
                    $subtotalNet - $discountNet - ($row->cost * $qtyNet),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Laporan arus kas: penerimaan tunai/non-tunai, refund, dan arus kas bersih.
     */
    public function cashFlow(Request $request): View
    {
        [$from, $to] = $this->filters($request);
        $report = $this->buildCashFlow($from, $to);

        return view('reports.cash-flow', array_merge($report, [
            'from' => $from,
            'to' => $to,
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCashFlow(Carbon $from, Carbon $to): array
    {
        $start = $from->copy()->startOfDay();
        $end = $to->copy()->endOfDay();

        $payments = TransactionPayment::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_payments.transaction_id')
            ->where('transactions.status', Transaction::STATUS_COMPLETED)
            ->whereBetween('transactions.created_at', [$start, $end])
            ->selectRaw('DATE(transactions.created_at) as date, transaction_payments.method as method, SUM(transaction_payments.amount) as total')
            ->groupBy('date', 'transaction_payments.method')
            ->get();

        $changes = Transaction::query()
            ->completed()
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('DATE(created_at) as date, SUM(change) as total')
            ->groupBy('date')
            ->pluck('total', 'date');

        // Retur dari transaksi tunai/gabungan mengurangi kas tunai; lainnya mengurangi metode asalnya.
        $returns = TransactionReturn::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_returns.transaction_id')
            ->whereBetween('transaction_returns.created_at', [$start, $end])
            ->selectRaw("DATE(transaction_returns.created_at) as date, CASE WHEN transactions.payment_method IN ('cash', 'mixed') THEN 'cash' ELSE transactions.payment_method END as method, SUM(transaction_returns.refund_total) as total")
            ->groupBy('date', 'method')
            ->get();

        $dailyPayments = $payments->groupBy('date');
        $dailyReturns = $returns->groupBy('date');

        $expenses = Expense::query()
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->get(['date', 'category', 'amount', 'payment_method']);

        $dailyExpenses = $expenses->groupBy(fn (Expense $expense) => $expense->date->format('Y-m-d'));

        $summary = [
            'cash_in' => 0,
            'non_cash_in' => 0,
            'cash_refund' => 0,
            'non_cash_refund' => 0,
            'expenses' => (int) $expenses->sum('amount'),
            'cash_expenses' => (int) $expenses->where('payment_method', 'cash')->sum('amount'),
            'non_cash_expenses' => (int) $expenses->where('payment_method', '!=', 'cash')->sum('amount'),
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
            $net = ($cashIn - $cashRefund) + ($nonCashIn - $nonCashRefund);

            $summary['cash_in'] += $cashIn;
            $summary['non_cash_in'] += $nonCashIn;
            $summary['cash_refund'] += $cashRefund;
            $summary['non_cash_refund'] += $nonCashRefund;
            $summary['net'] += $net;
            $summary['net_after_expenses'] += $net - $dayExpenses;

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
                'net' => $net,
                'net_after_expenses' => $net - $dayExpenses,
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

    /**
     * Ambil rentang tanggal dari query, default bulan berjalan.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $from = ! empty($validated['from'])
            ? Carbon::parse($validated['from'])->startOfDay()
            : now()->startOfMonth();

        $to = ! empty($validated['to'])
            ? Carbon::parse($validated['to'])->startOfDay()
            : now()->startOfDay();

        if ($from->gt($to)) {
            [$from, $to] = [$to->copy(), $from->copy()];
        }

        // Batasi rentang maksimal 1 tahun agar laporan tetap cepat.
        if ($from->lt($to->copy()->subDays(365))) {
            $from = $to->copy()->subDays(365);
        }

        return [$from, $to];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildReport(Carbon $from, Carbon $to): array
    {
        $start = $from->copy()->startOfDay();
        $end = $to->copy()->endOfDay();

        $transactions = Transaction::query()->completed()->whereBetween('created_at', [$start, $end]);

        $returnsQuery = TransactionReturn::query()->whereBetween('created_at', [$start, $end]);
        $returnStats = (clone $returnsQuery)
            ->selectRaw('COALESCE(SUM(gross_amount), 0) as gross, COALESCE(SUM(discount_share), 0) as discount, COALESCE(SUM(tax_share), 0) as tax, COALESCE(SUM(refund_total), 0) as refund, COALESCE(SUM(cost_total), 0) as cost')
            ->first();

        $returnedQty = (int) TransactionReturnItem::query()
            ->whereHas('transactionReturn', fn ($query) => $query->whereBetween('created_at', [$start, $end]))
            ->sum('qty');

        $revenue = (int) (clone $transactions)->sum('total') - (int) ($returnStats->refund ?? 0);
        $gross = (int) (clone $transactions)->sum('subtotal') - (int) ($returnStats->gross ?? 0);
        $discount = (int) (clone $transactions)->sum('discount') - (int) ($returnStats->discount ?? 0);
        $tax = (int) (clone $transactions)->sum('tax') - (int) ($returnStats->tax ?? 0);
        $count = (clone $transactions)->count();

        $itemsQuery = TransactionItem::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
            ->where('transactions.status', Transaction::STATUS_COMPLETED)
            ->whereBetween('transactions.created_at', [$start, $end]);

        $itemsSold = (int) (clone $itemsQuery)->sum('transaction_items.qty') - $returnedQty;
        $cost = (int) (clone $itemsQuery)
            ->selectRaw('COALESCE(SUM(transaction_items.cost * transaction_items.qty), 0) as total_cost')
            ->value('total_cost') - (int) ($returnStats->cost ?? 0);
        $netSales = $gross - $discount;
        $profit = $netSales - $cost;

        $expensesQuery = Expense::query()
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString());
        $expensesTotal = (int) (clone $expensesQuery)->sum('amount');

        $summary = [
            'revenue' => $revenue,
            'gross' => $gross,
            'discount' => $discount,
            'tax' => $tax,
            'returns' => (int) ($returnStats->refund ?? 0),
            'returns_count' => (clone $returnsQuery)->count(),
            'count' => $count,
            'items_sold' => $itemsSold,
            'cost' => $cost,
            'profit' => $profit,
            'expenses' => $expensesTotal,
            'net_profit' => $profit - $expensesTotal,
            'average' => $count > 0 ? (int) round($revenue / $count) : 0,
            'margin' => $netSales > 0 ? round($profit / $netSales * 100, 1) : 0.0,
        ];

        $dailyRows = Transaction::query()
            ->completed()
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('DATE(created_at) as date, SUM(total) as total, COUNT(*) as count')
            ->groupBy('date')
            ->get()
            ->keyBy('date');

        $dailyExpenses = Expense::query()
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->selectRaw('DATE(date) as day, SUM(amount) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $dailyReturns = TransactionReturn::query()
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('DATE(created_at) as date, SUM(refund_total) as total')
            ->groupBy('date')
            ->pluck('total', 'date');

        $daily = [];
        $cursor = $from->copy();

        while ($cursor->lte($to)) {
            $key = $cursor->format('Y-m-d');
            $row = $dailyRows->get($key);

            $daily[] = [
                'date' => $cursor->copy(),
                'total' => (int) ($row->total ?? 0) - (int) ($dailyReturns[$key] ?? 0),
                'expenses' => (int) ($dailyExpenses[$key] ?? 0),
                'count' => (int) ($row->count ?? 0),
            ];

            $cursor->addDay();
        }

        $dailyTotal = array_sum(array_column($daily, 'total'));
        $chartDays = array_slice($daily, -31);

        $returnedByProduct = TransactionReturnItem::query()
            ->whereHas('transactionReturn', fn ($query) => $query->whereBetween('created_at', [$start, $end]))
            ->selectRaw('product_name, SUM(qty) as qty_sum, SUM(subtotal) as subtotal_sum, SUM(discount_share) as discount_sum, SUM(cost * qty) as cost_sum')
            ->groupBy('product_name')
            ->get()
            ->keyBy('product_name');

        $topProducts = (clone $itemsQuery)
            ->selectRaw('transaction_items.product_name as product_name, SUM(transaction_items.qty) as qty_sum, SUM(transaction_items.subtotal - transaction_items.discount) as revenue, SUM(transaction_items.subtotal - transaction_items.discount - transaction_items.cost * transaction_items.qty) as profit')
            ->groupBy('transaction_items.product_name')
            ->orderByDesc('qty_sum')
            ->get()
            ->map(function ($row) use ($returnedByProduct) {
                $returned = $returnedByProduct->get($row->product_name);
                $returnedRevenue = (int) ($returned->subtotal_sum ?? 0) - (int) ($returned->discount_sum ?? 0);
                $returnedCost = (int) ($returned->cost_sum ?? 0);

                $row->qty_sum = (int) $row->qty_sum - (int) ($returned->qty_sum ?? 0);
                $row->revenue = (int) $row->revenue - $returnedRevenue;
                $row->profit = (int) $row->profit - ($returnedRevenue - $returnedCost);

                return $row;
            })
            ->filter(fn ($row) => $row->qty_sum > 0)
            ->sortByDesc('qty_sum')
            ->take(8)
            ->values();

        $categoryExpression = "COALESCE(NULLIF(transaction_items.product_category, ''), NULLIF(products.category, ''), 'Tanpa kategori')";

        $categoryRows = (clone $itemsQuery)
            ->leftJoin('products', 'products.id', '=', 'transaction_items.product_id')
            ->selectRaw($categoryExpression.' as category, SUM(transaction_items.qty) as qty_sum, SUM(transaction_items.subtotal - transaction_items.discount) as revenue, SUM(transaction_items.subtotal - transaction_items.discount - transaction_items.cost * transaction_items.qty) as profit')
            ->groupByRaw($categoryExpression)
            ->get();

        $returnedByCategory = TransactionReturnItem::query()
            ->join('transaction_returns', 'transaction_returns.id', '=', 'transaction_return_items.transaction_return_id')
            ->leftJoin('transaction_items', 'transaction_items.id', '=', 'transaction_return_items.transaction_item_id')
            ->leftJoin('products', 'products.id', '=', 'transaction_items.product_id')
            ->whereBetween('transaction_returns.created_at', [$start, $end])
            ->selectRaw($categoryExpression.' as category, SUM(transaction_return_items.qty) as qty_sum, SUM(transaction_return_items.subtotal) as subtotal_sum, SUM(transaction_return_items.discount_share) as discount_sum, SUM(transaction_return_items.cost * transaction_return_items.qty) as cost_sum')
            ->groupByRaw($categoryExpression)
            ->get()
            ->keyBy('category');

        $byCategory = $categoryRows
            ->map(function ($row) use ($returnedByCategory) {
                $returned = $returnedByCategory->get($row->category);
                $returnedRevenue = (int) ($returned->subtotal_sum ?? 0) - (int) ($returned->discount_sum ?? 0);
                $returnedCost = (int) ($returned->cost_sum ?? 0);

                $row->qty_sum = (int) $row->qty_sum - (int) ($returned->qty_sum ?? 0);
                $row->revenue = (int) $row->revenue - $returnedRevenue;
                $row->profit = (int) $row->profit - ($returnedRevenue - $returnedCost);

                return $row;
            })
            ->filter(fn ($row) => $row->qty_sum > 0)
            ->sortByDesc('revenue')
            ->values();

        $categoryRevenueTotal = max(1, (int) $byCategory->sum('revenue'));
        $byCategory = $byCategory->map(function ($row) use ($categoryRevenueTotal) {
            $row->share = round($row->revenue / $categoryRevenueTotal * 100, 1);

            return $row;
        });

        $byCashier = Transaction::query()
            ->join('users', 'users.id', '=', 'transactions.user_id')
            ->where('transactions.status', Transaction::STATUS_COMPLETED)
            ->whereBetween('transactions.created_at', [$start, $end])
            ->selectRaw('users.name as cashier, COUNT(transactions.id) as trx_count, SUM(transactions.total) as total')
            ->groupBy('users.name')
            ->orderByDesc('total')
            ->get();

        $byPaymentMethod = TransactionPayment::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_payments.transaction_id')
            ->where('transactions.status', Transaction::STATUS_COMPLETED)
            ->whereBetween('transactions.created_at', [$start, $end])
            ->selectRaw('transaction_payments.method as payment_method, COUNT(DISTINCT transaction_payments.transaction_id) as trx_count, SUM(transaction_payments.amount) as total')
            ->groupBy('transaction_payments.method')
            ->orderByDesc('total')
            ->get();

        // Kembalian hanya keluar dari uang tunai, jadi kurangi total tunai dengan kembalian.
        $cashChange = (int) Transaction::query()
            ->completed()
            ->whereBetween('created_at', [$start, $end])
            ->sum('change');

        $returnsByMethod = TransactionReturn::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_returns.transaction_id')
            ->whereBetween('transaction_returns.created_at', [$start, $end])
            ->selectRaw('transactions.payment_method as method, SUM(transaction_returns.refund_total) as refund')
            ->groupBy('transactions.payment_method')
            ->pluck('refund', 'method');

        // Retur dari transaksi gabungan dianggap mengurangi kas tunai.
        if (isset($returnsByMethod['mixed'])) {
            $returnsByMethod['cash'] = (int) ($returnsByMethod['cash'] ?? 0) + (int) $returnsByMethod['mixed'];
        }

        $byPaymentMethod = $byPaymentMethod->map(function ($row) use ($returnsByMethod, $cashChange) {
            $deduction = (int) ($returnsByMethod[$row->payment_method] ?? 0);

            if ($row->payment_method === 'cash') {
                $deduction += $cashChange;
            }

            $row->total = (int) $row->total - $deduction;

            return $row;
        })->values();

        $byOrderType = Transaction::query()
            ->completed()
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('order_type, COUNT(*) as trx_count, SUM(total) as total')
            ->groupBy('order_type')
            ->orderByDesc('total')
            ->get();

        return [
            'summary' => $summary,
            'daily' => $daily,
            'chartDays' => $chartDays,
            'dailyTotal' => $dailyTotal,
            'topProducts' => $topProducts,
            'byCategory' => $byCategory,
            'byOrderType' => $byOrderType,
            'byCashier' => $byCashier,
            'byPaymentMethod' => $byPaymentMethod,
            'expensesByCategory' => (clone $expensesQuery)
                ->selectRaw('category, SUM(amount) as total')
                ->groupBy('category')
                ->orderByDesc('total')
                ->get(),
        ];
    }
}
