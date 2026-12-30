<?php

namespace App\Services;

use App\Events\KitchenTicketsChanged;
use App\Models\ActivityLog;
use App\Models\KitchenTicket;
use App\Models\OpenBill;
use App\Models\OpenBillItem;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\User;
use App\Support\Money;
use App\Support\RetryOnDuplicate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OpenBillService
{
    public function __construct(
        private KitchenTicketService $kitchen,
        private ModifierResolver $modifierResolver,
        private StockService $stock,
        private RecipeService $recipes,
        private SelfOrderPaymentService $payments,
    ) {}

    /**
     * Simpan pesanan berjalan (belum dibayar) untuk meja/pelanggan.
     * Bila open_bill_id dikirim, isi pesanan yang ada diganti.
     *
     * @param  array{open_bill_id?: ?int, order_type: string, table_number?: ?string, customer_name?: ?string, customer_id?: ?int, note?: ?string, items: array<int, array{product_id: int|string, qty: int|string, discount?: int|string|null, note?: ?string, modifier_ids?: ?array<int, int>, unit_id?: int|string|null}>}  $validated
     */
    public function save(array $validated, User $user): OpenBill
    {
        $products = Product::whereIn('id', collect($validated['items'])->pluck('product_id')->unique())
            ->with(['modifierGroups' => fn ($query) => $query->where('is_active', true)->with('modifiers')])
            ->get()
            ->keyBy('id');
        $this->recipes->portions($this->stock->localize($products));

        $units = ProductUnit::forLines($validated['items']);

        // Stok dan harga grosir dihitung dari jumlah biji produk di semua baris.
        $orderedQty = collect($validated['items'])
            ->groupBy('product_id')
            ->map(fn ($rows) => (int) $rows->sum(
                fn (array $row) => (int) $row['qty'] * ($units->get((int) ($row['unit_id'] ?? 0))->qty ?? 1)
            ))
            ->all();
        $prepared = [];

        foreach ($validated['items'] as $index => $row) {
            $product = $products->get((int) $row['product_id']);
            $unit = $units->get((int) ($row['unit_id'] ?? 0));

            if (! $product->is_active || $product->is_ingredient) {
                throw ValidationException::withMessages(['items' => "{$product->name} sudah tidak dijual."]);
            }

            if ($orderedQty[$product->id] > $product->stock) {
                throw ValidationException::withMessages(['items' => "Stok {$product->name} tidak cukup (tersisa {$product->stock})."]);
            }

            $resolved = $this->modifierResolver->resolve($product, $row['modifier_ids'] ?? null, $unit === null);
            $unitPrice = ($unit->price ?? $product->priceFor($orderedQty[$product->id])) + $resolved['extra'];

            if ((int) ($row['discount'] ?? 0) > $unitPrice * (int) $row['qty']) {
                throw ValidationException::withMessages([
                    "items.$index.discount" => "Diskon item {$product->name} melebihi subtotal baris.",
                ]);
            }

            $prepared[] = [
                'product_id' => $product->id,
                'product_name' => $unit?->nameOn($product->name) ?? $product->name,
                'product_category' => $product->category,
                'price' => $unitPrice,
                'qty' => (int) $row['qty'],
                'discount' => (int) ($row['discount'] ?? 0),
                'note' => filled($row['note'] ?? null) ? trim($row['note']) : null,
                'modifiers' => $resolved['modifiers'],
                'unit_id' => $unit?->id,
                'unit_qty' => $unit->qty ?? 1,
            ];
        }

        // Kode QRIS yang ditampilkan di meja tidak lagi sesuai dengan totalnya.
        if ($current = OpenBill::query()->find($validated['open_bill_id'] ?? null)) {
            $this->payments->close($current);
        }

        $bill = RetryOnDuplicate::transaction(function () use ($user, $validated, $prepared) {
            $bill = ! empty($validated['open_bill_id'])
                ? OpenBill::query()->lockForUpdate()->findOrFail($validated['open_bill_id'])
                : new OpenBill(['code' => OpenBill::nextCode()]);

            $bill->fill([
                'order_type' => $validated['order_type'],
                'table_number' => filled($validated['table_number'] ?? null) ? trim($validated['table_number']) : null,
                'customer_name' => filled($validated['customer_name'] ?? null) ? trim($validated['customer_name']) : null,
                'customer_id' => $validated['customer_id'] ?? null,
                'note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
                'user_id' => $bill->user_id ?? $user->id,
            ])->save();

            $bill->items()->delete();

            $bill->items()->createMany($prepared);

            return $bill->load('items');
        });

        $this->kitchen->syncForOpenBill($bill);

        return $bill;
    }

    /**
     * Pindahkan pesanan terbuka ke meja lain, termasuk tiket dapur yang belum selesai.
     */
    public function move(OpenBill $openBill, string $tableNumber): OpenBill
    {
        $target = trim($tableNumber);

        if ($target === (string) $openBill->table_number) {
            return $openBill->load('items');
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

        KitchenTicketsChanged::notify('updated', [], $target);

        return $openBill->load('items');
    }

    /**
     * Gabungkan pesanan terbuka lain (sumber) ke pesanan ini (tujuan).
     * Item yang produk, satuan, harga, diskon, dan catatannya sama digabung qty-nya.
     */
    public function merge(OpenBill $openBill, int $sourceId): OpenBill
    {
        if ($sourceId === $openBill->id) {
            throw ValidationException::withMessages([
                'source_bill_id' => 'Pesanan tidak bisa digabung dengan dirinya sendiri.',
            ]);
        }

        foreach (OpenBill::query()->whereKey([$openBill->id, $sourceId])->get() as $bill) {
            $this->payments->closeOrFail($bill);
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
                    && $row->unit_id === $item->unit_id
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
            $target->update(['customer_id' => $target->customer_id ?? $source->customer_id]);
            $source->delete();

            KitchenTicketsChanged::notify('deleted', [], $source->table_number);

            return $target->fresh('items');
        });

        $this->kitchen->syncForOpenBill($merged);

        return $merged->fresh('items');
    }

    /**
     * Pisahkan sebagian item pesanan terbuka ke pesanan terbuka baru.
     * Tiket dapur tetap di pesanan asal agar dapur tidak memasak ulang.
     *
     * @param  array<int, array{open_bill_item_id: int|string, qty: int|string}>  $items
     * @return array{0: OpenBill, 1: OpenBill} pesanan asal dan pesanan hasil pisah
     */
    public function split(OpenBill $openBill, array $items): array
    {
        $this->payments->closeOrFail($openBill);

        return RetryOnDuplicate::transaction(function () use ($openBill, $items) {
            $bill = OpenBill::query()->lockForUpdate()->findOrFail($openBill->id);
            $bill->load('items');

            $itemsById = $bill->items->keyBy('id');
            $moves = [];

            foreach ($items as $index => $row) {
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
                'customer_id' => $bill->customer_id,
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
                    'unit_id' => $item->unit_id,
                    'unit_qty' => $item->unit_qty,
                ]);

                $item->update([
                    'qty' => $item->qty - $qtyToMove,
                    'discount' => $item->discount - $discountMoved,
                ]);
            }

            return [$bill->fresh('items'), $split->fresh('items')];
        });
    }

    /**
     * Hapus pesanan terbuka (mis. pelanggan batal) beserta tiket dapurnya, tercatat di log aktivitas.
     */
    public function delete(OpenBill $openBill): void
    {
        $paid = $this->payments->close($openBill);
        $refund = $paid ? '. QRIS '.Money::rupiah($paid->amount).' yang sudah dibayar harus dikembalikan ke pelanggan' : '';

        ActivityLog::record('open_bill.delete', "Hapus pesanan terbuka {$openBill->code}{$refund}", null, [
            'code' => $openBill->code,
            'table_number' => $openBill->table_number,
            'items' => $openBill->items()->get(['product_name', 'qty', 'price'])->toArray(),
        ]);

        KitchenTicket::where('open_bill_id', $openBill->id)->delete();
        $openBill->delete();

        KitchenTicketsChanged::notify('deleted', [], $openBill->table_number);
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
}
