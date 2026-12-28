<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Generator kode QR minimal (mode byte, koreksi error level L, versi 1–16)
 * tanpa dependency eksternal. Cukup untuk URL meja dan kode QRIS (paling panjang 512 karakter).
 */
class QrCode
{
    /**
     * Parameter blok Reed-Solomon level L per versi:
     * versi => [ec per blok, [[jumlah blok, jumlah data codeword], ...]]
     */
    private const VERSIONS = [
        1 => [7, [[1, 19]]],
        2 => [10, [[1, 34]]],
        3 => [15, [[1, 55]]],
        4 => [20, [[1, 80]]],
        5 => [26, [[1, 108]]],
        6 => [18, [[2, 68]]],
        7 => [20, [[2, 78]]],
        8 => [24, [[2, 97]]],
        9 => [30, [[2, 116]]],
        10 => [18, [[2, 68], [2, 69]]],
        11 => [20, [[4, 81]]],
        12 => [24, [[2, 92], [2, 93]]],
        13 => [26, [[4, 107]]],
        14 => [30, [[3, 115], [1, 116]]],
        15 => [22, [[5, 87], [1, 88]]],
        16 => [24, [[5, 98], [1, 99]]],
    ];

    /**
     * Titik tengah alignment pattern per versi.
     */
    private const ALIGNMENT = [
        1 => [],
        2 => [6, 18],
        3 => [6, 22],
        4 => [6, 26],
        5 => [6, 30],
        6 => [6, 34],
        7 => [6, 22, 38],
        8 => [6, 24, 42],
        9 => [6, 26, 46],
        10 => [6, 28, 50],
        11 => [6, 30, 54],
        12 => [6, 32, 58],
        13 => [6, 34, 62],
        14 => [6, 26, 46, 66],
        15 => [6, 26, 48, 70],
        16 => [6, 26, 50, 74],
    ];

    /**
     * Render teks menjadi SVG kode QR (hitam di atas putih).
     */
    public static function svg(string $text, int $scale = 8, int $margin = 4): string
    {
        $modules = self::matrix($text);
        $size = count($modules);
        $scale = max(1, $scale);
        $margin = max(0, $margin);
        $dimension = ($size + 2 * $margin) * $scale;
        $path = '';

        foreach ($modules as $row => $cells) {
            foreach ($cells as $column => $dark) {
                if (! $dark) {
                    continue;
                }

                $x = ($column + $margin) * $scale;
                $y = ($row + $margin) * $scale;
                $path .= "M{$x},{$y}h{$scale}v{$scale}h-{$scale}z";
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$dimension.' '.$dimension.'"'
            .' width="'.$dimension.'" height="'.$dimension.'" shape-rendering="crispEdges" role="img" aria-label="Kode QR">'
            .'<rect width="100%" height="100%" fill="#ffffff"/>'
            .'<path d="'.$path.'" fill="#000000"/></svg>';
    }

    /**
     * Matriks modul QR (true = gelap).
     *
     * @return array<int, array<int, bool>>
     */
    public static function matrix(string $text): array
    {
        [$version, $dataCodewords, $ecPerBlock, $blockSpec] = self::pickVersion($text);

        $codewords = self::encodeData($text, $version, $dataCodewords);
        $interleaved = self::interleave($codewords, $ecPerBlock, $blockSpec);

        $bits = '';
        foreach ($interleaved as $codeword) {
            $bits .= str_pad(decbin($codeword), 8, '0', STR_PAD_LEFT);
        }

        $size = 17 + 4 * $version;
        [$base, $isFunction] = self::functionPatterns($version, $size);
        self::placeData($base, $isFunction, $bits, $size);

        $best = $base;
        $bestPenalty = PHP_INT_MAX;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = $base;
            self::applyMask($candidate, $isFunction, $mask, $size);
            self::drawFormatBits($candidate, $isFunction, $mask, $size);

            $penalty = self::penalty($candidate, $size);

            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $best = $candidate;
            }
        }

        return $best;
    }

    /**
     * Pilih versi QR terkecil yang mampu memuat teks.
     *
     * @return array{0: int, 1: int, 2: int, 3: array<int, array{0: int, 1: int}>}
     */
    private static function pickVersion(string $text): array
    {
        $length = strlen($text);

        foreach (self::VERSIONS as $version => [$ecPerBlock, $blockSpec]) {
            $dataCodewords = 0;
            foreach ($blockSpec as [$count, $dataLength]) {
                $dataCodewords += $count * $dataLength;
            }

            $countBits = $version <= 9 ? 8 : 16;
            $neededBits = 4 + $countBits + $length * 8;

            if ($neededBits <= $dataCodewords * 8) {
                return [$version, $dataCodewords, $ecPerBlock, $blockSpec];
            }
        }

        throw new InvalidArgumentException('Teks terlalu panjang untuk kode QR.');
    }

