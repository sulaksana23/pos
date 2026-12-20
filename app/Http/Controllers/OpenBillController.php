<?php

namespace App\Http\Controllers;

use App\Models\KitchenTicket;
use App\Models\OpenBill;
use App\Models\Product;
use App\Models\Transaction;
use App\Services\KitchenTicketService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OpenBillController extends Controller
{
    public function __construct(
        private KitchenTicketService $kitchen,
    ) {}

    /**
     * Simpan pesanan berjalan (belum dibayar) untuk meja/pelanggan.
     * Bila open_bill_id dikirim, isi pesanan yang ada diganti.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'open_bill_id' => ['nullable', 'integer', 'exists:open_bills,id'],
            'order_type' => ['required', Rule::in(array_keys(Transaction::ORDER_TYPES))],
            'table_number' => ['nullable', 'string', 'max:20'],
            'customer_name' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.discount' => ['nullable', 'integer', 'min:0'],
            'items.*.note' => ['nullable', 'string', 'max:255'],
        ]);

        $products = Product::whereIn('id', collect($validated['items'])->pluck('product_id')->unique())
            ->get()
            ->keyBy('id');

        foreach ($validated['items'] as $index => $row) {
            $product = $products->get((int) $row['product_id']);

            if ((int) ($row['discount'] ?? 0) > $product->price * (int) $row['qty']) {
                throw ValidationException::withMessages([
                    "items.$index.discount" => "Diskon item {$product->name} melebihi subtotal baris.",
                ]);
            }
        }

        $attempt = 0;

        while (true) {
            try {
                $bill = DB::transaction(function () use ($request, $validated, $products) {
                    $bill = ! empty($validated['open_bill_id'])
                        ? OpenBill::query()->lockForUpdate()->findOrFail($validated['open_bill_id'])
                        : new OpenBill(['code' => OpenBill::nextCode()]);

                    $bill->fill([
                        'order_type' => $validated['order_type'],
                        'table_number' => filled($validated['table_number'] ?? null) ? trim($validated['table_number']) : null,
                        'customer_name' => filled($validated['customer_name'] ?? null) ? trim($validated['customer_name']) : null,
                        'note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
                        'user_id' => $bill->user_id ?? $request->user()->id,
                    ])->save();

                    $bill->items()->delete();

                    foreach ($validated['items'] as $row) {
                        $product = $products->get((int) $row['product_id']);

                        $bill->items()->create([
                            'product_id' => $product->id,
                            'product_name' => $product->name,
                            'product_category' => $product->category,
                            'price' => $product->price,
                            'qty' => (int) $row['qty'],
                            'discount' => (int) ($row['discount'] ?? 0),
                            'note' => filled($row['note'] ?? null) ? trim($row['note']) : null,
                        ]);
                    }

                    return $bill->load('items');
                });

                break;
            } catch (UniqueConstraintViolationException $exception) {
                if (++$attempt >= 5) {
                    throw $exception;
                }

                usleep(random_int(10_000, 50_000));
            }
        }

        $this->kitchen->syncForOpenBill($bill);

        return response()->json(['open_bill' => $bill->toPayload()]);
    }

    /**
     * Hapus pesanan terbuka (mis. pelanggan batal).
     */
    public function destroy(OpenBill $openBill): JsonResponse
    {
        KitchenTicket::where('open_bill_id', $openBill->id)->delete();
        $openBill->delete();

        return response()->json(['deleted' => true]);
    }
}
