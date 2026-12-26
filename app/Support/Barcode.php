<?php

namespace App\Support;

/**
 * Pembuat barcode Code 128 dalam bentuk SVG.
 */
final class Barcode
{
    /** Lebar garis dan spasi untuk nilai 0-105, lalu pola penutup. */
    private const PATTERNS = '212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 221312 231212 112232 122132 122231 113222 123122 123221 223211 221132 221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 212123 212321 232121 111323 131123 131321 112313 132113 132311 211313 231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 231131 213113 213311 213131 311123 311321 331121 312113 312311 332111 314111 221411 431111 111224 111422 121124 121421 141122 141221 112214 112412 122114 122411 142112 142211 241211 221114 413111 241112 134111 111242 121142 121241 114212 124112 124211 411212 421112 421211 212141 214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 114131 311141 411131 211412 211214 211232 2331112';

    private const SWITCH_TO_B = 100;

    private const START_B = 104;

    private const START_C = 105;

    private const STOP = 106;

    private const QUIET_ZONE = 10;

    public static function isEncodable(string $text): bool
    {
        return preg_match('/^[\x20-\x7E]+$/', $text) === 1;
    }

    /**
     * Null bila teksnya berisi karakter di luar ASCII.
     */
    public static function svg(string $text): ?string
    {
        if (! self::isEncodable($text)) {
            return null;
        }

        $patterns = explode(' ', self::PATTERNS);
        $x = self::QUIET_ZONE;
        $path = '';

        foreach (self::symbols($text) as $symbol) {
            foreach (str_split($patterns[$symbol]) as $index => $width) {
                if ($index % 2 === 0) {
                    $path .= "M{$x} 0h{$width}v40h-{$width}z";
                }

                $x += (int) $width;
            }
        }

        $width = $x + self::QUIET_ZONE;

        return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 {$width} 40\" preserveAspectRatio=\"none\" class=\"h-10 w-full\"><path d=\"{$path}\"/></svg>";
    }

    /**
     * Angka dipadatkan dua digit per simbol supaya barcode panjang tetap mudah dibaca.
     *
     * @return list<int>
     */
    private static function symbols(string $text): array
    {
        if (preg_match('/^\d{4,}$/', $text) === 1) {
            $even = strlen($text) - strlen($text) % 2;
            $symbols = [self::START_C, ...array_map(intval(...), str_split(substr($text, 0, $even), 2))];

            if ($even < strlen($text)) {
                array_push($symbols, self::SWITCH_TO_B, ord(substr($text, -1)) - 32);
            }
        } else {
            $symbols = [self::START_B, ...array_map(fn (string $character): int => ord($character) - 32, str_split($text))];
        }

        $checksum = $symbols[0];

        foreach ($symbols as $position => $symbol) {
            $checksum += $position * $symbol;
        }

        return [...$symbols, $checksum % 103, self::STOP];
    }
}
