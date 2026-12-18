<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Models\TransactionItem;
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
                'transactions.receipt_no',
                'transactions.created_at',
                'transactions.payment_method',
                'users.name as cashier',
                'transaction_items.product_name',
                'transaction_items.price',
                'transaction_items.cost',
                'transaction_items.qty',
                'transaction_items.subtotal',
            ]);

        $filename = 'laporan-penjualan-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');

            // BOM agar Excel membaca UTF-8 dengan benar.
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'No. Struk', 'Tanggal', 'Kasir', 'Metode', 'Produk',
                'Harga', 'Modal', 'Qty', 'Subtotal', 'Laba',
            ]);

            foreach ($rows as $row) {
                fputcsv($out, [
                    $row->receipt_no,
                    Carbon::parse($row->created_at)->format('Y-m-d H:i'),
                    $row->cashier,
                    Transaction::PAYMENT_METHODS[$row->payment_method] ?? ucfirst((string) $row->payment_method),
                    $row->product_name,
                    $row->price,
                    $row->cost,
                    $row->qty,
                    $row->subtotal,
                    $row->subtotal - ($row->cost * $row->qty),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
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

        $revenue = (int) (clone $transactions)->sum('total');
        $gross = (int) (clone $transactions)->sum('subtotal');
        $discount = (int) (clone $transactions)->sum('discount');
        $tax = (int) (clone $transactions)->sum('tax');
        $count = (clone $transactions)->count();

        $itemsQuery = TransactionItem::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
            ->where('transactions.status', Transaction::STATUS_COMPLETED)
            ->whereBetween('transactions.created_at', [$start, $end]);

        $itemsSold = (int) (clone $itemsQuery)->sum('transaction_items.qty');
        $cost = (int) (clone $itemsQuery)
            ->selectRaw('COALESCE(SUM(transaction_items.cost * transaction_items.qty), 0) as total_cost')
            ->value('total_cost');
        $netSales = $gross - $discount;
        $profit = $netSales - $cost;

        $summary = [
            'revenue' => $revenue,
            'gross' => $gross,
            'discount' => $discount,
            'tax' => $tax,
            'count' => $count,
            'items_sold' => $itemsSold,
            'cost' => $cost,
            'profit' => $profit,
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

        $daily = [];
        $cursor = $from->copy();

        while ($cursor->lte($to)) {
            $key = $cursor->format('Y-m-d');
            $row = $dailyRows->get($key);

            $daily[] = [
                'date' => $cursor->copy(),
                'total' => (int) ($row->total ?? 0),
                'count' => (int) ($row->count ?? 0),
            ];

            $cursor->addDay();
        }

        $dailyTotal = array_sum(array_column($daily, 'total'));
        $chartDays = array_slice($daily, -31);

        $topProducts = (clone $itemsQuery)
            ->selectRaw('transaction_items.product_name as product_name, SUM(transaction_items.qty) as qty_sum, SUM(transaction_items.subtotal) as revenue, SUM(transaction_items.subtotal - transaction_items.cost * transaction_items.qty) as profit')
            ->groupBy('transaction_items.product_name')
            ->orderByDesc('qty_sum')
            ->limit(8)
            ->get();

        $byCashier = Transaction::query()
            ->join('users', 'users.id', '=', 'transactions.user_id')
            ->where('transactions.status', Transaction::STATUS_COMPLETED)
            ->whereBetween('transactions.created_at', [$start, $end])
            ->selectRaw('users.name as cashier, COUNT(transactions.id) as trx_count, SUM(transactions.total) as total')
            ->groupBy('users.name')
            ->orderByDesc('total')
            ->get();

        $byPaymentMethod = Transaction::query()
            ->completed()
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('payment_method, COUNT(*) as trx_count, SUM(total) as total')
            ->groupBy('payment_method')
            ->orderByDesc('total')
            ->get();

        return [
            'summary' => $summary,
            'daily' => $daily,
            'chartDays' => $chartDays,
            'dailyTotal' => $dailyTotal,
            'topProducts' => $topProducts,
            'byCashier' => $byCashier,
            'byPaymentMethod' => $byPaymentMethod,
        ];
    }
}
