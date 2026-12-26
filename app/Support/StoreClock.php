<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Jam toko. Database tetap menyimpan UTC; kelas ini menentukan hari usaha dan jam yang tampil.
 */
class StoreClock
{
    public static function timezone(): string
    {
        return (string) app('pos.timezone');
    }

    public static function now(): Carbon
    {
        return now()->setTimezone(self::timezone());
    }

    /**
     * Tanggal hari ini di toko, pukul 00:00 UTC agar bisa dibandingkan dengan kolom tanggal.
     */
    public static function today(): Carbon
    {
        return Carbon::parse(self::now()->toDateString());
    }

    /**
     * Awal hari di toko, dalam UTC.
     */
    public static function startOf(CarbonInterface $date): Carbon
    {
        return Carbon::parse($date->toDateString(), self::timezone())->startOfDay()->utc();
    }

    /**
     * Akhir hari di toko, dalam UTC.
     */
    public static function endOf(CarbonInterface $date): Carbon
    {
        return Carbon::parse($date->toDateString(), self::timezone())->endOfDay()->utc();
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function range(CarbonInterface $from, ?CarbonInterface $to = null): array
    {
        return [self::startOf($from), self::endOf($to ?? $from)];
    }

    public static function format(?CarbonInterface $at, string $format = 'd/m/Y H:i'): ?string
    {
        return $at?->copy()->setTimezone(self::timezone())->translatedFormat($format);
    }

    /**
     * Ekspresi SQL untuk tanggal toko dari kolom UTC. Zona Indonesia tidak mengenal jam musim panas,
     * jadi selisihnya tetap.
     */
    public static function dateSql(string $column): string
    {
        $minutes = (int) self::now()->utcOffset();

        return match (DB::connection()->getDriverName()) {
            'sqlite' => sprintf("DATE(%s, '%+d minutes')", $column, $minutes),
            'pgsql' => "DATE({$column} + INTERVAL '{$minutes} minutes')",
            default => "DATE(DATE_ADD({$column}, INTERVAL {$minutes} MINUTE))",
        };
    }
}
