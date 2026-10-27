<?php
namespace App\Filament\Pages;
use App\Models\Sale;
use App\Models\Purchase;
use App\Models\Stock;
use Filament\Pages\Page;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Schema;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Support\Carbon;

class LaporanHarian extends Page implements HasSchemas
{
    use InteractsWithSchemas;
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';
    protected static string|\UnitEnum|null $navigationGroup = 'POS';
    protected static ?string $title = 'Laporan Harian';
    protected string $view = 'filament.pages.laporan-harian';

    public ?string $tanggal = null;

    public function mount(): void
    {
        $this->tanggal = now()->format('Y-m-d');
        $this->form->fill(['tanggal' => $this->tanggal]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                DatePicker::make('tanggal')->label('Tanggal')->required()->reactive()->afterStateUpdated(fn($state)=> $this->tanggal = $state),
            ]);
    }

    public function getData(): array
    {
        $date = $this->tanggal ? Carbon::parse($this->tanggal) : Carbon::today();
        $sales = Sale::whereDate('sold_at', $date)->with('items')->get();
        $paidSales = $sales->where('status','paid');
        return [
            'tanggal' => $date->translatedFormat('l, d F Y'),
            'total_transaksi' => $paidSales->count(),
            'total_pendapatan' => $paidSales->sum('total'),
            'total_diskon' => $paidSales->sum('discount'),
            'total_tax' => $paidSales->sum('tax'),
            'total_items' => $paidSales->flatMap->items->sum('qty'),
            'pembayaran' => $paidSales->groupBy('payment_method')->map(fn($g)=> ['count'=>$g->count(), 'total'=>$g->sum('total')]),
            'per_kasir' => $paidSales->groupBy('user_id')->map(function($g){
                $user = $g->first()->user;
                return ['name' => $user?->name ?? 'Tidak diketahui', 'count' => $g->count(), 'total' => $g->sum('total')];
            })->values(),
            'purchases_draft' => Purchase::whereDate('created_at',$date)->where('status','draft')->count(),
            'stock_alert' => Stock::whereHas('product', fn($q)=> $q->whereColumn('stocks.quantity','<=','products.stock_alert'))->count(),
            'recent_sales' => $paidSales->take(10),
        ];
    }

    public function exportCsv()
    {
        $date = $this->tanggal ? Carbon::parse($this->tanggal) : Carbon::today();
        $sales = Sale::whereDate('sold_at', $date)->where('status', 'paid')->with(['customer', 'warehouse'])->orderBy('sold_at')->get();
        $filename = 'laporan-harian-' . $date->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($sales) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Invoice', 'Waktu', 'Gudang', 'Customer', 'Subtotal', 'Diskon', 'Pajak', 'Total', 'Metode', 'Status']);
            foreach ($sales as $s) {
                fputcsv($out, [
                    $s->invoice_no,
                    optional($s->sold_at)->format('H:i'),
                    $s->warehouse?->name,
                    $s->customer?->name ?? 'Walk-in',
                    $s->subtotal, $s->discount, $s->tax, $s->total,
                    $s->payment_method, $s->status,
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    protected function getViewData(): array
    {
        return $this->getData();
    }
}
