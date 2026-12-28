<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Expense;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\TransactionPayment;
use App\Models\TransactionReturn;
use App\Models\TransactionReturnItem;
use App\Support\StoreClock;
use Illuminate\Support\Carbon;

class SalesReportService
{
    /**
     * Header kolom ekspor CSV rincian item terjual.
     *
     * @var list<string>
     */
    public const EXPORT_HEADERS = [
        'No. Struk', 'Tanggal', 'Kasir', 'Metode', 'Produk', 'Kategori',
        'Harga', 'Modal', 'Qty', 'Diskon Item', 'Subtotal', 'Laba',
    ];

    /**
     * Baris ekspor rincian item terjual, sudah dikurangi retur (barang diretur penuh dilewati).
     *
     * @return list<list<string|int|null>>
     */
    public function exportRows(Carbon $from, Carbon $to): array
    {
        $rows = TransactionItem::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
            ->join('users', 'users.id', '=', 'transactions.user_id')
            ->where('transactions.branch_id', Branch::currentId())
            ->where('transactions.status', Transaction::STATUS_COMPLETED)
            ->whereBetween('transactions.created_at', StoreClock::range($from, $to))
            ->orderBy('transactions.created_at')
            ->orderBy('transaction_items.id')
            ->toBase()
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
            ->where('transaction_returns.branch_id', Branch::currentId())
            ->whereBetween('transaction_returns.created_at', StoreClock::range($from, $to))
            ->groupBy('transaction_return_items.transaction_item_id')
            ->selectRaw('transaction_return_items.transaction_item_id, SUM(transaction_return_items.qty) as qty_sum, SUM(transaction_return_items.subtotal) as subtotal_sum, SUM(transaction_return_items.discount_share) as discount_sum')
            ->get()
            ->keyBy('transaction_item_id');

        $lines = [];

        foreach ($rows as $row) {
            $returnRow = $returned->get($row->id);
            $qtyNet = $row->qty - (int) ($returnRow->qty_sum ?? 0);

            // Barang yang diretur penuh tidak perlu muncul di ekspor.
            if ($qtyNet <= 0) {
                continue;
            }

            $subtotalNet = $row->subtotal - (int) ($returnRow->subtotal_sum ?? 0);
            $discountNet = $row->discount - (int) ($returnRow->discount_sum ?? 0);

            $lines[] = [
                $row->receipt_no,
                StoreClock::format(Carbon::parse($row->created_at), 'Y-m-d H:i'),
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
            ];
        }

        return $lines;
    }

    /**
     * Ringkasan penjualan, laba kotor, dan rinciannya untuk rentang tanggal.
     *
     * @return array<string, mixed>
     */
    public function build(Carbon $from, Carbon $to): array
    {
        [$start, $end] = StoreClock::range($from, $to);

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
            ->where('transactions.branch_id', Branch::currentId())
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
            ->selectRaw(StoreClock::dateSql('created_at').' as date, SUM(total) as total, COUNT(*) as count')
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
            ->selectRaw(StoreClock::dateSql('created_at').' as date, SUM(refund_total) as total')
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
            ->toBase()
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
            ->toBase()
            ->get();

        $returnedByCategory = TransactionReturnItem::query()
            ->join('transaction_returns', 'transaction_returns.id', '=', 'transaction_return_items.transaction_return_id')
            ->where('transaction_returns.branch_id', Branch::currentId())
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

        $periodDays = (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1;
        $byCashier = Transaction::query()
            ->join('users', 'users.id', '=', 'transactions.user_id')
            ->where('transactions.branch_id', Branch::currentId())
            ->where('transactions.status', Transaction::STATUS_COMPLETED)
            ->whereBetween('transactions.created_at', [$start, $end])
            ->selectRaw('users.name as cashier, users.commission_bps, users.monthly_target, COUNT(transactions.id) as trx_count, SUM(transactions.total) as total')
            ->groupBy('users.id', 'users.name', 'users.commission_bps', 'users.monthly_target')
            ->orderByDesc('total')
            ->toBase()
            ->get()
            ->map(function ($row) use ($periodDays) {
                // Target sebulan disesuaikan dengan jumlah hari laporan.
                $row->target = intdiv((int) $row->monthly_target * $periodDays, 30);
                $row->commission = intdiv((int) $row->total * (int) $row->commission_bps, 10_000);
                $row->progress = $row->target > 0 ? round((int) $row->total / $row->target * 100, 1) : null;

                return $row;
            });

        $byPaymentMethod = TransactionPayment::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_payments.transaction_id')
            ->where('transactions.branch_id', Branch::currentId())
            ->where('transactions.status', Transaction::STATUS_COMPLETED)
            ->whereBetween('transactions.created_at', [$start, $end])
            ->selectRaw('transaction_payments.method as payment_method, COUNT(DISTINCT transaction_payments.transaction_id) as trx_count, SUM(transaction_payments.amount) as total')
            ->groupBy('transaction_payments.method')
            ->orderByDesc('total')
            ->toBase()
            ->get();

        // Kembalian hanya keluar dari uang tunai, jadi kurangi total tunai dengan kembalian.
        $cashChange = (int) Transaction::query()
            ->completed()
            ->whereBetween('created_at', [$start, $end])
            ->sum('change');

        $returnRows = TransactionReturn::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_returns.transaction_id')
            ->whereBetween('transaction_returns.created_at', [$start, $end])
            ->selectRaw('transactions.payment_method as method, SUM(transaction_returns.refund_total) as refund, SUM(transaction_returns.debt_reduction) as debt')
            ->groupBy('transactions.payment_method')
            ->toBase()
            ->get();

        // Retur dari transaksi gabungan dan kasbon memotong kasbon dulu, sisanya mengurangi kas tunai.
        $returnsByMethod = ['cash' => 0, Transaction::PAYMENT_CREDIT => 0];

        foreach ($returnRows as $row) {
            $method = in_array($row->method, Transaction::CASH_REFUND_METHODS, true) ? 'cash' : $row->method;
            $returnsByMethod[$method] = ($returnsByMethod[$method] ?? 0) + (int) $row->refund - (int) $row->debt;
            $returnsByMethod[Transaction::PAYMENT_CREDIT] += (int) $row->debt;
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

    /**
     * Semua cabang aktif berdampingan, masing-masing dengan jam tokonya. Kosong bila hanya satu cabang.
     *
     * @return array<int, array{id: int, name: string, count: int, revenue: int, expenses: int}>
     */
    public function byBranch(Carbon $from, Carbon $to): array
    {
        if (! Branch::hasSeveral()) {
            return [];
        }

        $opened = Branch::currentId();
        $rows = [];

        foreach (Branch::query()->active()->orderBy('id')->get() as $branch) {
            Branch::enter($branch->id);

            $range = StoreClock::range($from, $to);
            $sales = Transaction::query()->completed()->whereBetween('created_at', $range);

            $rows[] = [
                'id' => $branch->id,
                'name' => $branch->name,
                'count' => (clone $sales)->count(),
                'revenue' => (int) $sales->sum('total') - (int) TransactionReturn::query()->whereBetween('created_at', $range)->sum('refund_total'),
                'expenses' => (int) Expense::query()
                    ->whereDate('date', '>=', $from->toDateString())
                    ->whereDate('date', '<=', $to->toDateString())
                    ->sum('amount'),
            ];
        }

        Branch::enter($opened);

        return $rows;
    }
}
