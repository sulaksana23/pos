<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\DiningTable;
use App\Models\KitchenTicket;
use App\Models\OpenBill;
use App\Models\OpenBillItem;
use App\Models\Product;
use App\Models\Transaction;
use App\Services\KitchenTicketService;
use App\Services\ModifierResolver;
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
        private ModifierResolver $modifierResolver,
    ) {}

    /**
     * Simpan pesanan berjalan (belum dibayar) untuk meja/pelanggan.
     * Bila open_bill_id dikirim, isi pesanan yang ada diganti.
     */
    public function store(Request $request): JsonResponse
    {
        $tablesConfigured = DiningTable::query()->exists();

        $validated = $request->validate([
            'open_bill_id' => ['nullable', 'integer', 'exists:open_bills,id'],
            'order_type' => ['required', Rule::in(array_keys(Transaction::ORDER_TYPES))],
            'table_number' => $tablesConfigured
                ? ['nullable', 'required_if:order_type,dine_in', Rule::exists('dining_tables', 'number')->where('is_active', true)]
                : ['nullable', 'string', 'max:20'],
            'customer_name' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.discount' => ['nullable', 'integer', 'min:0'],
            'items.*.note' => ['nullable', 'string', 'max:255'],
            'items.*.modifier_ids' => ['nullable', 'array', 'max:20'],
            'items.*.modifier_ids.*' => ['integer'],
        ]);

        $products = Product::whereIn('id', collect($validated['items'])->pluck('product_id')->unique())
            ->with(['modifierGroups' => fn ($query) => $query->where('is_active', true)->with('modifiers')])
            ->get()
            ->keyBy('id');

        $resolvedModifiers = [];

        foreach ($validated['items'] as $index => $row) {
            $product = $products->get((int) $row['product_id']);
            $resolvedModifiers[$index] = $this->modifierResolver->resolve($product, $row['modifier_ids'] ?? null);
            $unitPrice = (int) $product->price + $resolvedModifiers[$index]['extra'];

            if ((int) ($row['discount'] ?? 0) > $unitPrice * (int) $row['qty']) {
                throw ValidationException::withMessages([
                    "items.$index.discount" => "Diskon item {$product->name} melebihi subtotal baris.",
                ]);
            }
        }

        $attempt = 0;

        while (true) {
            try {
                $bill = DB::transaction(function () use ($request, $validated, $products, $resolvedModifiers) {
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

                    foreach ($validated['items'] as $index => $row) {
                        $product = $products->get((int) $row['product_id']);

                        $bill->items()->create([
                            'product_id' => $product->id,
                            'product_name' => $product->name,
                            'product_category' => $product->category,
                            'price' => (int) $product->price + $resolvedModifiers[$index]['extra'],
                            'qty' => (int) $row['qty'],
                            'discount' => (int) ($row['discount'] ?? 0),
                            'note' => filled($row['note'] ?? null) ? trim($row['note']) : null,
                            'modifiers' => $resolvedModifiers[$index]['modifiers'],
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
     * Pindahkan pesanan terbuka ke meja lain.
     */
    public function move(Request $request, OpenBill $openBill): JsonResponse
    {
        $tablesConfigured = DiningTable::query()->exists();

        $validated = $request->validate([
            'table_number' => $tablesConfigured
                ? ['required', 'string', 'max:20', Rule::exists('dining_tables', 'number')->where('is_active', true)]
                : ['required', 'string', 'max:20'],
        ]);

        $target = trim($validated['table_number']);

        if ($target === (string) $openBill->table_number) {
            return response()->json(['open_bill' => $openBill->load('items')->toPayload()]);
        }

        $occupied = OpenBill::query()
            ->where('table_number', $target)
            ->whereKeyNot($openBill->id)
            ->exists();

        if ($occupied) {
            throw ValidationException::withMessages([
                'table_number' => "Meja {$target} sudah dipakai pesanan terbuka lain.",
            ]);
        }

        $openBill->update([
            'table_number' => $target,
            'order_type' => 'dine_in',
        ]);

        KitchenTicket::where('open_bill_id', $openBill->id)
            ->where('status', '!=', KitchenTicket::STATUS_COMPLETED)
            ->update(['table_number' => $target, 'order_type' => 'dine_in']);

        return response()->json(['open_bill' => $openBill->load('items')->toPayload()]);
    }

    /**
     * Gabungkan pesanan terbuka lain (sumber) ke pesanan ini (tujuan).
     * Item yang produk, harga, diskon, dan catatannya sama digabung qty-nya.
     */
    public function merge(Request $request, OpenBill $openBill): JsonResponse
    {
        $validated = $request->validate([
            'source_bill_id' => ['required', 'integer', Rule::exists('open_bills', 'id')],
        ]);

        $sourceId = (int) $validated['source_bill_id'];

        if ($sourceId === $openBill->id) {
            throw ValidationException::withMessages([
                'source_bill_id' => 'Pesanan tidak bisa digabung dengan dirinya sendiri.',
            ]);
        }

        $merged = DB::transaction(function () use ($openBill, $sourceId) {
            [$target, $source] = $this->lockPair($openBill->id, $sourceId);

            if (! $target || ! $source) {
                throw ValidationException::withMessages([
                    'source_bill_id' => 'Pesanan yang digabung sudah tidak tersedia.',
                ]);
            }

            $target->load('items');
            $source->load('items');

            foreach ($source->items as $item) {
                $existing = $target->items->first(fn (OpenBillItem $row) => (int) $row->product_id === (int) $item->product_id
                    && (int) $row->price === (int) $item->price
                    && (int) $row->discount === (int) $item->discount
                    && (string) $row->note === (string) $item->note
                    && $row->modifierIds() === $item->modifierIds());

                if ($existing) {
                    $existing->update([
                        'qty' => $existing->qty + $item->qty,
                        'discount' => $existing->discount + $item->discount,
                    ]);
                    $item->delete();
                } else {
                    $item->update(['open_bill_id' => $target->id]);
                }
            }

            // Pesanan sumber selesai: tiket dapurnya dihapus agar tidak dobel
            // di layar dapur, pesanan tujuan memakai tiketnya sendiri.
            KitchenTicket::where('open_bill_id', $source->id)->delete();
            $source->delete();

            return $target->fresh('items');
        });

        $this->kitchen->syncForOpenBill($merged);

        return response()->json([
            'open_bill' => $merged->fresh('items')->toPayload(),
            'removed_bill_id' => $sourceId,
        ]);
    }

    /**
     * Pisahkan sebagian item pesanan terbuka ke pesanan terbuka baru.
     * Tiket dapur tetap di pesanan asal agar dapur tidak memasak ulang.
     */
    public function split(Request $request, OpenBill $openBill): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.open_bill_item_id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
        ]);

        $attempt = 0;

        while (true) {
            try {
                [$original, $split] = DB::transaction(function () use ($openBill, $validated) {
                    $bill = OpenBill::query()->lockForUpdate()->findOrFail($openBill->id);
                    $bill->load('items');

                    $itemsById = $bill->items->keyBy('id');
                    $moves = [];

                    foreach ($validated['items'] as $index => $row) {
                        $itemId = (int) $row['open_bill_item_id'];
                        $item = $itemsById->get($itemId);

                        if (! $item) {
                            throw ValidationException::withMessages([
                                "items.$index.open_bill_item_id" => 'Item tidak ditemukan pada pesanan ini.',
                            ]);
                        }

                        $moves[$itemId] = ($moves[$itemId] ?? 0) + (int) $row['qty'];

                        if ($moves[$itemId] > $item->qty) {
                            throw ValidationException::withMessages([
                                "items.$index.qty" => "Jumlah pisah {$item->product_name} melebihi qty pesanan.",
                            ]);
                        }
                    }

                    $remainingQty = $bill->items->sum(fn (OpenBillItem $item) => $item->qty - ($moves[$item->id] ?? 0));

                    if ($remainingQty < 1) {
                        throw ValidationException::withMessages([
                            'items' => 'Sisakan minimal satu item di pesanan asal.',
                        ]);
                    }

                    $split = OpenBill::create([
                        'code' => OpenBill::nextCode(),
                        'order_type' => $bill->order_type,
                        'table_number' => $bill->table_number,
                        'customer_name' => $bill->customer_name,
                        'note' => $bill->note,
                        'user_id' => $bill->user_id,
                        'skip_kitchen_ticket' => true,
                    ]);

                    foreach ($moves as $itemId => $qtyToMove) {
                        $item = $itemsById->get($itemId);

                        if ($qtyToMove === $item->qty) {
                            $item->update(['open_bill_id' => $split->id]);

                            continue;
                        }

                        // Diskon nominal dibagi proporsional sesuai qty yang dipisah.
                        $discountMoved = (int) floor($item->discount * $qtyToMove / $item->qty);

                        $split->items()->create([
                            'product_id' => $item->product_id,
                            'product_name' => $item->product_name,
                            'product_category' => $item->product_category,
                            'price' => $item->price,
                            'qty' => $qtyToMove,
                            'discount' => $discountMoved,
                            'note' => $item->note,
                            'modifiers' => $item->modifiers,
                        ]);

                        $item->update([
                            'qty' => $item->qty - $qtyToMove,
                            'discount' => $item->discount - $discountMoved,
                        ]);
                    }

                    return [$bill->fresh('items'), $split->fresh('items')];
                });

                break;
            } catch (UniqueConstraintViolationException $exception) {
                if (++$attempt >= 5) {
                    throw $exception;
                }

                usleep(random_int(10_000, 50_000));
            }
        }

        return response()->json([
            'open_bill' => $original->toPayload(),
            'split_bill' => $split->toPayload(),
        ]);
    }

    /**
     * Kunci dua pesanan terbuka dengan urutan id agar terhindar dari deadlock.
     *
     * @return array{0: ?OpenBill, 1: ?OpenBill}
     */
    private function lockPair(int $firstId, int $secondId): array
    {
        $ids = [$firstId, $secondId];
        sort($ids);

        $locked = OpenBill::query()->whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');

        return [$locked->get($firstId), $locked->get($secondId)];
    }

    /**
     * Hapus pesanan terbuka (mis. pelanggan batal).
     */
    public function destroy(OpenBill $openBill): JsonResponse
    {
        ActivityLog::record('open_bill.delete', "Hapus pesanan terbuka {$openBill->code}", null, [
            'code' => $openBill->code,
            'table_number' => $openBill->table_number,
            'items' => $openBill->items()->get(['product_name', 'qty', 'price'])->toArray(),
        ]);

        KitchenTicket::where('open_bill_id', $openBill->id)->delete();
        $openBill->delete();

        return response()->json(['deleted' => true]);
    }
}
