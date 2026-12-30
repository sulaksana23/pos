<?php

namespace App\Services;

use App\Events\KitchenTicketsChanged;
use App\Models\DiningTable;
use App\Models\KitchenTicket;
use App\Models\OpenBill;
use App\Models\Product;
use App\Support\RetryOnDuplicate;
use App\Support\StoreClock;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class SelfOrderService
{
    public function __construct(
        private KitchenTicketService $kitchen,
        private ModifierResolver $modifierResolver,
        private StockService $stock,
        private RecipeService $recipes,
        private SelfOrderPaymentService $payments,
    ) {}

    /**
     * Terima pesanan pelanggan: digabung ke pesanan terbuka QR meja (atau dibuat baru)
     * dan tiket dapurnya otomatis masuk antrian.
     *
     * @param  array{customer_name?: ?string, note?: ?string}  $validated
     * @param  array<int, array{product_id: int, qty: int, note: ?string, modifier_ids: array<int, int>}>  $lines
     */
    public function place(DiningTable $table, array $validated, array $lines): OpenBill
    {
        $products = Product::query()
            ->whereIn('id', collect($lines)->pluck('product_id')->unique())
            ->with(['modifierGroups' => fn ($query) => $query->where('is_active', true)->with('modifiers')])
            ->get()
            ->keyBy('id');
        $this->recipes->portions($this->stock->localize($products));

        foreach ($lines as $index => $line) {
            $product = $products->get($line['product_id']);

            if (! $product || ! $product->is_active || $product->is_ingredient) {
                throw ValidationException::withMessages([
                    'items' => 'Ada produk yang sudah tidak tersedia. Muat ulang halaman lalu coba lagi.',
                ]);
            }

            if ($product->stock < $line['qty']) {
                throw ValidationException::withMessages([
                    'items' => "Stok {$product->name} tidak cukup (tersisa {$product->stock}).",
                ]);
            }

            try {
                $resolved = $this->modifierResolver->resolve($product, $line['modifier_ids']);
            } catch (HttpExceptionInterface $exception) {
                throw ValidationException::withMessages(['items' => $exception->getMessage()]);
            }

            $lines[$index]['product'] = $product;
            $lines[$index]['price'] = (int) $product->price + $resolved['extra'];
            $lines[$index]['modifiers'] = $resolved['modifiers'];
        }

        // Kode lama tidak lagi sesuai dengan totalnya.
        if ($current = $this->latestQrBill($table)) {
            $this->payments->close($current);
        }

        $bill = RetryOnDuplicate::transaction(function () use ($table, $validated, $lines) {
            $bill = OpenBill::query()
                ->where('table_number', $table->number)
                ->where('source', OpenBill::SOURCE_QR)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $bill) {
                $bill = OpenBill::create([
                    'code' => OpenBill::nextCode(),
                    'order_type' => 'dine_in',
                    'table_number' => $table->number,
                    'customer_name' => filled($validated['customer_name'] ?? null) ? trim((string) $validated['customer_name']) : null,
                    'note' => filled($validated['note'] ?? null) ? trim((string) $validated['note']) : null,
                    'source' => OpenBill::SOURCE_QR,
                    'user_id' => null,
                ]);
            } else {
                $updates = [];

                if (filled($validated['customer_name'] ?? null)) {
                    $updates['customer_name'] = trim((string) $validated['customer_name']);
                }

                if (filled($validated['note'] ?? null)) {
                    $updates['note'] = trim((string) $validated['note']);
                }

                if ($updates !== []) {
                    $bill->update($updates);
                }
            }

            $bill->load('items');

            foreach (collect($lines)->groupBy('product_id') as $sameProduct) {
                $product = $sameProduct->first()['product'];
                $inBill = (int) $bill->items->where('product_id', $product->id)->sum(fn ($item) => $item->qty * $item->unit_qty);

                if ($inBill + (int) $sameProduct->sum('qty') > $product->stock) {
                    throw ValidationException::withMessages([
                        'items' => "Stok {$product->name} tidak cukup (tersisa {$product->stock}).",
                    ]);
                }
            }

            foreach ($lines as $line) {
                $product = $line['product'];

                $existing = $bill->items->first(fn ($item) => (int) $item->product_id === $product->id
                    && $item->unit_id === null
                    && (int) $item->discount === 0
                    && (string) $item->note === (string) $line['note']
                    && $item->modifierIds() === $line['modifier_ids']);

                if ($existing) {
                    $existing->update(['qty' => $existing->qty + $line['qty']]);
                } else {
                    $bill->items()->create([
                        'product_id' => $product->id,
                        'product_name' => $product->name,
                        'product_category' => $product->category,
                        'price' => $line['price'],
                        'qty' => $line['qty'],
                        'discount' => 0,
                        'note' => $line['note'],
                        'modifiers' => $line['modifiers'],
                    ]);
                }
            }

            return $bill->load('items');
        });

        $this->kitchen->syncForOpenBill($bill);

        return $bill->fresh('items');
    }

    /**
     * Batalkan pesanan QR meja selama tiket dapurnya masih menunggu antrian.
     *
     * @return ?string pesan kesalahan bila tidak bisa dibatalkan, null bila berhasil
     */
    public function cancel(DiningTable $table): ?string
    {
        $bill = $this->latestQrBill($table);

        if (! $bill) {
            return 'Tidak ada pesanan aktif untuk dibatalkan.';
        }

        $this->payments->closeOrFail($bill);

        return DB::transaction(function () use ($bill) {
            $locked = OpenBill::query()->lockForUpdate()->find($bill->id);

            if (! $locked) {
                return 'Tidak ada pesanan aktif untuk dibatalkan.';
            }

            $ticket = KitchenTicket::query()
                ->where('open_bill_id', $locked->id)
                ->latest('id')
                ->first();

            if ($ticket && $ticket->status !== KitchenTicket::STATUS_PENDING) {
                return 'Pesanan sedang disiapkan dapur dan tidak bisa dibatalkan. Silakan hubungi kasir.';
            }

            KitchenTicket::where('open_bill_id', $locked->id)->delete();
            $locked->delete();

            KitchenTicketsChanged::notify('deleted', [], $locked->table_number);

            return null;
        });
    }

    /**
     * Payload status meja untuk polling halaman pesan mandiri.
     *
     * @return array{open_bill: ?array<string, mixed>, paid: bool}
     */
    public function statusPayload(DiningTable $table): array
    {
        $bill = $this->latestQrBill($table);

        if ($bill) {
            $this->payments->sync($bill);
            $bill = $this->latestQrBill($table);
        }

        $paid = false;

        if (! $bill) {
            // Pesanan QR sudah dilunasi kasir bila tiket dapurnya tertaut
            // ke transaksi dalam satu jam terakhir.
            $paid = KitchenTicket::query()
                ->where('table_number', $table->number)
                ->whereNotNull('transaction_id')
                ->where('updated_at', '>=', now()->subHour())
                ->exists();
        }

        return [
            'open_bill' => $bill ? $this->selfOrderPayload($bill) : null,
            'paid' => $paid,
        ];
    }

    /**
     * Pesanan QR terbaru untuk meja ini (belum dibayar).
     */
    public function latestQrBill(DiningTable $table): ?OpenBill
    {
        return OpenBill::query()
            ->with('items')
            ->where('table_number', $table->number)
            ->where('source', OpenBill::SOURCE_QR)
            ->latest('id')
            ->first();
    }

    /**
     * Payload pesanan untuk halaman pelanggan, dilengkapi status dapur.
     *
     * @return array<string, mixed>
     */
    public function selfOrderPayload(OpenBill $bill): array
    {
        $ticket = KitchenTicket::query()
            ->where('open_bill_id', $bill->id)
            ->latest('id')
            ->first();

        $started = $ticket && in_array($ticket->status, [
            KitchenTicket::STATUS_COOKING,
            KitchenTicket::STATUS_READY,
            KitchenTicket::STATUS_COMPLETED,
        ], true);

        $ready = $ticket && in_array($ticket->status, [
            KitchenTicket::STATUS_READY,
            KitchenTicket::STATUS_COMPLETED,
        ], true);

        $served = $ticket?->status === KitchenTicket::STATUS_COMPLETED;

        $queueAhead = 0;

        if ($ticket && $ticket->status === KitchenTicket::STATUS_PENDING) {
            $queueAhead = KitchenTicket::query()
                ->where('status', KitchenTicket::STATUS_PENDING)
                ->where('id', '<', $ticket->id)
                ->count();
        }

        return array_merge(Arr::except($bill->toPayload(), ['customer', 'qris_paid']), $this->statusFor($ticket), [
            'queue_ahead' => $queueAhead,
            'payment' => $this->payments->payload($bill),
            'timeline' => [
                [
                    'key' => 'accepted',
                    'label' => 'Diterima',
                    'description' => 'Pesanan masuk ke dapur',
                    'at' => StoreClock::format($bill->created_at, 'H:i'),
                    'done' => true,
                ],
                [
                    'key' => 'preparing',
                    'label' => 'Disiapkan',
                    'description' => 'Dapur mulai menyiapkan pesanan',
                    'at' => $started ? StoreClock::format($ticket->started_at, 'H:i') : null,
                    'done' => $started,
                ],
                [
                    'key' => 'ready',
                    'label' => 'Siap',
                    'description' => 'Siap diantar ke meja',
                    'at' => $ready ? StoreClock::format($ticket->ready_at, 'H:i') : null,
                    'done' => $ready,
                ],
                [
                    'key' => 'served',
                    'label' => 'Disajikan',
                    'description' => 'Sudah disajikan di meja',
                    'at' => $served ? StoreClock::format($ticket->completed_at, 'H:i') : null,
                    'done' => $served,
                ],
            ],
        ]);
    }

    /**
     * Terjemahkan status tiket dapur menjadi bahasa pelanggan.
     *
     * @return array{status_key: string, status_label: string, status_hint: string, status_step: int, status_time: ?string}
     */
    private function statusFor(?KitchenTicket $ticket): array
    {
        $time = StoreClock::format($ticket?->updated_at, 'H:i');

        return match ($ticket?->status) {
            KitchenTicket::STATUS_COOKING => [
                'status_key' => 'cooking',
                'status_label' => 'Sedang disiapkan',
                'status_hint' => 'Dapur sedang menyiapkan pesananmu. Mohon tunggu sebentar.',
                'status_step' => 2,
                'status_time' => $time,
            ],
            KitchenTicket::STATUS_READY => [
                'status_key' => 'ready',
                'status_label' => 'Siap disajikan',
                'status_hint' => 'Pesanan sudah matang dan segera diantar ke meja.',
                'status_step' => 3,
                'status_time' => $time,
            ],
            KitchenTicket::STATUS_COMPLETED => [
                'status_key' => 'completed',
                'status_label' => 'Sudah disajikan',
                'status_hint' => 'Pesanan sudah disajikan. Selamat menikmati!',
                'status_step' => 3,
                'status_time' => $time,
            ],
            default => [
                'status_key' => 'pending',
                'status_label' => 'Menunggu diproses',
                'status_hint' => 'Pesanan sudah diterima dan menunggu antrian dapur.',
                'status_step' => 1,
                'status_time' => $time,
            ],
        };
    }
}
