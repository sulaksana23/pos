<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\TransactionReturn;
use App\Models\TransactionReturnItem;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Display the POS dashboard with real data.
     */
    public function __invoke(): View
    {
        $today = today();
        $yesterday = $today->copy()->subDay();

        $salesToday = (int) Transaction::completed()->whereDate('created_at', $today)->sum('total')
            - (int) TransactionReturn::whereDate('created_at', $today)->sum('refund_total');
        $salesYesterday = (int) Transaction::completed()->whereDate('created_at', $yesterday)->sum('total')
            - (int) TransactionReturn::whereDate('created_at', $yesterday)->sum('refund_total');

        $trxToday = Transaction::completed()->whereDate('created_at', $today)->count();
        $returnedItemsToday = (int) TransactionReturnItem::query()
            ->whereHas('transactionReturn', fn ($q) => $q->whereDate('created_at', $today))
            ->sum('qty');
        $itemsSoldToday = max(0, (int) TransactionItem::whereHas(
            'transaction',
            fn ($q) => $q->completed()->whereDate('created_at', $today)
        )->sum('qty') - $returnedItemsToday);

        $lowStock = Product::where('is_active', true)
            ->whereColumn('stock', '<=', 'stock_alert')
            ->count();

        // Tren: bandingkan dengan kemarin.
        if ($salesYesterday > 0) {
            $salesTrend = round(($salesToday - $salesYesterday) / $salesYesterday * 100);
            $salesTrendLabel = ($salesTrend >= 0 ? '+' : '').$salesTrend.'% dari kemarin';
        } else {
            $salesTrendLabel = $salesToday > 0 ? 'mulai dari nol' : 'belum ada penjualan';
        }

        $stats = [
            [
                'label' => 'Penjualan hari ini',
                'value' => 'Rp '.number_format($salesToday, 0, ',', '.'),
                'change' => $salesTrendLabel,
                'up' => $salesToday >= $salesYesterday,
                'icon' => 'wallet',
            ],
            [
                'label' => 'Transaksi hari ini',
                'value' => number_format($trxToday, 0, ',', '.'),
                'change' => $trxToday > 0 ? "$trxToday struk tercetak" : 'belum ada transaksi',
                'up' => $trxToday > 0,
                'icon' => 'receipt',
            ],
            [
                'label' => 'Produk terjual',
                'value' => number_format($itemsSoldToday, 0, ',', '.'),
                'change' => $itemsSoldToday > 0 ? 'item terjual hari ini' : 'belum ada penjualan',
                'up' => $itemsSoldToday > 0,
                'icon' => 'box',
            ],
            [
                'label' => 'Stok menipis',
                'value' => "$lowStock produk",
                'change' => $lowStock > 0 ? 'perlu restock' : 'semua aman',
                'up' => $lowStock === 0,
                'icon' => 'alert',
            ],
        ];

        // Grafik: total penjualan 7 hari terakhir (hari tanpa penjualan = 0).
        $weeklyTotals = Transaction::completed()->whereBetween('created_at', [$today->copy()->subDays(6)->startOfDay(), $today->copy()->endOfDay()])
            ->selectRaw('DATE(created_at) as date, SUM(total) as total')
            ->groupBy('date')
            ->pluck('total', 'date');

        $weeklyReturns = TransactionReturn::whereBetween('created_at', [$today->copy()->subDays(6)->startOfDay(), $today->copy()->endOfDay()])
            ->selectRaw('DATE(created_at) as date, SUM(refund_total) as total')
            ->groupBy('date')
            ->pluck('total', 'date');

        $weekly = collect(range(6, 0))->map(function ($ago) use ($today, $weeklyTotals, $weeklyReturns) {
            $day = $today->copy()->subDays($ago);
            $key = $day->format('Y-m-d');

            return [
                'day' => $day->translatedFormat('D'),
                'total' => max(0, (int) ($weeklyTotals[$key] ?? 0) - (int) ($weeklyReturns[$key] ?? 0)),
                'is_today' => $ago === 0,
            ];
        });

        // Produk terlaris 7 hari terakhir.
        $topProducts = TransactionItem::whereHas(
                'transaction',
                fn ($q) => $q->completed()->where('created_at', '>=', $today->copy()->subDays(6)->startOfDay())
            )
            ->selectRaw('product_name, SUM(qty) as qty_sum, SUM(subtotal - discount) as revenue')
            ->groupBy('product_name')
            ->orderByDesc('qty_sum')
            ->limit(4)
            ->get();

        // Transaksi terakhir.
        $latestTransactions = Transaction::withCount('items')
            ->latest()
            ->limit(5)
            ->get();

        $lowStockProducts = Product::where('is_active', true)
            ->whereColumn('stock', '<=', 'stock_alert')
            ->orderBy('stock')
            ->limit(5)
            ->get();

        return view('dashboard', [
            'stats' => $stats,
            'weekly' => $weekly,
            'weeklyTotal' => $weekly->sum('total'),
            'topProducts' => $topProducts,
            'latestTransactions' => $latestTransactions,
            'lowStockProducts' => $lowStockProducts,
        ]);
    }
}
