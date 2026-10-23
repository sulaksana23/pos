<?php
namespace App\Filament\Widgets;

use App\Filament\Pages\Pos;
use App\Filament\Pages\LaporanHarian;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\PurchaseResource;
use App\Models\Sale;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;

class DashboardHero extends Widget
{
    protected string $view = 'filament.widgets.dashboard-hero';
    protected static ?int $sort = 0;
    protected int | string | array $columnSpan = 'full';
    protected static bool $isLazy = false;
    protected static bool $isDiscovered = false;

    protected function getViewData(): array
    {
        $now = now();
        $hour = (int) $now->format('G');
        $greeting = match (true) {
            $hour < 11 => 'Selamat pagi',
            $hour < 15 => 'Selamat siang',
            $hour < 18 => 'Selamat sore',
            default => 'Selamat malam',
        };

        $today = Sale::where('status', 'paid')
            ->whereBetween('sold_at', [Carbon::today(), Carbon::today()->endOfDay()])
            ->selectRaw('COUNT(*) as trx, COALESCE(SUM(total),0) as revenue')
            ->first();

        return [
            'greeting' => $greeting,
            'name' => auth()->user()?->name,
            'date' => $now->translatedFormat('l, d F Y'),
            'todayTrx' => (int) $today->trx,
            'todayRevenue' => (float) $today->revenue,
            'actions' => [
                ['label' => 'Buka Kasir', 'url' => Pos::getUrl(), 'icon' => 'heroicon-m-shopping-cart', 'primary' => true],
                ['label' => 'Laporan', 'url' => LaporanHarian::getUrl(), 'icon' => 'heroicon-m-chart-bar'],
                ['label' => 'Produk', 'url' => ProductResource::getUrl('create'), 'icon' => 'heroicon-m-plus'],
                ['label' => 'Pembelian', 'url' => PurchaseResource::getUrl('create'), 'icon' => 'heroicon-m-arrow-down-tray'],
            ],
        ];
    }
}
