<?php

namespace App\Services;

use App\Models\Concerns\BranchScope;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\Voucher;
use App\Support\RetryOnDuplicate;
use App\Support\StoreClock;
use Illuminate\Support\Facades\DB;

class SaleService
{
    public function __construct(private ModifierResolver $modifiers, private StockService $stock) {}

    /**
     * Buat transaksi penjualan dalam transaksi database baru, dengan retry
     * bila nomor struk bentrok karena transaksi bersamaan.
     *
     * @param  array<int, array{product_id: int, qty: int, discount: int, note?: ?string}>  $lines
     * @param  array<int, array{method: string, amount: int}>|null  $payments
     * @param  array{order_type?: string, table_number?: ?string, customer_name?: ?string, order_note?: ?string, customer_id?: ?int, redeem_points?: int, voucher_code?: ?string}  $order
     */
    public function createWithRetry(
        array $lines,
        int $cashInput,
        int $userId,
        string $paymentMethod = 'cash',
        int $discount = 0,
        float $taxRate = 0.0,
        ?array $payments = null,
        ?int $exchangeOfTransactionId = null,
        array $order = [],
    ): Transaction {
        return RetryOnDuplicate::transaction(fn () => $this->create(
            $lines,
            $cashInput,
            $userId,
            $paymentMethod,
            $discount,
            $taxRate,
            $payments,
            $exchangeOfTransactionId,
            $order,
        ));
    }

