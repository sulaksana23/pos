<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Support\Money;
use Illuminate\Mail\Message;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/**
 * Ringkasan akhir hari per cabang lewat email dan/atau Telegram.
 */
class DailyReportService
{
    public function __construct(
        private readonly SalesReportService $sales,
        private readonly StockService $stock,
        private readonly ExpiryService $expiry,
    ) {}

    /**
     * Satu laporan per cabang aktif, dibaca dengan stok dan jam cabang itu.
     *
     * @return list<array{subject: string, body: string}>
     */
    public function compose(Carbon $date): array
    {
        $opened = Branch::currentId();
        $reports = [];

        foreach (Branch::query()->active()->orderBy('id')->get() as $branch) {
            Branch::enter($branch->id);
            $reports[] = $this->ofBranch($branch, $date);
        }

        Branch::enter($opened);

        return $reports;
    }

    /**
     * Kirim semua laporan ke saluran yang diatur di `.env`; hasilnya jumlah saluran yang dipakai.
     *
     * @param  list<array{subject: string, body: string}>  $reports
     */
    public function deliver(array $reports): int
    {
        $emails = array_values(array_filter(array_map(trim(...), explode(',', (string) config('pos.report_emails')))));
        $token = (string) config('pos.telegram_bot_token');
        $chat = (string) config('pos.telegram_chat_id');
        $telegram = $token !== '' && $chat !== '';

        foreach ($reports as $report) {
            if ($telegram) {
                Http::timeout(15)
                    ->post("https://api.telegram.org/bot{$token}/sendMessage", ['chat_id' => $chat, 'text' => $report['body']])
                    ->throw();
            }

            if ($emails !== []) {
                Mail::raw($report['body'], fn (Message $message) => $message->to($emails)->subject($report['subject']));
            }
        }

        return (int) ($emails !== []) + (int) $telegram;
    }

    /**
     * @return array{subject: string, body: string}
     */
    private function ofBranch(Branch $branch, Carbon $date): array
    {
        $day = $date->toDateString();
        $summary = $this->sales->build($date->copy()->startOfDay(), $date->copy()->startOfDay())['summary'];
        $sections = [
            'Stok menipis' => $this->stock->low()->sortBy('name')
                ->map(fn (Product $product) => "- {$product->name} (sisa {$product->stock})"),
            'Kedaluwarsa / hampir kedaluwarsa' => $this->expiry->remaining()
                ->filter(fn (ProductBatch $batch) => $date->diffInDays($batch->expires_at) <= ExpiryService::WARNING_DAYS)
                ->map(fn (ProductBatch $batch) => "- {$batch->product->name} ×{$batch->getAttribute('remaining')} ({$batch->expires_at->toDateString()})"),
        ];

        $body = implode("\n", [
            "Laporan harian {$branch->name}, {$day}",
            '',
            'Omzet: '.Money::rupiah($summary['revenue']),
            "Transaksi: {$summary['count']}",
            'Laba kotor: '.Money::rupiah($summary['profit']),
            'Pengeluaran: '.Money::rupiah($summary['expenses']),
            'Laba bersih: '.Money::rupiah($summary['net_profit']),
        ])."\n";

        foreach ($sections as $title => $lines) {
            if ($lines->isNotEmpty()) {
                $body .= "\n{$title} ({$lines->count()}):\n{$lines->implode("\n")}\n";
            }
        }

        return ['subject' => "Laporan harian {$branch->name} {$day}", 'body' => $body];
    }
}
