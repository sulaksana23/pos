<?php

namespace App\Http\Controllers;

use App\Http\Requests\SelfOrder\StoreSelfOrderRequest;
use App\Models\Branch;
use App\Models\Concerns\BranchScope;
use App\Models\DiningTable;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Services\QrisService;
use App\Services\RecipeService;
use App\Services\SelfOrderPaymentService;
use App\Services\SelfOrderService;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class SelfOrderController extends Controller
{
    public function __construct(private SelfOrderService $selfOrders, private StockService $stock, private RecipeService $recipes) {}

    /**
     * Halaman pesan mandiri pelanggan untuk satu meja (akses lewat token QR).
     */
    public function show(string $token): View
    {
        $table = $this->resolveTable($token);

        $products = $this->recipes->portions($this->stock->localize(Product::query()
            ->forSale()
            ->with(['modifierGroups' => fn ($query) => $query->where('is_active', true)->with('modifiers')])
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'category', 'image', 'price', 'stock'])));

        $existingBill = $this->selfOrders->latestQrBill($table);

        return view('self-order.show', [
            'table' => $table,
            'storeUrl' => route('self-order.store', $table->public_token),
            'statusUrl' => route('self-order.status', $table->public_token),
            'cancelUrl' => route('self-order.cancel', $table->public_token),
            'payUrl' => app(QrisService::class)->enabled() ? route('self-order.pay', $table->public_token) : null,
            'products' => $products->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'category' => $product->category,
                'image' => $product->image,
                'price' => $product->price,
                'stock' => $product->stock,
                'modifier_groups' => $product->modifierGroups
                    ->map(fn (ModifierGroup $group) => $group->toPayload())
                    ->filter(fn (array $group) => $group['options'] !== [])
                    ->values(),
            ])->values(),
            'existingBill' => $existingBill ? $this->selfOrders->selfOrderPayload($existingBill) : null,
        ]);
    }

    /**
     * Status pesanan meja untuk polling halaman pesan mandiri.
     */
    public function status(string $token): JsonResponse
    {
        return response()->json($this->selfOrders->statusPayload($this->resolveTable($token)));
    }

    /**
     * Terima pesanan pelanggan: dibuat sebagai pesanan terbuka (belum dibayar)
     * dan tiket dapurnya otomatis masuk antrian.
     */
    public function store(StoreSelfOrderRequest $request, string $token): JsonResponse
    {
        $table = $this->resolveTable($token);

        $bill = $this->selfOrders->place($table, $request->validated(), $request->cartLines());

        return response()->json([
            'open_bill' => $this->selfOrders->selfOrderPayload($bill),
            'message' => 'Pesanan terkirim ke dapur. Pantau statusnya di halaman ini.',
        ]);
    }

    /**
     * Pelanggan membatalkan pesanannya sendiri selama masih menunggu antrian dapur.
     */
    public function cancel(string $token): JsonResponse
    {
        $error = $this->selfOrders->cancel($this->resolveTable($token));

        if ($error !== null) {
            return response()->json(['message' => $error], 422);
        }

        return response()->json([
            'open_bill' => null,
            'message' => 'Pesanan berhasil dibatalkan.',
        ]);
    }

    /**
     * Pelanggan meminta kode QRIS untuk melunasi pesanan mejanya.
     */
    public function pay(string $token, SelfOrderPaymentService $payments): JsonResponse
    {
        $bill = $this->selfOrders->latestQrBill($this->resolveTable($token));

        if (! $bill) {
            return response()->json(['message' => 'Tidak ada pesanan yang perlu dibayar.'], 422);
        }

        $payments->charge($bill);

        return response()->json(['open_bill' => $this->selfOrders->selfOrderPayload($bill)]);
    }

    /**
     * Cari meja aktif dari token QR; token salah atau meja nonaktif -> 404.
     */
    private function resolveTable(string $token): DiningTable
    {
        $table = DiningTable::withoutGlobalScope(BranchScope::class)->where('public_token', $token)->first();

        if (! $table || ! $table->is_active) {
            abort(404);
        }

        Branch::enter((int) $table->branch_id);
        abort_unless(Branch::servesTables(), 404);

        return $table;
    }
}
