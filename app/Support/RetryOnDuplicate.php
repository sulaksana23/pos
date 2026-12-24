<?php

namespace App\Support;

use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Ulangi operasi yang membuat nomor berurutan (struk, PO, tiket, kode pesanan)
 * bila bentrok unique constraint karena dua request berjalan bersamaan.
 */
final class RetryOnDuplicate
{
    public const ATTEMPTS = 5;

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public static function run(Closure $callback, int $attempts = self::ATTEMPTS): mixed
    {
        $attempt = 0;

        while (true) {
            try {
                return $callback();
            } catch (UniqueConstraintViolationException $exception) {
                if (++$attempt >= $attempts) {
                    throw $exception;
                }

                usleep(random_int(10_000, 50_000));
            }
        }
    }

    /**
     * Jalankan $callback di dalam DB::transaction baru, diulang bila bentrok.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public static function transaction(Closure $callback, int $attempts = self::ATTEMPTS): mixed
    {
        return self::run(fn () => DB::transaction($callback), $attempts);
    }
}
