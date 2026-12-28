<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Support\Csv;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Tambah dan perbarui banyak produk dari CSV, dicocokkan lewat SKU.
 */
class ProductImportService
{
    public const COLUMNS = ['sku', 'nama', 'kategori', 'barcode', 'harga_jual', 'harga_beli', 'grosir_min', 'harga_grosir', 'stok', 'stok_minimum'];

    /**
     * Isi sel yang mengosongkan kolom opsional pada produk yang sudah ada.
     */
    private const CLEAR = '-';

    private const CLEARABLE = ['kategori', 'barcode', 'grosir_min', 'harga_grosir'];

    private const SHOWN_PROBLEMS = 8;

    private const MAX_PRICE = 1_000_000_000;

    private const MAX_QTY = 1_000_000;

    public function __construct(private readonly StockService $stock) {}

    /**
     * Semua baris diperiksa dulu; bila ada yang salah, tidak ada produk yang berubah.
     *
     * @return array{created: int, updated: int}
     */
    public function import(UploadedFile $file): array
    {
        [$header, $rows] = Csv::read($file);

        if ($header === []) {
            throw ValidationException::withMessages(['file' => 'File CSV kosong.']);
        }

        if (! in_array('sku', $header, true)) {
            throw ValidationException::withMessages(['file' => 'Baris pertama harus berisi nama kolom, dan kolom sku wajib ada.']);
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'File CSV tidak berisi data produk.']);
        }

        return DB::transaction(function () use ($header, $rows) {
            $known = Product::query()->orderBy('id')->lockForUpdate()->get()->keyBy('sku');
            $entries = $this->check($header, $rows, $known->all());
            $result = ['created' => 0, 'updated' => 0];

            foreach (array_unique(array_filter(array_column($entries, 'category'))) as $category) {
                Category::firstOrCreate(['name' => $category]);
            }

            foreach ($entries as $sku => $attributes) {
                $product = $known->get($sku);
                $product ? $this->update($product, $attributes) : $this->create($attributes);
                $result[$product ? 'updated' : 'created']++;
            }

            return $result;
        });
    }

    /**
     * @param  array<int, string>  $header
     * @param  array<int, array<int, string>>  $rows
     * @param  array<int|string, Product>  $known
     * @return array<int|string, array<string, mixed>>
     */
    private function check(array $header, array $rows, array $known): array
    {
        $barcodes = array_filter(array_map(fn (Product $product) => $product->barcode, $known));
        $entries = [];
        $newBarcodes = [];
        $problems = [];

        foreach ($rows as $line => $cells) {
            $row = [];

            foreach ($header as $index => $column) {
                $row[$column] = $cells[$index] ?? '';
            }

            try {
                $entry = $this->entry($row, $known[$row['sku']] ?? null);

                if (isset($entries[$entry['sku']])) {
                    throw new InvalidArgumentException("SKU {$entry['sku']} ditulis dua kali.");
                }

                if ($entry['barcode'] !== null) {
                    $owner = array_search($entry['barcode'], $barcodes, true);

                    if (($owner !== false && (string) $owner !== $entry['sku']) || in_array($entry['barcode'], $newBarcodes, true)) {
                        throw new InvalidArgumentException("barcode {$entry['barcode']} sudah dipakai produk lain.");
                    }

                    $newBarcodes[] = $entry['barcode'];
                }

                $entries[$entry['sku']] = $entry;
            } catch (InvalidArgumentException $problem) {
                $problems[] = "Baris {$line}: {$problem->getMessage()}";
            }
        }

        if ($problems !== []) {
            $more = count($problems) - self::SHOWN_PROBLEMS;
            $shown = array_slice($problems, 0, self::SHOWN_PROBLEMS);

            throw ValidationException::withMessages([
                'file' => implode("\n", $more > 0 ? [...$shown, "Dan {$more} baris lain."] : $shown),
            ]);
        }

        return $entries;
    }

    /**
     * Isi produk sesudah impor. Sel kosong mempertahankan isi produk yang sudah ada; tanda - mengosongkannya.
     *
     * @param  array<string, string>  $row
     * @return array{sku: string, name: string, category: ?string, barcode: ?string, price: int, cost: int, wholesale_min_qty: ?int, wholesale_price: ?int, stock: int, stock_alert: int}
     */
    private function entry(array $row, ?Product $existing): array
    {
        $sku = $this->text($row, 'sku', 32) ?? throw new InvalidArgumentException('sku kosong.');
        $barcode = $this->text($row, 'barcode', 64) ?? $this->kept($row, 'barcode', $existing);

        if ($barcode !== null && preg_match('/^\d.*E\+/', $barcode)) {
            throw new InvalidArgumentException("barcode {$barcode} diubah oleh Excel. Atur kolom barcode sebagai Teks, lalu ketik ulang angkanya.");
        }

        if ($barcode !== null && ! preg_match('/^[\x21-\x7E]+$/', $barcode)) {
            throw new InvalidArgumentException('barcode hanya boleh berisi huruf, angka, dan simbol tanpa spasi.');
        }

        $price = $this->number($row, 'harga_jual', self::MAX_PRICE) ?? $existing->price
            ?? throw new InvalidArgumentException('harga_jual wajib diisi untuk produk baru.');
        $wholesaleMinQty = $this->number($row, 'grosir_min', 999) ?? $this->kept($row, 'grosir_min', $existing, 'wholesale_min_qty');
        $wholesalePrice = $this->number($row, 'harga_grosir', self::MAX_PRICE) ?? $this->kept($row, 'harga_grosir', $existing, 'wholesale_price');

        if (($wholesaleMinQty === null) !== ($wholesalePrice === null)) {
            throw new InvalidArgumentException('grosir_min dan harga_grosir harus diisi keduanya.');
        }

        if ($wholesaleMinQty !== null && $wholesaleMinQty < 2) {
            throw new InvalidArgumentException('grosir_min minimal 2.');
        }

        if ($wholesalePrice !== null && $wholesalePrice >= $price) {
            throw new InvalidArgumentException('harga_grosir harus lebih murah dari harga_jual.');
        }

        return [
            'sku' => $sku,
            'name' => $this->text($row, 'nama', 255) ?? $existing->name
                ?? throw new InvalidArgumentException('nama wajib diisi untuk produk baru.'),
            'category' => $this->text($row, 'kategori', 64) ?? $this->kept($row, 'kategori', $existing, 'category'),
            'barcode' => $barcode,
            'price' => $price,
            'cost' => $this->number($row, 'harga_beli', self::MAX_PRICE) ?? $existing->cost ?? 0,
            'wholesale_min_qty' => $wholesaleMinQty,
            'wholesale_price' => $wholesalePrice,
            'stock' => $existing ? 0 : ($this->number($row, 'stok', self::MAX_QTY) ?? 0),
            'stock_alert' => $this->number($row, 'stok_minimum', self::MAX_QTY) ?? $existing->stock_alert ?? 5,
        ];
    }

    /**
     * Isi lama kolom opsional, kecuali selnya meminta dikosongkan.
     *
     * @param  array<string, string>  $row
     */
    private function kept(array $row, string $column, ?Product $existing, ?string $attribute = null): mixed
    {
        return $this->clears($row, $column) ? null : $existing?->getAttribute($attribute ?? $column);
    }

    /**
     * @param  array<string, string>  $row
     */
    private function clears(array $row, string $column): bool
    {
        return in_array($column, self::CLEARABLE, true) && ($row[$column] ?? '') === self::CLEAR;
    }

    /**
     * @param  array<string, string>  $row
     */
    private function text(array $row, string $column, int $max): ?string
    {
        $cell = $row[$column] ?? '';

        if (mb_strlen($cell) > $max) {
            throw new InvalidArgumentException("{$column} terlalu panjang (maksimal {$max} huruf).");
        }

        return $cell === '' || $this->clears($row, $column) ? null : $cell;
    }

    /**
     * @param  array<string, string>  $row
     */
    private function number(array $row, string $column, int $max): ?int
    {
        $cell = $row[$column] ?? '';

        if ($cell === '' || $this->clears($row, $column)) {
            return null;
        }

        $number = Csv::wholeNumber($cell);

        if ($number === null || $number > $max) {
            throw new InvalidArgumentException("{$column} \"{$cell}\" harus angka bulat, misalnya 15000.");
        }

        return $number;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function create(array $attributes): void
    {
        $product = Product::create([...$attributes, 'is_active' => true]);
        $this->stock->shift(Branch::currentId(), $product->id, (int) $attributes['stock']);
    }

    /**
     * Stok produk lama hanya berubah lewat penyesuaian stok, yang mencatat alasannya.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function update(Product $product, array $attributes): void
    {
        unset($attributes['stock']);
        $before = $product->only(['price', 'cost']);
        $product->update($attributes);
        $after = $product->only(['price', 'cost']);

        if ($before !== $after) {
            ActivityLog::record('product.price_change', "Ubah harga {$product->name} lewat impor", $product, [
                'before' => $before,
                'after' => $after,
            ]);
        }
    }
}
