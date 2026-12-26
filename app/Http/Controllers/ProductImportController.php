<?php

namespace App\Http\Controllers;

use App\Http\Requests\Product\ImportProductRequest;
use App\Models\Product;
use App\Services\ProductImportService;
use App\Services\StockService;
use App\Support\StoreClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductImportController extends Controller
{
    /**
     * Form impor beserta penjelasan kolomnya.
     */
    public function create(): View
    {
        return view('products.import', ['count' => Product::count()]);
    }

    public function store(ImportProductRequest $request, ProductImportService $products): RedirectResponse
    {
        $result = $products->import($request->validated('file'));

        return redirect()->route('products.index')
            ->with('success', "Impor selesai: {$result['created']} produk baru, {$result['updated']} diperbarui.");
    }

    /**
     * Semua produk dalam bentuk yang dibaca impor. Memakai titik koma, pemisah kolom Excel
     * berbahasa Indonesia.
     */
    public function export(StockService $stock): StreamedResponse
    {
        $products = Product::orderBy('name')->get();

        return response()->streamDownload(function () use ($products, $stock) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ProductImportService::COLUMNS, ';', '"', '');

            foreach ($products as $product) {
                fputcsv($out, [
                    $product->sku,
                    $product->name,
                    $product->category,
                    $product->barcode,
                    $product->price,
                    $product->cost,
                    $product->wholesale_min_qty,
                    $product->wholesale_price,
                    $stock->here($product),
                    $product->stock_alert,
                ], ';', '"', '');
            }

            fclose($out);
        }, 'produk-'.StoreClock::now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