    /**
     * Buat transaksi dan potong stok. Harus dipanggil di dalam DB::transaction.
     *
     * @param  array<int, array{product_id: int, qty: int, discount: int, note?: ?string, modifier_ids?: ?array<int, int>, enforce_required_modifiers?: bool}>  $lines  baris item (produk sama dengan catatan berbeda tetap baris terpisah)
     * @param  array<int, array{method: string, amount: int}>|null  $payments
     * @param  array{order_type?: string, table_number?: ?string, customer_name?: ?string, order_note?: ?string, customer_id?: ?int, redeem_points?: int, voucher_code?: ?string}  $order
     */
    public function create(
        array $lines,
        int $cashInput,
        int $userId,
        string $paymentMethod = 'cash',
        int $discount = 0,
        float $taxRate = 0.0,
        ?array $payments = null,
        ?int $exchangeOfTransactionId = null,
        array $order = [],
    ): Transaction {
        $lines = array_values($lines);

        // Total qty per produk untuk cek stok (produk sama bisa muncul di beberapa baris).
        $qtyByProduct = [];

        foreach ($lines as $line) {
            $productId = (int) $line['product_id'];
            $qtyByProduct[$productId] = ($qtyByProduct[$productId] ?? 0) + (int) $line['qty'];
        }

        // Kunci baris produk agar stok aman dari transaksi bersamaan.
        $products = Product::whereIn('id', array_keys($qtyByProduct))
            ->lockForUpdate()
            ->get()
            ->load(['modifierGroups' => fn ($query) => $query->where('is_active', true)->with('modifiers')])
            ->keyBy('id');
        $this->stock->localize($products);

        foreach ($qtyByProduct as $productId => $qty) {
            $product = $products->get($productId);

            if (! $product) {
                abort(422, 'Produk tidak ditemukan.');
            }

            if (! $product->is_active) {
                abort(422, "Produk {$product->name} tidak aktif.");
            }

            if ($product->stock < $qty) {
                abort(422, "Stok {$product->name} tidak cukup (tersisa {$product->stock}).");
            }
        }

        $subtotal = 0;
        $itemDiscountTotal = 0;
        $itemRows = [];

        foreach ($lines as $line) {
            $qty = (int) $line['qty'];
            $lineDiscount = (int) $line['discount'];
            $product = $products->get((int) $line['product_id']);
            $resolved = $this->modifiers->resolve(
                $product,
                $line['modifier_ids'] ?? null,
                $line['enforce_required_modifiers'] ?? true,
            );
            $unitPrice = $product->priceFor($qtyByProduct[$product->id]) + $resolved['extra'];
            $lineSubtotal = $unitPrice * $qty;

            if ($lineDiscount > $lineSubtotal) {
                abort(422, "Diskon item {$product->name} melebihi subtotal baris.");
            }

            $subtotal += $lineSubtotal;
            $itemDiscountTotal += $lineDiscount;
            $itemRows[] = [
                'product' => $product,
                'price' => $unitPrice,
                'modifiers' => $resolved['modifiers'],
                'qty' => $qty,
                'subtotal' => $lineSubtotal,
                'discount' => $lineDiscount,
                'note' => filled($line['note'] ?? null) ? trim((string) $line['note']) : null,
            ];
        }

        if ($discount > $subtotal - $itemDiscountTotal) {
            abort(422, 'Diskon transaksi tidak boleh melebihi subtotal setelah diskon item.');
        }

        // Voucher promo dihitung dari belanja setelah diskon item & transaksi.
        $voucher = null;
        $voucherDiscount = 0;

        if (filled($order['voucher_code'] ?? null)) {
            $voucher = Voucher::query()
                ->where('code', Voucher::normalizeCode((string) $order['voucher_code']))
                ->lockForUpdate()
                ->first();

            if (! $voucher) {
                abort(422, 'Kode voucher tidak ditemukan.');
            }

            $voucherBase = $subtotal - $itemDiscountTotal - $discount;
            $reason = $voucher->unavailableReason($voucherBase);

            if ($reason !== null) {
                abort(422, $reason);
            }

            $voucherDiscount = $voucher->discountFor($voucherBase);
        }

        $customer = null;

        if (! empty($order['customer_id'])) {
            $customer = Customer::query()->lockForUpdate()->find((int) $order['customer_id']);

            if (! $customer) {
                abort(422, 'Pelanggan tidak ditemukan.');
            }
        }

        // Tukar poin pelanggan menjadi potongan harga.
        $pointsRedeemed = max(0, (int) ($order['redeem_points'] ?? 0));
        $pointsDiscount = 0;

        if ($pointsRedeemed > 0) {
            $pointValue = Setting::loyaltyPointValue();

            if (! $customer) {
                abort(422, 'Pilih pelanggan untuk menukar poin.');
            }

            if ($pointValue === 0) {
                abort(422, 'Penukaran poin sedang tidak aktif.');
            }

            if ($pointsRedeemed > $customer->points) {
                abort(422, "Poin {$customer->name} tidak cukup (tersisa {$customer->points}).");
            }

            $pointsDiscount = $pointsRedeemed * $pointValue;

            if ($pointsDiscount > $subtotal - $itemDiscountTotal - $discount - $voucherDiscount) {
                abort(422, 'Potongan poin melebihi sisa belanja. Kurangi jumlah poin yang ditukar.');
            }
        }

        // Kolom transactions.discount menyimpan total diskon (item + transaksi + poin)
        // agar rumus total = subtotal - discount + tax tetap konsisten.
        $totalDiscount = $itemDiscountTotal + $discount + $voucherDiscount + $pointsDiscount;
        $tax = (int) round(($subtotal - $totalDiscount) * $taxRate / 100);
        $total = $subtotal - $totalDiscount + $tax;

        if ($payments !== null) {
            $nonCash = 0;
            $paid = 0;

            foreach ($payments as $payment) {
                $paid += $payment['amount'];

                if ($payment['method'] !== 'cash') {
                    $nonCash += $payment['amount'];
                }
            }

            if ($nonCash > $total) {
                abort(422, 'Pembayaran non-tunai melebihi total belanja.');
            }

            if ($paid < $total) {
                abort(422, 'Total pembayaran kurang dari total belanja.');
            }

            $change = $paid - $total;
            $cashColumn = $paid;
            $uniqueMethods = array_values(array_unique(array_column($payments, 'method')));
            $primaryMethod = count($uniqueMethods) > 1 ? 'mixed' : $uniqueMethods[0];
        } elseif ($paymentMethod !== 'cash') {
            // Pembayaran non-tunai selalu dianggap uang pas.
            $change = 0;
            $cashColumn = $total;
            $primaryMethod = $paymentMethod;
            $payments = [['method' => $paymentMethod, 'amount' => $total]];
        } else {
            if ($cashInput < $total) {
                abort(422, 'Jumlah tunai kurang dari total belanja.');
            }

            $change = $cashInput - $total;
            $cashColumn = $cashInput;
            $primaryMethod = 'cash';
            $payments = [['method' => 'cash', 'amount' => $cashInput]];
        }

        $credit = array_sum(array_column(
            array_filter($payments, fn (array $payment): bool => $payment['method'] === Transaction::PAYMENT_CREDIT),
            'amount',
        ));

        if ($credit > 0 && ! $customer) {
            abort(422, 'Pilih pelanggan dulu untuk mencatat kasbon.');
        }

        $prefix = 'TRX-'.StoreClock::today()->format('Ymd').'-';

        $lastSequence = Transaction::withoutGlobalScope(BranchScope::class)->where('receipt_no', 'like', $prefix.'%')
            ->pluck('receipt_no')
            ->map(fn (string $receiptNo) => (int) substr($receiptNo, strlen($prefix)))
            ->max() ?? 0;

        $transaction = Transaction::create([
            'receipt_no' => $prefix.str_pad((string) ($lastSequence + 1), 4, '0', STR_PAD_LEFT),
            'user_id' => $userId,
            'subtotal' => $subtotal,
            'discount' => $totalDiscount,
            'tax_rate' => $taxRate,
            'tax' => $tax,
            'total' => $total,
            'cash' => $cashColumn,
            'change' => $change,
            'payment_method' => $primaryMethod,
            'order_type' => $order['order_type'] ?? 'dine_in',
            'table_number' => filled($order['table_number'] ?? null) ? trim((string) $order['table_number']) : null,
            'customer_name' => filled($order['customer_name'] ?? null) ? trim((string) $order['customer_name']) : $customer?->name,
            'order_note' => filled($order['order_note'] ?? null) ? trim((string) $order['order_note']) : null,
            'status' => Transaction::STATUS_COMPLETED,
            'exchange_of_transaction_id' => $exchangeOfTransactionId,
            'customer_id' => $customer?->id,
            'points_earned' => $pointsEarned = $this->pointsEarned($customer, $total - $tax),
            'points_redeemed' => $pointsRedeemed,
            'points_discount' => $pointsDiscount,
            'voucher_id' => $voucher?->id,
            'voucher_code' => $voucher?->code,
            'voucher_discount' => $voucherDiscount,
        ]);

        $voucher?->increment('used_count');

        if ($customer && ($pointsEarned > 0 || $pointsRedeemed > 0 || $credit > 0)) {
            $customer->update([
                'points' => $customer->points - $pointsRedeemed + $pointsEarned,
                'debt' => $customer->debt + $credit,
            ]);
        }

        $transaction->payments()->createMany($payments);

        foreach ($itemRows as $row) {
            $product = $row['product'];

            $transaction->items()->create([
                'product_id' => $product->id,
                'product_name' => $product->name,
                'product_category' => $product->category,
                'price' => $row['price'],
                'cost' => $product->cost,
                'qty' => $row['qty'],
                'subtotal' => $row['subtotal'],
                'discount' => $row['discount'],
                'note' => $row['note'],
                'modifiers' => $row['modifiers'],
            ]);

            $this->stock->change($product->id, -$row['qty']);
        }

        return $transaction->load(['items', 'payments']);
    }

    /**
     * Poin yang didapat dari belanja bersih (setelah diskon, sebelum pajak).
     */
    private function pointsEarned(?Customer $customer, int $netSpend): int
    {
        $earnPer = Setting::loyaltyEarnPer();

        if (! $customer || $earnPer === 0 || $netSpend <= 0) {
            return 0;
        }

        return intdiv($netSpend, $earnPer);
    }
}
