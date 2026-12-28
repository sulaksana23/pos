<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Concerns\BranchScope;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StockTransfer;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\TransactionReturn;
use App\Models\TransactionReturnItem;
use App\Models\User;
use App\Services\ExpiryService;
use App\Services\StockService;
use App\Support\Money;
use App\Support\StoreClock;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    private const PERIODS = [7, 14, 30];

    /**
     * Display the POS dashboard with real data.
     */
    public function __invoke(Request $request, ExpiryService $expiry, StockService $stock): View
    {
        $days = in_array($request->integer('days'), self::PERIODS, true) ? $request->integer('days') : self::PERIODS[0];
        $batches = $request->user()->isAdmin() ? $expiry->remaining() : collect();
        $today = StoreClock::today();
        $yesterday = $today->copy()->subDay();

        $salesToday = (int) Transaction::completed()->whereBetween('created_at', StoreClock::range($today))->sum('total')
            - (int) TransactionReturn::whereBetween('created_at', StoreClock::range($today))->sum('refund_total');
        $salesYesterday = (int) Transaction::completed()->whereBetween('created_at', StoreClock::range($yesterday))->sum('total')
            - (int) TransactionReturn::whereBetween('created_at', StoreClock::range($yesterday))->sum('refund_total');

        $trxToday = Transaction::completed()->whereBetween('created_at', StoreClock::range($today))->count();
        $returnedItemsToday = (int) TransactionReturnItem::query()
            ->whereHas('transactionReturn', fn ($q) => $q->whereBetween('created_at', StoreClock::range($today)))
            ->sum('qty');
        $itemsSoldToday = max(0, (int) TransactionItem::whereHas(
            'transaction',
            fn ($q) => $q->completed()->whereBetween('created_at', StoreClock::range($today))
        )->sum('qty') - $returnedItemsToday);

        $lowStockProducts = $stock->low();
        $lowStock = $lowStockProducts->count();

        // Tren: bandingkan dengan kemarin.
        if ($salesYesterday > 0) {
            $salesTrend = round(($salesToday - $salesYesterday) / $salesYesterday * 100);
            $salesTrendLabel = ($salesTrend >= 0 ? '+' : '').$salesTrend.'% dari kemarin';
        } else {
            $salesTrendLabel = $salesToday > 0 ? 'mulai dari nol' : 'belum ada penjualan';
        }

        $todaySales = route('transactions.index', ['from' => $today->toDateString(), 'to' => $today->toDateString()]);
        $isAdmin = $request->user()->isAdmin();

        $stats = [
            [
                'label' => 'Penjualan hari ini',
                'value' => Money::rupiah($salesToday),
                'change' => $salesTrendLabel,
                'up' => $salesToday >= $salesYesterday,
                'icon' => 'wallet',
                'url' => $todaySales,
            ],
            [
                'label' => 'Transaksi hari ini',
                'value' => Money::number($trxToday),
                'change' => $trxToday > 0 ? "$trxToday struk tercetak" : 'belum ada transaksi',
                'up' => $trxToday > 0,
                'icon' => 'receipt',
                'url' => $todaySales,
            ],
            [
                'label' => 'Produk terjual',
                'value' => Money::number($itemsSoldToday),
                'change' => $itemsSoldToday > 0 ? 'item terjual hari ini' : 'belum ada penjualan',
                'up' => $itemsSoldToday > 0,
                'icon' => 'box',
                'url' => $isAdmin ? route('reports.index') : $todaySales,
            ],
            [
                'label' => 'Stok menipis',
                'value' => "$lowStock produk",
                'change' => $lowStock > 0 ? 'perlu restock' : 'semua aman',
                'up' => $lowStock === 0,
                'icon' => 'alert',
                'url' => $isAdmin ? route('purchases.create') : route('products.index'),
            ],
        ];

        // Grafik: total penjualan per hari dalam periode pilihan (hari tanpa penjualan = 0).
        $firstDay = $today->copy()->subDays($days - 1);
        $weeklyTotals = Transaction::completed()->whereBetween('created_at', StoreClock::range($firstDay, $today))
            ->selectRaw(StoreClock::dateSql('created_at').' as date, SUM(total) as total')
            ->groupBy('date')
            ->pluck('total', 'date');

        $weeklyReturns = TransactionReturn::whereBetween('created_at', StoreClock::range($firstDay, $today))
            ->selectRaw(StoreClock::dateSql('created_at').' as date, SUM(refund_total) as total')
            ->groupBy('date')
            ->pluck('total', 'date');

        $weekly = collect(range($days - 1, 0))->map(function ($ago) use ($today, $days, $weeklyTotals, $weeklyReturns) {
            $day = $today->copy()->subDays($ago);
            $key = $day->format('Y-m-d');

            return [
                'day' => $day->translatedFormat($days > 7 ? 'j/n' : 'D'),
                'title' => $day->translatedFormat('D, d/m'),
                'date' => $key,
                'total' => max(0, (int) ($weeklyTotals[$key] ?? 0) - (int) ($weeklyReturns[$key] ?? 0)),
                'is_today' => $ago === 0,
            ];
        });

        // Produk terlaris dalam periode yang sama, menurut jumlah dan menurut omzet.
        $sold = TransactionItem::whereHas(
            'transaction',
            fn ($q) => $q->completed()->where('created_at', '>=', StoreClock::startOf($firstDay))
        )
            ->selectRaw('product_name, SUM(qty) as qty_sum, SUM(subtotal - discount) as revenue')
            ->groupBy('product_name');
        $topProducts = [
            'qty' => (clone $sold)->orderByDesc('qty_sum')->limit(8)->get(),
            'revenue' => (clone $sold)->orderByDesc('revenue')->limit(8)->get(),
        ];

        // Transaksi terakhir.
        $latestTransactions = Transaction::withCount('items')
            ->latest()
            ->limit(5)
            ->get();

        return view('dashboard', [
            'setup' => $request->user()->isAdmin() ? $this->setupSteps() : null,
            'stats' => $stats,
            'incomingTransfers' => StockTransfer::query()->onTheWay()->where('to_branch_id', Branch::currentId())->count(),
            'expiredCount' => $batches->where('days_left', '<', 0)->count(),
            'expiringCount' => $batches->whereBetween('days_left', [0, ExpiryService::WARNING_DAYS])->count(),
            'days' => $days,
            'periods' => self::PERIODS,
            'weekly' => $weekly,
            'weeklyTotal' => $weekly->sum('total'),
            'topProducts' => $topProducts,
            'latestTransactions' => $latestTransactions,
            'lowStockProducts' => $lowStockProducts->take(5),
        ]);
    }

    /**
     * Yang masih perlu diisi toko baru. Hilang untuk seterusnya setelah penjualan pertama.
     *
     * @return array{store: bool, products: bool, cashier: bool}|null
     */
    private function setupSteps(): ?array
    {
        if (Transaction::withoutGlobalScope(BranchScope::class)->exists()) {
            return null;
        }

        return [
            'store' => filled(Setting::get('store_name')),
            'products' => Product::query()->exists(),
            'cashier' => User::where('role', User::ROLE_KASIR)->where('active', true)->exists(),
        ];
    }
}
