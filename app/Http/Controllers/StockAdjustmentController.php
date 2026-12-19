<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockAdjustment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StockAdjustmentController extends Controller
{
    /**
     * Riwayat penyesuaian stok.
     */
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:64'],
        ]);

        $base = StockAdjustment::query()
            ->when(! empty($validated['q']), function ($query) use ($validated) {
                $term = '%'.$validated['q'].'%';
                $query->whereHas('product', fn ($inner) => $inner->where('name', 'like', $term)->orWhere('sku', 'like', $term));
            });

        $summary = [
            'count' => (clone $base)->count(),
            'in' => (int) (clone $base)->where('qty_change', '>', 0)->sum('qty_change'),
            'out' => (int) abs((clone $base)->where('qty_change', '<', 0)->sum('qty_change')),
        ];

        $adjustments = $base->with(['product', 'user'])->latest()->paginate(15)->withQueryString();

        return view('stock-adjustments.index', compact('adjustments', 'summary'));
    }

    /**
     * Form penyesuaian stok.
     */
    public function create(): View
    {
        $products = Product::orderBy('name')->get(['id', 'sku', 'name', 'stock']);
        $reasons = StockAdjustment::REASONS;

        return view('stock-adjustments.create', compact('products', 'reasons'));
    }

    /**
     * Simpan penyesuaian stok dan perbarui stok produk.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'mode' => ['required', Rule::in(['add', 'subtract', 'set'])],
            'qty' => ['required', 'integer', 'min:0', 'max:1000000'],
            'reason' => ['required', Rule::in(array_keys(StockAdjustment::REASONS))],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $error = DB::transaction(function () use ($request, $validated) {
            $product = Product::query()->whereKey($validated['product_id'])->lockForUpdate()->firstOrFail();
            $before = (int) $product->stock;
            $qty = (int) $validated['qty'];

            $after = match ($validated['mode']) {
                'add' => $before + $qty,
                'subtract' => $before - $qty,
                'set' => $qty,
            };

            if ($validated['mode'] === 'subtract' && $qty > $before) {
                return "Jumlah pengurangan melebihi stok saat ini ({$before}).";
            }

            if ($after === $before) {
                return 'Tidak ada perubahan stok. Isi jumlah yang berbeda dari stok sekarang.';
            }

            $product->update(['stock' => $after]);

            StockAdjustment::create([
                'product_id' => $product->id,
                'user_id' => $request->user()->id,
                'qty_before' => $before,
                'qty_change' => $after - $before,
                'qty_after' => $after,
                'reason' => $validated['reason'],
                'note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
            ]);

            return null;
        });

        if ($error) {
            throw ValidationException::withMessages(['qty' => $error]);
        }

        return redirect()->route('stock-adjustments.index')
            ->with('success', 'Stok produk berhasil disesuaikan.');
    }

    /**
     * Ekspor daftar produk dan stoknya ke CSV (bisa dipakai sebagai template impor).
     */
    public function export(): StreamedResponse
    {
        $products = Product::orderBy('name')->get(['sku', 'name', 'stock', 'stock_alert']);

        $filename = 'stok-produk-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($products) {
            $out = fopen('php://output', 'w');

            // BOM agar Excel membaca UTF-8 dengan benar.
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, ['sku', 'nama', 'stok', 'stok_minimum']);

            foreach ($products as $product) {
                fputcsv($out, [$product->sku, $product->name, $product->stock, $product->stock_alert]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Impor stok massal dari CSV (kolom sku & stok). Semua baris divalidasi
     * dulu; bila ada baris yang salah, tidak ada stok yang diubah.
     */
    public function import(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        $handle = fopen($validated['file']->getRealPath(), 'r');

        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'File CSV tidak dapat dibaca.']);
        }

        $header = fgetcsv($handle);

        if ($header === false) {
            fclose($handle);

            throw ValidationException::withMessages(['file' => 'File CSV kosong.']);
        }

        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
        $header = array_map(fn ($column) => strtolower(trim((string) $column)), $header);

        $skuIndex = array_search('sku', $header, true);
        $stockIndex = array_search('stok', $header, true);

        if ($skuIndex === false || $stockIndex === false) {
            fclose($handle);

            throw ValidationException::withMessages(['file' => 'Header CSV harus berisi kolom sku dan stok.']);
        }

        $rows = [];
        $errors = [];
        $line = 1;

        while (($data = fgetcsv($handle)) !== false) {
            $line++;

            if ($data === [null] || $data === []) {
                continue;
            }

            $sku = trim((string) ($data[$skuIndex] ?? ''));
            $stockRaw = trim((string) ($data[$stockIndex] ?? ''));

            if ($sku === '' && $stockRaw === '') {
                continue;
            }

            if ($sku === '') {
                $errors[] = "Baris {$line}: SKU kosong.";

                continue;
            }

            if (isset($rows[$sku])) {
                $errors[] = "Baris {$line}: SKU {$sku} duplikat di file.";

                continue;
            }

            if (! preg_match('/^\d+$/', $stockRaw) || (int) $stockRaw > 1000000) {
                $errors[] = "Baris {$line}: stok {$sku} harus bilangan bulat 0–1.000.000.";

                continue;
            }

            $rows[$sku] = ['line' => $line, 'stock' => (int) $stockRaw];
        }

        fclose($handle);

        if ($errors !== []) {
            throw ValidationException::withMessages(['file' => implode(' ', array_slice($errors, 0, 5))]);
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'File CSV tidak berisi data produk.']);
        }

        $knownSkus = Product::whereIn('sku', array_keys($rows))->pluck('sku')->flip();

        foreach ($rows as $sku => $row) {
            if (! $knownSkus->has($sku)) {
                $errors[] = "Baris {$row['line']}: SKU {$sku} tidak ditemukan.";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['file' => implode(' ', array_slice($errors, 0, 5))]);
        }

        $updated = 0;
        $skipped = 0;

        DB::transaction(function () use ($rows, $request, &$updated, &$skipped) {
            $products = Product::whereIn('sku', array_keys($rows))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('sku');

            foreach ($rows as $sku => $row) {
                $product = $products->get($sku);
                $before = (int) $product->stock;
                $after = $row['stock'];

                if ($after === $before) {
                    $skipped++;

                    continue;
                }

                $product->update(['stock' => $after]);

                StockAdjustment::create([
                    'product_id' => $product->id,
                    'user_id' => $request->user()->id,
                    'qty_before' => $before,
                    'qty_change' => $after - $before,
                    'qty_after' => $after,
                    'reason' => 'import',
                    'note' => 'Impor stok massal (baris '.$row['line'].')',
                ]);

                $updated++;
            }
        });

        return redirect()->route('stock-adjustments.index')
            ->with('success', "Impor stok selesai: {$updated} produk diperbarui, {$skipped} tidak berubah.");
    }
}
