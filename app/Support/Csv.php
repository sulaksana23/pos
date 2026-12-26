<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

/**
 * Baca CSV yang disimpan dari Excel.
 */
class Csv
{
    /**
     * Baris pertama adalah nama kolom, kuncinya nomor baris di file. Excel berbahasa Indonesia
     * memisahkan kolom dengan titik koma, dan "CSV" biasa di Windows tersimpan sebagai Windows-1252.
     *
     * @return array{array<int, string>, array<int, array<int, string>>}
     */
    public static function read(UploadedFile $file): array
    {
        $text = (string) preg_replace('/^\xEF\xBB\xBF/', '', $file->getContent());

        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }

        $firstLine = strtok($text, "\r\n") ?: '';
        $separator = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $text);
        rewind($handle);

        $header = [];
        $rows = [];
        $line = 0;

        while (($cells = fgetcsv($handle, null, $separator, '"', '')) !== false) {
            $line++;
            $cells = array_map(fn ($cell) => trim((string) $cell), $cells);

            if ($line === 1) {
                $header = array_map(fn (string $column) => str_replace(' ', '_', mb_strtolower($column)), $cells);
            } elseif (implode('', $cells) !== '') {
                $rows[$line] = $cells;
            }
        }

        fclose($handle);

        return [$header === [''] ? [] : $header, $rows];
    }

    /**
     * Angka bulat seperti yang biasa diketik di lembar kerja: 15000, 15.000, 15,000, atau Rp 15.000.
     */
    public static function wholeNumber(string $value): ?int
    {
        $value = trim((string) preg_replace('/^Rp\.?/', '', trim($value)));

        return preg_match('/^(\d{1,15}|\d{1,3}(\.\d{3}){1,4}|\d{1,3}(,\d{3}){1,4})$/', $value)
            ? (int) str_replace(['.', ','], '', $value)
            : null;
    }
}