    /**
     * Encode teks mode byte menjadi deretan data codeword (termasuk padding).
     *
     * @return array<int, int>
     */
    private static function encodeData(string $text, int $version, int $dataCodewords): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $countBits = $version <= 9 ? 8 : 16;
        $capacityBits = $dataCodewords * 8;

        $bits = '0100';
        $bits .= str_pad(decbin(strlen($text)), $countBits, '0', STR_PAD_LEFT);

        foreach ($bytes as $byte) {
            $bits .= str_pad(decbin($byte), 8, '0', STR_PAD_LEFT);
        }

        $bits .= str_repeat('0', min(4, $capacityBits - strlen($bits)));

        if (strlen($bits) % 8 !== 0) {
            $bits .= str_repeat('0', 8 - strlen($bits) % 8);
        }

        $codewords = [];
        for ($i = 0, $length = strlen($bits); $i < $length; $i += 8) {
            $codewords[] = bindec(substr($bits, $i, 8));
        }

        $padBytes = [0xEC, 0x11];
        $padIndex = 0;
        while (count($codewords) < $dataCodewords) {
            $codewords[] = $padBytes[$padIndex % 2];
            $padIndex++;
        }

        return $codewords;
    }

    /**
     * Bagi data ke blok, hitung ECC tiap blok, lalu interleave.
     *
     * @param  array<int, int>  $codewords
     * @param  array<int, array{0: int, 1: int}>  $blockSpec
     * @return array<int, int>
     */
    private static function interleave(array $codewords, int $ecPerBlock, array $blockSpec): array
    {
        $blocks = [];
        $offset = 0;

        foreach ($blockSpec as [$count, $dataLength]) {
            for ($i = 0; $i < $count; $i++) {
                $data = array_slice($codewords, $offset, $dataLength);
                $offset += $dataLength;
                $blocks[] = [
                    'data' => $data,
                    'ec' => self::reedSolomon($data, $ecPerBlock),
                ];
            }
        }

        $result = [];
        $maxData = max(array_map(fn (array $block) => count($block['data']), $blocks));

        for ($i = 0; $i < $maxData; $i++) {
            foreach ($blocks as $block) {
                if (array_key_exists($i, $block['data'])) {
                    $result[] = $block['data'][$i];
                }
            }
        }

        for ($i = 0; $i < $ecPerBlock; $i++) {
            foreach ($blocks as $block) {
                $result[] = $block['ec'][$i];
            }
        }

        return $result;
    }

    /**
     * Hitung codeword Reed-Solomon (GF(256), polinomial 0x11D).
     *
     * @param  array<int, int>  $data
     * @return array<int, int>
     */
    private static function reedSolomon(array $data, int $ecCount): array
    {
        $divisor = [1];

        for ($i = 0; $i < $ecCount; $i++) {
            $divisor = self::polyMultiply($divisor, [1, self::gfPow(2, $i)]);
        }

        array_shift($divisor);

        $remainder = array_fill(0, $ecCount, 0);

        foreach ($data as $byte) {
            $factor = $byte ^ $remainder[0];
            array_shift($remainder);
            $remainder[] = 0;

            foreach ($divisor as $index => $coefficient) {
                $remainder[$index] ^= self::gfMultiply($coefficient, $factor);
            }
        }

        return $remainder;
    }

    /**
     * @param  array<int, int>  $a
     * @param  array<int, int>  $b
     * @return array<int, int>
     */
    private static function polyMultiply(array $a, array $b): array
    {
        $result = array_fill(0, count($a) + count($b) - 1, 0);

        foreach ($a as $i => $aValue) {
            foreach ($b as $j => $bValue) {
                $result[$i + $j] ^= self::gfMultiply($aValue, $bValue);
            }
        }

        return $result;
    }

    private static function gfMultiply(int $a, int $b): int
    {
        $result = 0;
        $x = $a;
        $y = $b;

        while ($y > 0) {
            if ($y & 1) {
                $result ^= $x;
            }

            $x <<= 1;

            if ($x & 0x100) {
                $x ^= 0x11D;
            }

            $y >>= 1;
        }

        return $result;
    }

    private static function gfPow(int $base, int $exponent): int
    {
        $result = 1;

        for ($i = 0; $i < $exponent; $i++) {
            $result = self::gfMultiply($result, $base);
        }

        return $result;
    }

    /**
     * Bangun pola fungsi (finder, timing, alignment, area format, versi).
     *
     * @return array{0: array<int, array<int, bool>>, 1: array<int, array<int, bool>>}
     */
    private static function functionPatterns(int $version, int $size): array
    {
        $modules = array_fill(0, $size, array_fill(0, $size, false));
        $isFunction = array_fill(0, $size, array_fill(0, $size, false));

        // Finder pattern + separator di tiga sudut.
        foreach ([[0, 0], [0, $size - 7], [$size - 7, 0]] as [$finderRow, $finderColumn]) {
            for ($row = $finderRow - 1; $row <= $finderRow + 7; $row++) {
                for ($column = $finderColumn - 1; $column <= $finderColumn + 7; $column++) {
                    if ($row < 0 || $row >= $size || $column < 0 || $column >= $size) {
                        continue;
                    }

                    $isFunction[$row][$column] = true;
                    $distance = max(abs($row - ($finderRow + 3)), abs($column - ($finderColumn + 3)));
                    $modules[$row][$column] = $distance !== 2 && $distance <= 3;
                }
            }
        }

        // Timing pattern.
        for ($i = 8; $i <= $size - 9; $i++) {
            $isFunction[6][$i] = true;
            $isFunction[$i][6] = true;
            $modules[6][$i] = $i % 2 === 0;
            $modules[$i][6] = $i % 2 === 0;
        }

        // Alignment pattern.
        $centers = self::ALIGNMENT[$version];

        foreach ($centers as $centerRow) {
            foreach ($centers as $centerColumn) {
                if (($centerRow <= 8 && $centerColumn <= 8)
                    || ($centerRow <= 8 && $centerColumn >= $size - 9)
                    || ($centerRow >= $size - 9 && $centerColumn <= 8)) {
                    continue;
                }

                for ($dr = -2; $dr <= 2; $dr++) {
                    for ($dc = -2; $dc <= 2; $dc++) {
                        $isFunction[$centerRow + $dr][$centerColumn + $dc] = true;
                        $distance = max(abs($dr), abs($dc));
                        $modules[$centerRow + $dr][$centerColumn + $dc] = $distance !== 1;
                    }
                }
            }
        }

        // Area format info (nilai diisi saat masking) + dark module.
        for ($i = 0; $i <= 8; $i++) {
            if ($i !== 6) {
                $isFunction[8][$i] = true;
                $isFunction[$i][8] = true;
            }
        }

        for ($i = 0; $i < 8; $i++) {
            $isFunction[8][$size - 1 - $i] = true;
            $isFunction[$size - 1 - $i][8] = true;
        }

        // Version info untuk versi 7 ke atas.
        if ($version >= 7) {
            $remainder = $version;

            for ($i = 0; $i < 12; $i++) {
                $remainder = (($remainder << 1) ^ ((($remainder >> 11) & 1) * 0x1F25)) & 0xFFF;
            }

            $versionBits = ($version << 12) | $remainder;

            for ($i = 0; $i < 18; $i++) {
                $a = $size - 11 + $i % 3;
                $b = intdiv($i, 3);
                $dark = (($versionBits >> $i) & 1) === 1;
                $modules[$b][$a] = $dark;
                $modules[$a][$b] = $dark;
                $isFunction[$b][$a] = true;
                $isFunction[$a][$b] = true;
            }
        }

        return [$modules, $isFunction];
    }

    /**
     * Tempatkan bit data pada pola zig-zag.
     *
     * @param  array<int, array<int, bool>>  $modules
     * @param  array<int, array<int, bool>>  $isFunction
     */
    private static function placeData(array &$modules, array $isFunction, string $bits, int $size): void
    {
        $length = strlen($bits);
        $index = 0;

        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }

            $upward = (($right + 1) & 2) === 0;

            for ($vertical = 0; $vertical < $size; $vertical++) {
                for ($offset = 0; $offset < 2; $offset++) {
                    $column = $right - $offset;
                    $row = $upward ? $size - 1 - $vertical : $vertical;

                    if (! $isFunction[$row][$column] && $index < $length) {
                        $modules[$row][$column] = $bits[$index] === '1';
                        $index++;
                    }
                }
            }
        }
    }

    /**
     * @param  array<int, array<int, bool>>  $modules
     * @param  array<int, array<int, bool>>  $isFunction
     * @param  int<0, 7>  $mask  nomor pola mask (0–7)
     */
    private static function applyMask(array &$modules, array $isFunction, int $mask, int $size): void
    {
        for ($row = 0; $row < $size; $row++) {
            for ($column = 0; $column < $size; $column++) {
                if ($isFunction[$row][$column]) {
                    continue;
                }

                $product = $row * $column;

                $invert = match ($mask) {
                    0 => ($row + $column) % 2 === 0,
                    1 => $row % 2 === 0,
                    2 => $column % 3 === 0,
                    3 => ($row + $column) % 3 === 0,
                    4 => (intdiv($row, 2) + intdiv($column, 3)) % 2 === 0,
                    5 => ($product % 2) + ($product % 3) === 0,
                    6 => ((($product % 2) + ($product % 3)) % 2) === 0,
                    7 => (((($row + $column) % 2) + ($product % 3)) % 2) === 0,
                };

                if ($invert) {
                    $modules[$row][$column] = ! $modules[$row][$column];
                }
            }
        }
    }

    /**
     * Tulis format info (level L + pola mask) ke dua salinan.
     *
     * @param  array<int, array<int, bool>>  $modules
     * @param  array<int, array<int, bool>>  $isFunction
     */
    private static function drawFormatBits(array &$modules, array &$isFunction, int $mask, int $size): void
    {
        // Level koreksi L = 01, diikuti 3 bit pola mask.
        $data = (1 << 3) | $mask;
        $remainder = $data;

        for ($i = 0; $i < 10; $i++) {
            $remainder = (($remainder << 1) ^ ((($remainder >> 9) & 1) * 0x537)) & 0x3FF;
        }

        $bits = (($data << 10) | $remainder) ^ 0x5412;

        $set = function (int $row, int $column, bool $dark) use (&$modules, &$isFunction): void {
            $modules[$row][$column] = $dark;
            $isFunction[$row][$column] = true;
        };

        $bit = fn (int $index): bool => (($bits >> $index) & 1) === 1;

        for ($i = 0; $i <= 5; $i++) {
            $set($i, 8, $bit($i));
        }

        $set(7, 8, $bit(6));
        $set(8, 8, $bit(7));
        $set(8, 7, $bit(8));

        for ($i = 9; $i < 15; $i++) {
            $set(8, 14 - $i, $bit($i));
        }

        for ($i = 0; $i < 8; $i++) {
            $set(8, $size - 1 - $i, $bit($i));
        }

        for ($i = 8; $i < 15; $i++) {
            $set($size - 15 + $i, 8, $bit($i));
        }

        $set($size - 8, 8, true);
    }

    /**
     * Hitung penalti mask sesuai aturan standar QR.
     *
     * @param  array<int, array<int, bool>>  $modules
     */
    private static function penalty(array $modules, int $size): int
    {
        $penalty = 0;

        // Aturan 1: deretan 5+ modul sewarna.
        for ($line = 0; $line < $size; $line++) {
            $rowRun = 1;
            $columnRun = 1;

            for ($index = 1; $index < $size; $index++) {
                $rowRun = $modules[$line][$index] === $modules[$line][$index - 1] ? $rowRun + 1 : 1;
                if ($rowRun === 5) {
                    $penalty += 3;
                } elseif ($rowRun > 5) {
                    $penalty += 1;
                }

                $columnRun = $modules[$index][$line] === $modules[$index - 1][$line] ? $columnRun + 1 : 1;
                if ($columnRun === 5) {
                    $penalty += 3;
                } elseif ($columnRun > 5) {
                    $penalty += 1;
                }
            }
        }

        // Aturan 2: blok 2x2 sewarna.
        for ($row = 0; $row < $size - 1; $row++) {
            for ($column = 0; $column < $size - 1; $column++) {
                $value = $modules[$row][$column];

                if ($modules[$row][$column + 1] === $value
                    && $modules[$row + 1][$column] === $value
                    && $modules[$row + 1][$column + 1] === $value) {
                    $penalty += 3;
                }
            }
        }

        // Aturan 3: pola mirip finder 1:1:3:1:1 dengan 4 modul terang.
        $patternA = [true, false, true, true, true, false, true, false, false, false, false];
        $patternB = array_reverse($patternA);

        for ($row = 0; $row < $size; $row++) {
            for ($column = 0; $column <= $size - 11; $column++) {
                $window = array_slice($modules[$row], $column, 11);

                if ($window === $patternA || $window === $patternB) {
                    $penalty += 40;
                }
            }
        }

        for ($column = 0; $column < $size; $column++) {
            for ($row = 0; $row <= $size - 11; $row++) {
                $window = [];

                for ($offset = 0; $offset < 11; $offset++) {
                    $window[] = $modules[$row + $offset][$column];
                }

                if ($window === $patternA || $window === $patternB) {
                    $penalty += 40;
                }
            }
        }

        // Aturan 4: keseimbangan modul gelap/terang.
        $dark = 0;

        foreach ($modules as $row) {
            foreach ($row as $cell) {
                if ($cell) {
                    $dark++;
                }
            }
        }

        $percent = $dark * 100 / ($size * $size);
        $penalty += (int) (abs($percent - 50) / 5) * 10;

        return $penalty;
    }
}
