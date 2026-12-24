<?php

namespace App\Http\Controllers;

use App\Models\DiningTable;
use App\Models\KitchenTicket;
use App\Models\ModifierGroup;
use App\Models\OpenBill;
use App\Models\Product;
use App\Services\KitchenTicketService;
use App\Services\ModifierResolver;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class SelfOrderController extends Controller
{
    public function __construct(
        private KitchenTicketService $kitchen,
        private ModifierResolver $modifierResolver,
    ) {}

    /**
     * Halaman pesan mandiri pelanggan untuk satu meja (akses lewat token QR).
     */
    public function show(string $token): View
    {
        $table = $this->resolveTable($token);

        $products = Product::query()
            ->where('is_active', true)
            ->with(['modifierGroups' => fn ($query) => $query->where('is_active', true)->with('modifiers')])
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'category', 'price', 'stock']);

        $existingBill = $this->latestQrBill($table);

        return view('self-order.show', [
            'table' => $table,
            'storeUrl' => route('self-order.store', $table->public_token),
            'statusUrl' => route('self-order.status', $table->public_token),
            'cancelUrl' => route('self-order.cancel', $table->public_token),
            'products' => $products->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'category' => $product->category,
                'price' => $product->price,
                'stock' => $product->stock,
                'modifier_groups' => $product->modifierGroups
                    ->map(fn (ModifierGroup $group) => $group->toPayload())
                    ->filter(fn (array $group) => $group['options'] !== [])
                    ->values(),
            ])->values(),
            'existingBill' => $existingBill ? $this->selfOrderPayload($existingBill) : null,
        ]);
    }

    /**
     * Status pesanan meja untuk polling halaman pesan mandiri.
     */
    public function status(string $token): JsonResponse
    {
        $table = $this->resolveTable($token);
        $bill = $this->latestQrBill($table);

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

        return response()->json([
            'open_bill' => $bill ? $this->selfOrderPayload($bill) : null,
            'paid' => $paid,
        ]);
    }

    /**
     * Terima pesanan pelanggan: dibuat sebagai pesanan terbuka (belum dibayar)
     * dan tiket dapurnya otomatis masuk antrian.
     */
    public function store(Request $request, string $token): JsonResponse
    {
        $table = $this->resolveTable($token);

        $validated = $request->validate([
            'customer_name' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.note' => ['nullable', 'string', 'max:255'],
            'items.*.modifier_ids' => ['nullable', 'array', 'max:20'],
            'items.*.modifier_ids.*' => ['integer'],
        ]);

        // Baris dengan produk, catatan & pilihan modifier sama digabung.
        $lines = [];

        foreach ($validated['items'] as $item) {
            $note = filled($item['note'] ?? null) ? trim((string) $item['note']) : null;
            $modifierKey = ModifierResolver::key($item['modifier_ids'] ?? null);
            $key = $item['product_id'].'|'.($note ?? '').'|'.$modifierKey;
            $lines[$key] ??= [
                'product_id' => (int) $item['product_id'],
                'qty' => 0,
                'note' => $note,
                'modifier_ids' => $modifierKey === '' ? [] : array_map('intval', explode(',', $modifierKey)),
            ];
            $lines[$key]['qty'] += (int) $item['qty'];
        }

        $lines = array_values($lines);

        $products = Product::query()
            ->whereIn('id', collect($lines)->pluck('product_id')->unique())
            ->with(['modifierGroups' => fn ($query) => $query->where('is_active', true)->with('modifiers')])
            ->get()
            ->keyBy('id');

        foreach ($lines as $index => $line) {
            $product = $products->get($line['product_id']);

            if (! $product || ! $product->is_active) {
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

        $attempt = 0;

        while (true) {
            try {
                $bill = DB::transaction(function () use ($table, $validated, $lines) {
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

                    foreach ($lines as $line) {
                        $product = $line['product'];

                        $existing = $bill->items->first(fn ($item) => (int) $item->product_id === $product->id
                            && (int) $item->discount === 0
                            && (string) $item->note === (string) $line['note']
                            && $item->modifierIds() === $line['modifier_ids']);

                        $qtyInBill = $existing ? $existing->qty : 0;

                        if ($qtyInBill + $line['qty'] > $product->stock) {
                            throw ValidationException::withMessages([
                                'items' => "Stok {$product->name} tidak cukup (tersisa {$product->stock}).",
                            ]);
                        }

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

                break;
            } catch (UniqueConstraintViolationException $exception) {
                if (++$attempt >= 5) {
                    throw $exception;
                }

                usleep(random_int(10_000, 50_000));
            }
        }

        $this->kitchen->syncForOpenBill($bill);

        return response()->json([
            'open_bill' => $this->selfOrderPayload($bill->fresh('items')),
            'message' => 'Pesanan terkirim ke dapur. Pantau statusnya di halaman ini.',
        ]);
    }

    /**
     * Pelanggan membatalkan pesanannya sendiri selama masih menunggu antrian dapur.
     */
    public function cancel(string $token): JsonResponse
    {
        $table = $this->resolveTable($token);
        $bill = $this->latestQrBill($table);

        if (! $bill) {
            return response()->json([
                'message' => 'Tidak ada pesanan aktif untuk dibatalkan.',
            ], 422);
        }

        return DB::transaction(function () use ($bill) {
            $locked = OpenBill::query()->lockForUpdate()->find($bill->id);

            if (! $locked) {
                return response()->json([
                    'message' => 'Tidak ada pesanan aktif untuk dibatalkan.',
                ], 422);
            }

            $ticket = KitchenTicket::query()
                ->where('open_bill_id', $locked->id)
                ->latest('id')
                ->first();

            if ($ticket && $ticket->status !== KitchenTicket::STATUS_PENDING) {
                return response()->json([
                    'message' => 'Pesanan sedang disiapkan dapur dan tidak bisa dibatalkan. Silakan hubungi kasir.',
                ], 422);
            }

            KitchenTicket::where('open_bill_id', $locked->id)->delete();
            $locked->delete();

            return response()->json([
                'open_bill' => null,
                'message' => 'Pesanan berhasil dibatalkan.',
            ]);
        });
    }

    /**
     * Pesanan QR terbaru untuk meja ini (belum dibayar).
     */
    private function latestQrBill(DiningTable $table): ?OpenBill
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
    private function selfOrderPayload(OpenBill $bill): array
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

        return array_merge($bill->toPayload(), $this->statusFor($ticket), [
            'queue_ahead' => $queueAhead,
            'timeline' => [
                [
                    'key' => 'accepted',
                    'label' => 'Diterima',
                    'description' => 'Pesanan masuk ke dapur',
                    'at' => $bill->created_at?->format('H:i'),
                    'done' => true,
                ],
                [
                    'key' => 'preparing',
                    'label' => 'Disiapkan',
                    'description' => 'Dapur mulai menyiapkan pesanan',
                    'at' => $started ? $ticket->started_at?->format('H:i') : null,
                    'done' => $started,
                ],
                [
                    'key' => 'ready',
                    'label' => 'Siap',
                    'description' => 'Siap diantar ke meja',
                    'at' => $ready ? $ticket->ready_at?->format('H:i') : null,
                    'done' => $ready,
                ],
                [
                    'key' => 'served',
                    'label' => 'Disajikan',
                    'description' => 'Sudah disajikan di meja',
                    'at' => $served ? $ticket->completed_at?->format('H:i') : null,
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
        $time = $ticket?->updated_at?->format('H:i');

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

    /**
     * Cari meja aktif dari token QR; token salah atau meja nonaktif -> 404.
     */
    private function resolveTable(string $token): DiningTable
    {
        $table = DiningTable::query()->where('public_token', $token)->first();

        if (! $table || ! $table->is_active) {
            abort(404);
        }

        return $table;
    }
}
