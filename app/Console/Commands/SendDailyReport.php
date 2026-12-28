<?php

namespace App\Console\Commands;

use App\Services\DailyReportService;
use App\Support\StoreClock;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('pos:daily-report {--date= : Tanggal laporan, YYYY-MM-DD (default hari ini di toko)}')]
#[Description('Kirim ringkasan penjualan, stok menipis, dan kedaluwarsa ke email dan/atau Telegram')]
class SendDailyReport extends Command
{
    public function handle(DailyReportService $reports): int
    {
        $given = $this->option('date');

        if ($given !== null && ! Carbon::hasFormat($given, 'Y-m-d')) {
            $this->error("Tanggal {$given} tidak valid, pakai format YYYY-MM-DD.");

            return self::FAILURE;
        }

        $date = $given === null ? StoreClock::today() : Carbon::parse($given);
        $composed = $reports->compose($date);

        if ($reports->deliver($composed) === 0) {
            $this->error('Isi POS_REPORT_EMAILS atau POS_TELEGRAM_BOT_TOKEN dan POS_TELEGRAM_CHAT_ID di .env.');

            return self::FAILURE;
        }

        $this->info("Laporan {$date->toDateString()} untuk ".count($composed).' cabang terkirim.');

        return self::SUCCESS;
    }
}
